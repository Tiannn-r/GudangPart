<?php

namespace App\Http\Controllers;

use App\Models\Maker;
use App\Models\Part;
use App\Models\PartStatusLog;
use App\Models\PartUnit;
use App\Models\PartUnitComponent;
use App\Models\Product;
use App\Services\BulkMakerService;
use App\Services\PartImportService;
use App\Services\PartQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GudangController extends Controller
{
    public function __construct(
        private readonly PartQueryService $partQuery,
        private readonly BulkMakerService $bulkMaker,
        private readonly PartImportService $partImport
    ) {
    }

    public function index(Request $request): View
    {
        return $this->renderBoard($request, isAdmin: false);
    }

    public function adminIndex(Request $request): View
    {
        return $this->renderBoard($request, isAdmin: true);
    }

    private function renderBoard(Request $request, bool $isAdmin): View
    {
        $tab = $request->query('tab') === 'sets' ? 'sets' : 'parts';
        $filters = $request->only(['q', 'maker_id', 'product_id', 'part_id', 'status']);

        $kpis = $this->partQuery->getKpis();
        $makers = Maker::query()->orderBy('name')->get(['id', 'name']);
        $products = Product::query()->orderBy('code')->get(['id', 'code', 'name']);
        $mainParts = Part::query()
            ->where('role', Part::ROLE_MAIN)
            ->with('componentParts:id,part_code,name')
            ->orderBy('part_code')
            ->get(['id', 'part_code', 'name', 'role', 'is_composite']);

        $statusOptions = $this->partQuery->getStatusOptions();

        $units = null;
        $sets = null;
        $unitsBySet = collect();

        if ($tab === 'sets') {
            $setsData = $this->partQuery->paginateSets($filters);
            $sets = $setsData['paginator'];
            $unitsBySet = $setsData['unitsBySet'];
        } else {
            $units = $this->partQuery->paginateUnits($filters);
        }

        $activeProductLabel = null;
        $productFilter = $filters['product_id'] ?? '';
        if ($productFilter === 'gudang') {
            $activeProductLabel = 'Stok Gudang';
        } elseif ($productFilter !== '' && is_numeric($productFilter)) {
            $found = $products->firstWhere('id', (int) $productFilter);
            if ($found) {
                $activeProductLabel = "Produk {$found->code}";
            }
        }

        return view('gudang.index', [
            'isAdmin' => $isAdmin,
            'boardRouteName' => $isAdmin ? 'admin.index' : 'gudang.index',
            'activeProductLabel' => $activeProductLabel,
            'tab' => $tab,
            'filters' => $filters,
            'kpis' => $kpis,
            'makers' => $makers,
            'products' => $products,
            'mainParts' => $mainParts,
            'statusOptions' => $statusOptions,
            'units' => $units,
            'sets' => $sets,
            'unitsBySet' => $unitsBySet,
        ]);
    }

    public function storeUnit(Request $request): RedirectResponse
    {
        $partId = (int) $request->input('part_id');

        $validated = $request->validate([
            'part_id' => ['required', 'integer', 'exists:parts,id'],
            'serial_number' => [
                'required',
                'string',
                'max:100',
                Rule::unique('part_units', 'serial_number')->where(fn ($q) => $q->where('part_id', $partId)),
            ],
            'maker_id' => ['nullable', 'integer', 'exists:makers,id'],
            'allocated_product_id' => ['nullable', 'integer', 'exists:products,id'],
            'status' => ['nullable', 'string', 'max:30'],
            'component_makers' => ['nullable', 'array'],
            'component_makers.*' => ['nullable', 'integer', 'exists:makers,id'],
        ]);

        $part = Part::with('componentParts:id,part_code,name')->findOrFail($validated['part_id']);
        $status = trim((string) ($validated['status'] ?? '')) ?: PartUnit::STATUS_TERSEDIA;
        $now = now();

        DB::transaction(function () use ($validated, $part, $status, $now) {
            $unit = PartUnit::create([
                'part_id' => $part->id,
                'serial_number' => trim($validated['serial_number']),
                'maker_id' => !empty($validated['maker_id']) ? (int) $validated['maker_id'] : null,
                'allocated_product_id' => !empty($validated['allocated_product_id']) ? (int) $validated['allocated_product_id'] : null,
                'status' => $status,
                'set_code' => null,
                'last_event_at' => $now,
            ]);

            if ($part->is_composite && $part->componentParts->isNotEmpty()) {
                $compMakers = $validated['component_makers'] ?? [];
                $rows = [];
                foreach ($part->componentParts as $component) {
                    $cMakerId = isset($compMakers[$component->id]) && $compMakers[$component->id] !== ''
                        ? (int) $compMakers[$component->id]
                        : null;

                    $rows[] = [
                        'part_unit_id' => $unit->id,
                        'component_part_id' => $component->id,
                        'maker_id' => $cMakerId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                PartUnitComponent::insert($rows);
            }

            PartStatusLog::create([
                'event_uuid' => (string) Str::uuid(),
                'part_unit_id' => $unit->id,
                'old_status' => null,
                'new_status' => $unit->status,
                'set_code' => null,
                'changed_at' => $now,
            ]);
        });

        $this->partQuery->clearKpiCache();

        return redirect()->route('admin.index')->with('success', 'Part baru berhasil ditambahkan.');
    }

    public function bulkAssignMaker(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'unit_ids' => ['required', 'array', 'min:1'],
            'unit_ids.*' => ['integer', 'exists:part_units,id'],
            'maker_id' => ['nullable', 'integer', 'exists:makers,id'],
            'component_makers' => ['nullable', 'array'],
            'component_makers.*' => ['nullable', 'integer', 'exists:makers,id'],
        ]);

        $makerId = isset($validated['maker_id']) && $validated['maker_id'] !== ''
            ? (int) $validated['maker_id']
            : null;
        $componentMakers = $validated['component_makers'] ?? [];

        $hasComponentMaker = collect($componentMakers)->contains(fn ($v) => $v !== null && $v !== '');
        if ($makerId === null && !$hasComponentMaker) {
            return back()->with('error', 'Pilih minimal satu maker utama atau maker penyusun.');
        }

        $updated = $this->bulkMaker->assignBulkFromUi(
            $validated['unit_ids'],
            $makerId,
            $componentMakers
        );

        $this->partQuery->clearKpiCache();

        return back()->with('success', "{$updated} unit berhasil diperbarui maker-nya.");
    }

    public function downloadMakerCsv(Request $request): StreamedResponse
    {
        $validated = $request->validate([
            'part_code' => ['nullable', 'string', 'max:50'],
        ]);

        $partCode = trim((string) ($validated['part_code'] ?? '')) ?: null;
        $filename = 'template-isi-maker-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($partCode) {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            $this->bulkMaker->writeMissingMakerCsv($out, $partCode);
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function uploadMakerCsv(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:20480'],
            'only_empty_maker' => ['nullable', 'boolean'],
            'auto_create_maker' => ['nullable', 'boolean'],
        ]);

        $onlyEmpty = $request->boolean('only_empty_maker', true);
        $autoCreate = $request->boolean('auto_create_maker', false);

        $result = $this->bulkMaker->importMakerCsv(
            $validated['csv_file']->getRealPath(),
            $onlyEmpty,
            $autoCreate
        );

        $this->partQuery->clearKpiCache();

        $summary = sprintf(
            'CSV diproses: %d baris, %d unit & %d penyusun diperbarui, %d dilewati.',
            $result['processed_rows'],
            $result['updated_units'],
            $result['updated_components'],
            $result['skipped_rows']
        );

        $redirect = back()->with('success', $summary);
        if (!empty($result['errors'])) {
            $redirect->with('csv_errors', array_slice($result['errors'], 0, 10));
        }

        return $redirect;
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $filters = $request->only(['q', 'maker_id', 'product_id', 'part_id', 'status']);
        $filename = 'gudang-part-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($filters) {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            $this->partQuery->streamExportCsv($out, $filters);
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function downloadImportTemplate(): BinaryFileResponse
    {
        $tmpBase = tempnam(sys_get_temp_dir(), 'gp_tpl_');
        $xlsxPath = ($tmpBase !== false ? $tmpBase : storage_path('app/template_tmp')) . '.xlsx';
        if ($tmpBase !== false && is_file($tmpBase)) {
            @unlink($tmpBase);
        }

        $this->partImport->buildStandardTemplateXlsx($xlsxPath);

        return response()
            ->download($xlsxPath, 'template-standar-gudang-part.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }

    public function importParts(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'import_file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:20480'],
            'update_existing' => ['nullable', 'boolean'],
            'auto_create_maker' => ['nullable', 'boolean'],
        ]);

        $file = $validated['import_file'];
        $result = $this->partImport->importFile(
            $file->getRealPath(),
            (string) $file->getClientOriginalExtension(),
            $request->boolean('update_existing', true),
            $request->boolean('auto_create_maker', true)
        );

        $this->partQuery->clearKpiCache();

        $summary = sprintf(
            'Import selesai: %d baris diproses (%d baru, %d diperbarui, %d dilewati).',
            $result['processed_rows'],
            $result['created'],
            $result['updated'],
            $result['skipped_rows']
        );

        $redirect = back()->with('success', $summary);
        if (!empty($result['errors'])) {
            $redirect->with('csv_errors', array_slice($result['errors'], 0, 10));
        }

        return $redirect;
    }

    public function showSet(string $setCode): JsonResponse
    {
        $units = $this->partQuery->getSetDetail($setCode);
        if ($units->isEmpty()) {
            return response()->json(['message' => 'Set tidak ditemukan.'], 404);
        }

        return response()->json([
            'set_code' => $setCode,
            'units' => $units->map(fn (PartUnit $u) => [
                'id' => $u->id,
                'part_code' => $u->part?->part_code,
                'part_name' => $u->part?->name,
                'is_composite' => (bool) $u->part?->is_composite,
                'serial_number' => $u->serial_number,
                'maker' => $u->maker?->name,
                'product' => $u->allocatedProduct?->code ?? 'Gudang',
                'status' => $u->status,
                'last_event_at' => $u->last_event_at?->format('Y-m-d H:i'),
                'components' => $u->components->map(fn (PartUnitComponent $c) => [
                    'part_code' => $c->componentPart?->part_code,
                    'part_name' => $c->componentPart?->name,
                    'maker' => $c->maker?->name,
                ])->values(),
            ])->values(),
        ]);
    }
}
