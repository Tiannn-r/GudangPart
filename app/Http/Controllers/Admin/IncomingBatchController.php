<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\IncomingBatch;
use App\Models\Maker;
use App\Models\Part;
use App\Models\PartUnit;
use App\Models\PartUnitComponent;
use App\Models\Shift;
use App\Services\DirectorDashboardService;
use App\Services\ShiftHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class IncomingBatchController extends Controller
{
    public function __construct(
        private readonly ShiftHelper $shiftHelper
    ) {
    }

    public function index(): View
    {
        $shiftContext = $this->shiftHelper->resolveShiftContext();
        $shifts = Shift::where('is_active', true)->orderBy('code')->get();
        $makers = Maker::where('is_active', true)->orderBy('name')->get();

        $mainParts = Part::with('componentParts:id,part_code,name')
            ->where('role', Part::ROLE_MAIN)
            ->orderBy('part_code')
            ->get();

        $recentBatches = IncomingBatch::with(['part:id,part_code,name', 'shift:id,code,name', 'defaultMaker:id,code,name'])
            ->withCount('partUnits')
            ->orderByDesc('id')
            ->simplePaginate(15);

        return view('admin.incoming-batches', compact(
            'shiftContext',
            'shifts',
            'makers',
            'mainParts',
            'recentBatches'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'part_id' => ['required', 'integer', 'exists:parts,id'],
            'shift_id' => ['required', 'integer', 'exists:shifts,id'],
            'production_date' => ['nullable', 'date_format:Y-m-d'],
            'default_maker_id' => ['nullable', 'integer', 'exists:makers,id'],
            'serial_numbers' => ['required', 'string'],
            'created_by' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'components' => ['nullable', 'array'],
            'components.*.maker_id' => ['nullable', 'integer', 'exists:makers,id'],
            'components.*.shift_id' => ['nullable', 'integer', 'exists:shifts,id'],
            'components.*.production_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $part = Part::with('componentParts:id,part_code,name')->findOrFail($validated['part_id']);
        $shift = Shift::findOrFail($validated['shift_id']);

        $productionDate = $this->shiftHelper->resolveProductionDate(
            $shift->code,
            now(),
            $validated['production_date'] ?? null
        );

        $serialNumbers = $this->parseSerialNumbers($validated['serial_numbers']);
        if (empty($serialNumbers)) {
            return back()->withInput()->withErrors(['serial_numbers' => 'Minimal 1 Serial Number valid wajib diisi.']);
        }

        $result = DB::transaction(function () use ($part, $shift, $productionDate, $validated, $serialNumbers) {
            $batchCode = 'IN-' . str_replace('-', '', $productionDate) . '-' . $shift->code . '-' . strtoupper(Str::random(4));

            $batch = IncomingBatch::create([
                'batch_code' => $batchCode,
                'part_id' => $part->id,
                'production_date' => $productionDate,
                'shift_id' => $shift->id,
                'default_maker_id' => $validated['default_maker_id'] ?? null,
                'created_by' => trim((string) ($validated['created_by'] ?? 'admin')) ?: 'admin',
                'notes' => $validated['notes'] ?? null,
            ]);

            $existingSns = PartUnit::where('part_id', $part->id)
                ->whereIn('serial_number', $serialNumbers)
                ->pluck('serial_number')
                ->flip()
                ->all();

            $createdCount = 0;
            $duplicateSns = [];
            $now = now()->toDateTimeString();
            $componentPayload = $validated['components'] ?? [];

            $newUnitsToInsert = [];
            foreach ($serialNumbers as $sn) {
                if (isset($existingSns[$sn])) {
                    $duplicateSns[] = $sn;
                    continue;
                }

                $newUnitsToInsert[] = [
                    'part_id' => $part->id,
                    'serial_number' => $sn,
                    'incoming_batch_id' => $batch->id,
                    'maker_id' => $validated['default_maker_id'] ?? null,
                    'shift_id' => $shift->id,
                    'production_date' => $productionDate,
                    'allocated_product_id' => null,
                    'status' => PartUnit::STATUS_TERSEDIA,
                    'is_replaced_from_assy' => 0,
                    'last_reason' => null,
                    'last_event_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($newUnitsToInsert, 500) as $chunk) {
                PartUnit::insert($chunk);
                $createdCount += count($chunk);
            }

            if ($part->is_composite && $createdCount > 0 && $part->componentParts->isNotEmpty()) {
                $insertedUnitIds = PartUnit::where('incoming_batch_id', $batch->id)
                    ->pluck('id')
                    ->all();

                $compRows = [];
                foreach ($insertedUnitIds as $unitId) {
                    foreach ($part->componentParts as $compPart) {
                        $cInput = $componentPayload[$compPart->id] ?? [];
                        $cMakerId = !empty($cInput['maker_id']) ? (int) $cInput['maker_id'] : null;
                        $cShiftId = !empty($cInput['shift_id']) ? (int) $cInput['shift_id'] : $shift->id;
                        $cDate = !empty($cInput['production_date']) ? $cInput['production_date'] : $productionDate;

                        $compRows[] = [
                            'part_unit_id' => $unitId,
                            'component_part_id' => $compPart->id,
                            'maker_id' => $cMakerId,
                            'shift_id' => $cShiftId,
                            'production_date' => $cDate,
                            'component_sn' => null,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }

                foreach (array_chunk($compRows, 500) as $compChunk) {
                    PartUnitComponent::insert($compChunk);
                }
            }

            return [
                'batch' => $batch,
                'created_count' => $createdCount,
                'duplicate_sns' => $duplicateSns,
            ];
        });

        Cache::forget(DirectorDashboardService::KPI_CACHE_KEY);

        return redirect()
            ->route('admin.incoming-batches.index')
            ->with('batch_result', [
                'batch_code' => $result['batch']->batch_code,
                'production_date' => $productionDate,
                'created_count' => $result['created_count'],
                'duplicate_sns' => $result['duplicate_sns'],
            ]);
    }

    /**
     * Pengecualian edit maker & shift untuk 1 SN tertentu.
     */
    public function updateUnit(Request $request, PartUnit $partUnit): RedirectResponse
    {
        $validated = $request->validate([
            'maker_id' => ['nullable', 'integer', 'exists:makers,id'],
            'shift_id' => ['nullable', 'integer', 'exists:shifts,id'],
            'production_date' => ['nullable', 'date_format:Y-m-d'],
            'components' => ['nullable', 'array'],
            'components.*.maker_id' => ['nullable', 'integer', 'exists:makers,id'],
            'components.*.shift_id' => ['nullable', 'integer', 'exists:shifts,id'],
            'components.*.production_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        DB::transaction(function () use ($partUnit, $validated) {
            $partUnit->update([
                'maker_id' => $validated['maker_id'] ?? null,
                'shift_id' => $validated['shift_id'] ?? null,
                'production_date' => $validated['production_date'] ?? null,
            ]);

            if (!empty($validated['components'])) {
                foreach ($validated['components'] as $componentPartId => $compData) {
                    PartUnitComponent::updateOrCreate(
                        [
                            'part_unit_id' => $partUnit->id,
                            'component_part_id' => (int) $componentPartId,
                        ],
                        [
                            'maker_id' => $compData['maker_id'] ?? null,
                            'shift_id' => $compData['shift_id'] ?? null,
                            'production_date' => $compData['production_date'] ?? null,
                        ]
                    );
                }
            }
        });

        Cache::forget(DirectorDashboardService::KPI_CACHE_KEY);

        return back()->with('success', "Maker & shift SN {$partUnit->serial_number} berhasil diperbarui.");
    }

    /**
     * @return array<int, string>
     */
    private function parseSerialNumbers(string $raw): array
    {
        $parts = preg_split('/[\r\n,;]+/', $raw) ?: [];

        return array_values(array_unique(array_filter(array_map(
            fn (string $s) => trim($s),
            $parts
        ), fn (string $s) => $s !== '')));
    }
}
