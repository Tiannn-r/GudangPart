<?php

namespace App\Services;

use App\Models\Maker;
use App\Models\Part;
use App\Models\PartUnit;
use App\Models\PartUnitComponent;
use App\Models\Product;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PartQueryService
{
    public const KPI_CACHE_KEY = 'gudang_part_kpis_v1';
    public const KPI_CACHE_SECONDS = 180;
    public const PER_PAGE = 50;

    /**
     * 4 angka ringkasan untuk Direktur & Admin (cache file 3 menit).
     *
     * @return array{total: int, tersedia: int, good: int, hold: int}
     */
    public function getKpis(): array
    {
        return Cache::store('file')->remember(self::KPI_CACHE_KEY, self::KPI_CACHE_SECONDS, function () {
            $row = PartUnit::query()
                ->selectRaw('COUNT(*) as total')
                ->selectRaw("SUM(CASE WHEN status = 'Tersedia' THEN 1 ELSE 0 END) as tersedia")
                ->selectRaw("SUM(CASE WHEN status IN ('Good', 'Done') THEN 1 ELSE 0 END) as good")
                ->selectRaw("SUM(CASE WHEN status = 'Hold' THEN 1 ELSE 0 END) as hold")
                ->first();

            return [
                'total' => (int) ($row->total ?? 0),
                'tersedia' => (int) ($row->tersedia ?? 0),
                'good' => (int) ($row->good ?? 0),
                'hold' => (int) ($row->hold ?? 0),
            ];
        });
    }

    public function clearKpiCache(): void
    {
        Cache::store('file')->forget(self::KPI_CACHE_KEY);
    }

    /**
     * Daftar unit part dengan filter + pencarian 2 arah pada Maker.
     *
     * @param array<string, mixed> $filters
     */
    public function paginateUnits(array $filters): Paginator
    {
        return $this->buildFilteredUnitQuery($filters)
            ->with([
                'part:id,part_code,name,is_composite',
                'maker:id,name',
                'allocatedProduct:id,code,name',
                'components:id,part_unit_id,component_part_id,maker_id',
                'components.componentPart:id,part_code,name',
                'components.maker:id,name',
            ])
            ->orderByDesc('id')
            ->simplePaginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * Daftar set yang dikelompokkan berdasarkan set_code (tidak null).
     *
     * @param array<string, mixed> $filters
     * @return array{paginator: Paginator, unitsBySet: Collection<string, Collection<int, PartUnit>>}
     */
    public function paginateSets(array $filters): array
    {
        $matchingSetCodesQuery = $this->buildFilteredUnitQuery($filters)
            ->whereNotNull('set_code')
            ->where('set_code', '!=', '');

        $paginator = $matchingSetCodesQuery
            ->select('set_code')
            ->selectRaw('COUNT(*) as unit_count')
            ->selectRaw('MAX(last_event_at) as latest_event_at')
            ->groupBy('set_code')
            ->orderByDesc('latest_event_at')
            ->orderBy('set_code')
            ->simplePaginate(self::PER_PAGE)
            ->withQueryString();

        $setCodes = collect($paginator->items())
            ->pluck('set_code')
            ->filter()
            ->values()
            ->all();

        $unitsBySet = collect();
        if (!empty($setCodes)) {
            $unitsBySet = PartUnit::query()
                ->with([
                    'part:id,part_code,name,is_composite',
                    'maker:id,name',
                    'allocatedProduct:id,code,name',
                    'components:id,part_unit_id,component_part_id,maker_id',
                    'components.componentPart:id,part_code,name',
                    'components.maker:id,name',
                ])
                ->whereIn('set_code', $setCodes)
                ->orderBy('part_id')
                ->orderBy('id')
                ->get()
                ->groupBy('set_code');
        }

        return [
            'paginator' => $paginator,
            'unitsBySet' => $unitsBySet,
        ];
    }

    /**
     * Detail 1 set lengkap berdasarkan set_code.
     *
     * @return Collection<int, PartUnit>
     */
    public function getSetDetail(string $setCode): Collection
    {
        $cleanSetCode = trim($setCode);
        if ($cleanSetCode === '') {
            return collect();
        }

        return PartUnit::query()
            ->with([
                'part:id,part_code,name,is_composite',
                'maker:id,name',
                'allocatedProduct:id,code,name',
                'components:id,part_unit_id,component_part_id,maker_id',
                'components.componentPart:id,part_code,name',
                'components.maker:id,name',
            ])
            ->where('set_code', $cleanSetCode)
            ->orderBy('part_id')
            ->orderBy('id')
            ->get();
    }

    /**
     * Stream export CSV memakai cursor() agar hemat RAM di shared hosting.
     *
     * @param resource $outputStream
     * @param array<string, mixed> $filters
     */
    public function streamExportCsv($outputStream, array $filters): void
    {
        DB::disableQueryLog();

        fwrite($outputStream, "\xEF\xBB\xBF");
        fputcsv($outputStream, [
            'Part Code',
            'Nama Part',
            'Serial Number',
            'Maker',
            'Maker Penyusun',
            'Produk',
            'Status',
            'Set Code',
            'Event Terakhir',
        ]);

        $partsById = Part::query()->get(['id', 'part_code', 'name', 'is_composite'])->keyBy('id');
        $makersById = Maker::query()->pluck('name', 'id')->all();
        $productsById = Product::query()->pluck('code', 'id')->all();

        $query = $this->buildFilteredUnitQuery($filters)->orderBy('id');

        foreach ($query->cursor() as $unit) {
            $part = $partsById->get($unit->part_id);
            $makerName = $unit->maker_id ? ($makersById[$unit->maker_id] ?? '') : '';
            $productCode = $unit->allocated_product_id ? ($productsById[$unit->allocated_product_id] ?? '') : 'Gudang';

            $componentSummary = '';
            if ($part && $part->is_composite) {
                $compRows = PartUnitComponent::query()
                    ->where('part_unit_id', $unit->id)
                    ->get(['component_part_id', 'maker_id']);

                $pairs = [];
                foreach ($compRows as $compRow) {
                    $cPart = $partsById->get($compRow->component_part_id);
                    $cCode = $cPart?->part_code ?? (string) $compRow->component_part_id;
                    $cMaker = $compRow->maker_id ? ($makersById[$compRow->maker_id] ?? '-') : '-';
                    $pairs[] = "Part {$cCode}: {$cMaker}";
                }
                $componentSummary = implode('; ', $pairs);
            }

            fputcsv($outputStream, [
                $part?->part_code ?? '',
                $part?->name ?? '',
                $unit->serial_number,
                $makerName,
                $componentSummary,
                $productCode,
                $unit->status,
                $unit->set_code ?? '',
                $unit->last_event_at?->format('Y-m-d H:i:s') ?? '',
            ]);
        }
    }

    /**
     * Daftar opsi status yang tersedia (gabungan standar + eksisting DB).
     *
     * @return array<int, string>
     */
    public function getStatusOptions(): array
    {
        $defaults = [
            PartUnit::STATUS_TERSEDIA,
            PartUnit::STATUS_SUPPLIED,
            PartUnit::STATUS_DONE,
            'Good',
            PartUnit::STATUS_HOLD,
            PartUnit::STATUS_SCRAP,
            PartUnit::STATUS_DECLINED,
        ];

        $existing = PartUnit::query()
            ->select('status')
            ->distinct()
            ->pluck('status')
            ->filter()
            ->all();

        return array_values(array_unique(array_merge($defaults, $existing)));
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function buildFilteredUnitQuery(array $filters): Builder
    {
        $query = PartUnit::query();

        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $prefix = $escaped . '%';
            $query->where(function (Builder $q) use ($prefix) {
                $q->where('serial_number', 'like', $prefix)
                    ->orWhere('set_code', 'like', $prefix);
            });
        }

        $makerFilter = $filters['maker_id'] ?? null;
        if ($makerFilter !== null && $makerFilter !== '') {
            if ($makerFilter === 'unassigned') {
                $query->whereNull('maker_id');
            } elseif (is_numeric($makerFilter)) {
                $makerId = (int) $makerFilter;
                // Pencarian 2 arah: maker part utama ATAU maker komponen penyusun part gabungan
                $query->where(function (Builder $q) use ($makerId) {
                    $q->where('maker_id', $makerId)
                        ->orWhereHas('components', function (Builder $cq) use ($makerId) {
                            $cq->where('maker_id', $makerId);
                        });
                });
            }
        }

        $productFilter = $filters['product_id'] ?? null;
        if ($productFilter !== null && $productFilter !== '') {
            if (in_array($productFilter, ['gudang', 'free', 'unallocated'], true)) {
                $query->whereNull('allocated_product_id');
            } elseif (is_numeric($productFilter)) {
                $query->where('allocated_product_id', (int) $productFilter);
            }
        }

        $partFilter = $filters['part_id'] ?? null;
        if ($partFilter !== null && $partFilter !== '' && is_numeric($partFilter)) {
            $query->where('part_id', (int) $partFilter);
        }

        $statusFilter = trim((string) ($filters['status'] ?? ''));
        if ($statusFilter !== '') {
            $query->where('status', $statusFilter);
        }

        return $query;
    }
}
