<?php

namespace App\Http\Controllers;

use App\Enums\PartPenanda;
use App\Enums\PartTahap;
use App\Enums\ProductSyncMode;
use App\Models\FaSyncAnomaly;
use App\Models\FaSyncRun;
use App\Models\Maker;
use App\Models\Part;
use App\Models\PartStatusLog;
use App\Models\PartUnit;
use App\Models\PartUnitComponent;
use App\Models\Product;
use App\Services\BulkMakerService;
use App\Services\FaSync\FaPullService;
use App\Services\PartImportService;
use App\Services\PartQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GudangController extends Controller
{
    public function __construct(
        private readonly PartQueryService $partQuery,
        private readonly BulkMakerService $bulkMaker,
        private readonly PartImportService $partImport,
        private readonly FaPullService $faPullService
    ) {
    }

    public function applyFilter(Request $request): RedirectResponse
    {
        $hash = $this->partQuery->encodeFilterHash([
            'product_id' => $request->input('product_id'),
            'q' => $request->input('q'),
            'tahap' => $request->input('tahap'),
            'penanda' => $request->input('penanda'),
        ]);

        return redirect()->route('gudang.index', ['f' => $hash]);
    }

    /**
     * Halaman Utama Direktur (/, Read-Only).
     */
    public function index(Request $request): View
    {
        $products = Product::query()
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN code = 'P9' THEN 0 ELSE 1 END, code")
            ->get(['id', 'code', 'name', 'sync_mode', 'fa_connection']);

        $defaultProduct = $products->firstWhere('code', 'P9') ?? $products->first();
        $decoded = $request->has('f')
            ? $this->partQuery->decodeFilterHash((string) $request->query('f'))
            : null;

        $rawProductId = $decoded !== null
            ? ($decoded['product_id'] ?? '')
            : $request->query('product_id');

        // Default ke Nanggala P9 kecuali user memilih 'all' atau produk spesifik
        if ($rawProductId === null && $defaultProduct !== null) {
            $activeProductId = $defaultProduct->id;
        } elseif ($rawProductId === 'all' || $rawProductId === '') {
            $activeProductId = null;
        } else {
            $activeProductId = is_numeric($rawProductId) ? (int) $rawProductId : $defaultProduct?->id;
        }

        $filters = [
            'product_id' => $activeProductId,
            'q' => trim((string) ($decoded !== null ? ($decoded['q'] ?? '') : $request->query('q', ''))),
            'tahap' => trim((string) ($decoded !== null ? ($decoded['tahap'] ?? '') : $request->query('tahap', ''))),
            'penanda' => trim((string) ($decoded !== null ? ($decoded['penanda'] ?? '') : $request->query('penanda', ''))),
        ];

        $tab = $request->query('tab') === 'sets' ? 'sets' : 'parts';

        $kpis = $this->partQuery->getKpis($activeProductId, $filters);

        $lastSyncRun = FaSyncRun::query()
            ->when($activeProductId !== null, fn ($q) => $q->where('product_id', $activeProductId))
            ->where('status', 'success')
            ->latest('finished_at')
            ->first(['id', 'finished_at', 'mode', 'duration_ms']);

        $partSummaries = collect();
        $sets = null;
        $unitsBySet = collect();

        if ($tab === 'sets') {
            $setsData = $this->partQuery->paginateSets($filters);
            $sets = $setsData['paginator'];
            $unitsBySet = $setsData['unitsBySet'];
        } else {
            $partSummaries = $this->partQuery->getPartSummaries($filters);
        }

        return view('gudang.index', [
            'products' => $products,
            'activeProductId' => $activeProductId,
            'rawProductFilter' => $rawProductId === 'all' ? 'all' : (string) ($activeProductId ?? 'all'),
            'filters' => $filters,
            'tab' => $tab,
            'kpis' => $kpis,
            'lastSyncRun' => $lastSyncRun,
            'partSummaries' => $partSummaries,
            'sets' => $sets,
            'unitsBySet' => $unitsBySet,
            'stages' => PartTahap::ordered(),
            'flags' => PartPenanda::ordered(),
            'encodeFilter' => fn (array $params): string => $this->partQuery->encodeFilterHash($params),
        ]);
    }

    /**
     * AJAX Slide-Over Side Panel: Paginated Unit SN List (25 baris/halaman).
     */
    public function partUnitsJson(Request $request, Part $part): JsonResponse
    {
        $filters = [
            'product_id' => $part->product_id,
            'q' => trim((string) $request->query('q', '')),
            'tahap' => trim((string) $request->query('tahap', '')),
            'penanda' => trim((string) $request->query('penanda', '')),
        ];

        $paginator = $this->partQuery->paginatePartUnitsForPanel($part, $filters);
        $recipe = $this->partQuery->getPartComponentRecipeSummary($part);
        $part->loadMissing('product:id,code,name');

        return response()->json([
            'part' => [
                'id' => $part->id,
                'code' => $part->code,
                'name' => $part->name,
                'is_composite' => (bool) $part->is_composite,
                'product_code' => $part->product?->code,
                'product_name' => $part->product?->name,
                'recipe' => $recipe,
            ],
            'units' => collect($paginator->items())->map(fn (PartUnit $u) => [
                'id' => $u->id,
                'sn' => $u->sn,
                'maker' => $u->maker?->name,
                'set_code' => $u->set_code,
                'set_sequence' => $this->extractSetSequence($u->set_code),
                'wo_number' => $u->wo_number,
                'tahap' => $u->tahap?->value,
                'tahap_classes' => $u->tahap?->badgeClasses(),
                'penanda' => $u->penanda?->value,
                'penanda_classes' => $u->penanda?->badgeClasses(),
                'kondisi' => $u->penanda ? $u->penanda->displayLabel() : 'Good',
                'kondisi_classes' => $u->penanda ? $u->penanda->badgeClasses() : PartPenanda::goodBadgeClasses(),
                'components' => $u->components->map(fn (PartUnitComponent $c) => [
                    'code' => $c->componentPart?->code,
                    'name' => $c->componentPart?->name,
                    'maker' => $c->maker?->name,
                ])->values()->all(),
            ])->values()->all(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
            ],
        ]);
    }

    /**
     * AJAX SN Detail: Info unit, set berpasangan, dan timeline part_status_logs.
     */
    public function unitDetailJson(PartUnit $partUnit): JsonResponse
    {
        $detail = $this->partQuery->getUnitDetail($partUnit);
        /** @var PartUnit $u */
        $u = $detail['unit'];

        return response()->json([
            'unit' => [
                'id' => $u->id,
                'sn' => $u->sn,
                'part_code' => $u->part?->code,
                'part_name' => $u->part?->name,
                'is_composite' => (bool) $u->part?->is_composite,
                'product_code' => $u->product?->code,
                'maker' => $u->maker?->name,
                'set_code' => $u->set_code,
                'set_sequence' => $this->extractSetSequence($u->set_code),
                'wo_number' => $u->wo_number,
                'tahap' => $u->tahap?->value,
                'tahap_classes' => $u->tahap?->badgeClasses(),
                'penanda' => $u->penanda?->value,
                'penanda_classes' => $u->penanda?->badgeClasses(),
                'kondisi' => $u->penanda ? $u->penanda->displayLabel() : 'Good',
                'kondisi_classes' => $u->penanda ? $u->penanda->badgeClasses() : PartPenanda::goodBadgeClasses(),
                'components' => $u->components->map(fn (PartUnitComponent $c) => [
                    'code' => $c->componentPart?->code,
                    'name' => $c->componentPart?->name,
                    'maker' => $c->maker?->name,
                ])->values()->all(),
            ],
            'paired_units' => $detail['paired_units']->map(fn (PartUnit $p) => [
                'id' => $p->id,
                'part_code' => $p->part?->code,
                'part_name' => $p->part?->name,
                'sn' => $p->sn,
                'maker' => $p->maker?->name,
                'tahap' => $p->tahap?->value,
                'tahap_classes' => $p->tahap?->badgeClasses(),
                'penanda' => $p->penanda?->value,
                'penanda_classes' => $p->penanda?->badgeClasses(),
                'kondisi' => $p->penanda ? $p->penanda->displayLabel() : 'Good',
                'kondisi_classes' => $p->penanda ? $p->penanda->badgeClasses() : PartPenanda::goodBadgeClasses(),
                'components' => $p->components->map(fn (PartUnitComponent $c) => [
                    'code' => $c->componentPart?->code,
                    'maker' => $c->maker?->name,
                ])->values()->all(),
            ])->values()->all(),
            'timeline' => $u->statusLogs->map(fn (PartStatusLog $log) => [
                'id' => $log->id,
                'tahap' => $log->tahap?->value,
                'tahap_classes' => $log->tahap?->badgeClasses(),
                'penanda' => $log->penanda?->value,
                'penanda_classes' => $log->penanda?->badgeClasses(),
                'kondisi' => $log->penanda ? $log->penanda->displayLabel() : 'Good',
                'kondisi_classes' => $log->penanda ? $log->penanda->badgeClasses() : PartPenanda::goodBadgeClasses(),
                'set_code' => $log->set_code,
                'wo_number' => $log->wo_number,
                'source' => $log->source,
                'occurred_at' => $log->occurred_at?->format('d M Y H:i'),
            ])->values()->all(),
        ]);
    }

    /**
     * Tombol "Perbarui Data" (Trigger manual delta sync dengan lock + cooldown 90 detik).
     */
    public function refreshFaData(Request $request): RedirectResponse
    {
        $productId = $request->input('product_id');
        $product = is_numeric($productId)
            ? Product::find((int) $productId)
            : Product::where('code', 'P9')->first();

        if (!$product || !$product->isFaPull() || empty($product->fa_connection)) {
            $product = Product::where('sync_mode', ProductSyncMode::FaPull->value)
                ->whereNotNull('fa_connection')
                ->first();
        }

        if (!$product) {
            return back()->with('error', 'Tidak ada produk fa_pull yang terkonfigurasi.');
        }

        $result = $this->faPullService->pull($product, 'delta', 'manual', false);

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $filters = [
            'product_id' => $request->query('product_id'),
            'q' => trim((string) $request->query('q', '')),
            'tahap' => trim((string) $request->query('tahap', '')),
            'penanda' => trim((string) $request->query('penanda', '')),
        ];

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

    /**
     * Admin Portal (/admin).
     */
    public function adminIndex(Request $request): View
    {
        $products = Product::query()
            ->orderByRaw("CASE WHEN code = 'P9' THEN 0 ELSE 1 END, code")
            ->get(['id', 'code', 'name', 'sync_mode', 'fa_connection']);

        $makers = Maker::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $mainParts = Part::query()
            ->with(['product:id,code', 'componentParts:id,code,name'])
            ->where('role', Part::ROLE_MAIN)
            ->orderBy('product_id')
            ->orderByRaw('CAST(code AS UNSIGNED), code')
            ->get();

        $filters = [
            'product_id' => is_numeric($request->query('product_id')) ? (int) $request->query('product_id') : null,
            'maker_id' => $request->query('maker_id', ''),
            'part_id' => is_numeric($request->query('part_id')) ? (int) $request->query('part_id') : null,
            'tahap' => trim((string) $request->query('tahap', '')),
            'penanda' => trim((string) $request->query('penanda', '')),
            'q' => trim((string) $request->query('q', '')),
        ];

        $missingMakerCount = PartUnit::query()->whereNull('maker_id')->count();

        $lastSyncRun = FaSyncRun::query()
            ->with('product:id,code')
            ->latest('id')
            ->first();

        $unresolvedAnomalyCount = FaSyncAnomaly::query()->whereNull('resolved_at')->count();
        $recentSyncRuns = FaSyncRun::query()->with('product:id,code')->latest('id')->limit(5)->get();

        $units = $this->partQuery->buildFilteredUnitQuery($filters)
            ->when($filters['part_id'] !== null, fn ($q) => $q->where('part_id', $filters['part_id']))
            ->with([
                'product:id,code',
                'part:id,code,name,is_composite',
                'maker:id,name',
                'components.componentPart:id,code,name',
                'components.maker:id,name',
            ])
            ->orderByDesc('last_event_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.index', [
            'products' => $products,
            'makers' => $makers,
            'mainParts' => $mainParts,
            'filters' => $filters,
            'missingMakerCount' => $missingMakerCount,
            'lastSyncRun' => $lastSyncRun,
            'unresolvedAnomalyCount' => $unresolvedAnomalyCount,
            'recentSyncRuns' => $recentSyncRuns,
            'units' => $units,
            'stages' => PartTahap::ordered(),
            'flags' => PartPenanda::ordered(),
            'encodeFilter' => fn (array $params): string => $this->partQuery->encodeFilterHash($params),
        ]);
    }

    public function storeUnit(Request $request): RedirectResponse
    {
        $partId = (int) $request->input('part_id');
        $part = Part::with(['product', 'componentParts:id,code,name'])->findOrFail($partId);

        $sn = strtoupper(trim((string) $request->input('sn', '')));
        $request->merge(['sn' => $sn]);

        $validated = $request->validate([
            'part_id' => ['required', 'integer', 'exists:parts,id'],
            'sn' => [
                'required',
                'string',
                'max:100',
                Rule::unique('part_units', 'sn')->where(
                    fn ($q) => $q->where('product_id', $part->product_id)->where('part_id', $part->id)
                ),
            ],
            'maker_id' => ['nullable', 'integer', 'exists:makers,id'],
            'tahap' => ['nullable', Rule::in(PartTahap::values())],
            'penanda' => ['nullable', Rule::in(PartPenanda::values())],
            'wo_number' => ['nullable', 'string', 'max:100'],
            'component_makers' => ['nullable', 'array'],
            'component_makers.*' => ['nullable', 'integer', 'exists:makers,id'],
        ]);

        $tahap = trim((string) ($validated['tahap'] ?? '')) ?: PartTahap::Tersedia->value;
        $penanda = trim((string) ($validated['penanda'] ?? '')) ?: null;
        $woNumber = trim((string) ($validated['wo_number'] ?? '')) ?: null;
        $now = now();

        DB::transaction(function () use ($validated, $part, $sn, $tahap, $penanda, $woNumber, $now) {
            $unit = PartUnit::create([
                'product_id' => $part->product_id,
                'part_id' => $part->id,
                'sn' => $sn,
                'maker_id' => !empty($validated['maker_id']) ? (int) $validated['maker_id'] : null,
                'set_code' => null,
                'wo_number' => $woNumber,
                'tahap' => $tahap,
                'penanda' => $penanda,
                'last_event_at' => $now,
            ]);

            if ($part->is_composite && $part->componentParts->isNotEmpty()) {
                $compMakers = $validated['component_makers'] ?? [];
                $rows = [];
                foreach ($part->componentParts as $component) {
                    $cMakerId = !empty($compMakers[$component->id]) ? (int) $compMakers[$component->id] : null;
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
                'part_unit_id' => $unit->id,
                'tahap' => $tahap,
                'penanda' => $penanda,
                'set_code' => null,
                'wo_number' => $woNumber,
                'occurred_at' => $now,
                'source' => 'admin',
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

        $makerId = !empty($validated['maker_id']) ? (int) $validated['maker_id'] : null;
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

        return back()->with('success', "{$updated} unit diperbarui maker-nya.");
    }

    public function exportMissingMakersXlsx(Request $request): BinaryFileResponse
    {
        $productId = is_numeric($request->query('product_id')) ? (int) $request->query('product_id') : null;
        $partCode = trim((string) $request->query('part_code', '')) ?: null;

        $tmpBase = tempnam(sys_get_temp_dir(), 'gp_miss_');
        $xlsxPath = ($tmpBase !== false ? $tmpBase : storage_path('app/missing_makers_tmp')) . '.xlsx';
        if ($tmpBase !== false && is_file($tmpBase)) {
            @unlink($tmpBase);
        }

        $this->bulkMaker->exportMissingMakersXlsx($xlsxPath, $productId, $partCode);

        return response()
            ->download($xlsxPath, 'belum-ada-maker-' . now()->format('Ymd-His') . '.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }

    public function downloadMakerTemplate(): BinaryFileResponse
    {
        $tmpBase = tempnam(sys_get_temp_dir(), 'gp_mkr_tpl_');
        $xlsxPath = ($tmpBase !== false ? $tmpBase : storage_path('app/maker_template_tmp')) . '.xlsx';
        if ($tmpBase !== false && is_file($tmpBase)) {
            @unlink($tmpBase);
        }

        $this->bulkMaker->buildMakerTemplateXlsx($xlsxPath);

        return response()
            ->download($xlsxPath, 'template-import-maker.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }

    public function uploadMakerFile(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'maker_file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:20480'],
            'allow_overwrite' => ['nullable', 'boolean'],
            'default_part_id' => ['nullable', 'integer', 'exists:parts,id'],
            'filter_op' => ['nullable', 'string', 'max:50'],
        ]);

        $file = $validated['maker_file'];
        $onlyEmpty = !$request->boolean('allow_overwrite', false);
        $defaultPartId = !empty($validated['default_part_id']) ? (int) $validated['default_part_id'] : null;
        $filterOp = isset($validated['filter_op']) ? trim((string) $validated['filter_op']) : null;

        $result = $this->bulkMaker->importMakerFile(
            $file->getRealPath(),
            (string) $file->getClientOriginalExtension(),
            $onlyEmpty,
            true,
            $defaultPartId,
            $filterOp ?: null
        );

        $this->partQuery->clearKpiCache();

        $summary = sprintf(
            'Import maker selesai: %d baris diproses (%d diisi, %d penyusun, %d dilewati).',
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

    public function anomaliesIndex(): View
    {
        $anomalies = FaSyncAnomaly::query()
            ->with(['product:id,code,name', 'resolver:id,name'])
            ->orderByRaw('CASE WHEN resolved_at IS NULL THEN 0 ELSE 1 END')
            ->latest('id')
            ->paginate(25);

        $syncRuns = FaSyncRun::query()
            ->with('product:id,code')
            ->latest('id')
            ->paginate(15, ['*'], 'runs_page');

        return view('admin.anomalies', [
            'anomalies' => $anomalies,
            'syncRuns' => $syncRuns,
        ]);
    }

    public function resolveAnomaly(Request $request, FaSyncAnomaly $anomaly): RedirectResponse
    {
        $anomaly->update([
            'resolved_at' => now(),
            'resolved_by' => $request->user()?->id,
        ]);

        return back()->with('success', "Anomali SN {$anomaly->sn} ditandai selesai.");
    }

    private function extractSetSequence(?string $setCode): ?string
    {
        if ($setCode === null || trim($setCode) === '') {
            return null;
        }

        if (str_contains($setCode, '#')) {
            $parts = explode('#', $setCode);
            $seq = trim((string) end($parts));

            return $seq !== '' ? $seq : null;
        }

        return trim($setCode);
    }
}
