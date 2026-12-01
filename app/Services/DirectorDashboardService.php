<?php

namespace App\Services;

use App\Models\AssembledSet;
use App\Models\Maker;
use App\Models\Part;
use App\Models\PartUnit;
use App\Models\Product;
use App\Models\Shift;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DirectorDashboardService
{
    public const KPI_CACHE_KEY = 'director_dashboard_kpis_v1';

    /**
     * Ambil 4 kartu KPI dengan cache file 3 menit.
     *
     * @return array{
     *     total_parts: int,
     *     available_parts: int,
     *     good_used_total: int,
     *     good_used_breakdown: array<int, array{product_code: string, product_name: string, count: int}>,
     *     hold_ng_total: int
     * }
     */
    public function getKpis(): array
    {
        return Cache::remember(self::KPI_CACHE_KEY, now()->addMinutes(3), function () {
            $totalParts = PartUnit::count();
            $availableParts = PartUnit::where('status', PartUnit::STATUS_TERSEDIA)->count();

            $goodStatuses = [PartUnit::STATUS_DONE, PartUnit::STATUS_SUPPLIED];
            $holdStatuses = [PartUnit::STATUS_HOLD, PartUnit::STATUS_SCRAP, PartUnit::STATUS_DECLINED];

            $goodUsedTotal = PartUnit::whereIn('status', $goodStatuses)->count();
            $holdNgTotal = PartUnit::whereIn('status', $holdStatuses)->count();

            $breakdownRows = DB::table('part_units as pu')
                ->leftJoin('products as p', 'p.id', '=', 'pu.allocated_product_id')
                ->whereIn('pu.status', $goodStatuses)
                ->selectRaw("COALESCE(p.code, 'BEBAS') as product_code, COALESCE(p.name, 'Gudang Bebas') as product_name, COUNT(*) as total")
                ->groupBy('p.id', 'p.code', 'p.name')
                ->orderBy('product_code')
                ->get();

            $breakdown = $breakdownRows->map(fn ($r) => [
                'product_code' => $r->product_code,
                'product_name' => $r->product_name,
                'count' => (int) $r->total,
            ])->values()->all();

            return [
                'total_parts' => $totalParts,
                'available_parts' => $availableParts,
                'good_used_total' => $goodUsedTotal,
                'good_used_breakdown' => $breakdown,
                'hold_ng_total' => $holdNgTotal,
            ];
        });
    }

    /**
     * Daftar Part Units sesuai filter 1-baris, mendukung pencarian 2 arah
     * (mencocokkan maker/shift/tanggal pada unit utama MAUPUN sub-komponen penyusun).
     *
     * @param array<string, mixed> $filters
     */
    public function paginatePartUnits(array $filters, int $perPage = 50): Paginator
    {
        return $this->buildPartUnitsQuery($filters)
            ->with([
                'part:id,part_code,name,is_composite',
                'maker:id,code,name,category',
                'shift:id,code,name',
                'allocatedProduct:id,code,name',
                'components.componentPart:id,part_code,name',
                'components.maker:id,code,name',
                'components.shift:id,code,name',
                'activeAssembledSetLinks.assembledSet:id,product_id,tray_code,set_number,primary_sn,qc_status,wh_status,do_number',
            ])
            ->orderByDesc('part_units.id')
            ->simplePaginate($perPage)
            ->withQueryString();
    }

    /**
     * Stream seluruh hasil filter Part Units ke CSV hemat RAM via cursor().
     *
     * @param array<string, mixed> $filters
     */
    public function writeFilteredCsv($outputStream, array $filters): void
    {
        DB::disableQueryLog();

        fwrite($outputStream, "\xEF\xBB\xBF");
        fputcsv($outputStream, [
            'part_code',
            'part_name',
            'serial_number',
            'status',
            'product_code',
            'maker_code',
            'maker_name',
            'shift_name',
            'production_date',
            'is_replaced_from_assy',
            'last_reason',
            'components_summary',
            'active_set_primary_sn',
            'active_tray_code',
            'do_number',
        ]);

        $query = $this->buildPartUnitsQuery($filters)
            ->with([
                'part:id,part_code,name',
                'maker:id,code,name',
                'shift:id,code,name',
                'allocatedProduct:id,code',
                'components.componentPart:id,part_code',
                'components.maker:id,code,name',
                'components.shift:id,code,name',
                'activeAssembledSetLinks.assembledSet:id,tray_code,primary_sn,do_number',
            ])
            ->orderByDesc('part_units.id');

        foreach ($query->cursor() as $unit) {
            $componentsSummary = $unit->components->map(function ($comp) {
                $pCode = $comp->componentPart?->part_code ?? '?';
                $mName = $comp->maker?->name ?? 'Belum Ada Maker';
                $sName = $comp->shift?->name ?? '-';
                $date = $comp->production_date?->toDateString() ?? '-';
                return "Part {$pCode}: {$mName} ({$sName}, {$date})";
            })->implode(' | ');

            $activeSet = $unit->activeAssembledSetLinks->first()?->assembledSet;

            fputcsv($outputStream, [
                $unit->part?->part_code,
                $unit->part?->name,
                $unit->serial_number,
                $unit->status,
                $unit->allocatedProduct?->code ?? 'BEBAS',
                $unit->maker?->code,
                $unit->maker?->name ?? 'Belum Ada Maker',
                $unit->shift?->name,
                $unit->production_date?->toDateString(),
                $unit->is_replaced_from_assy ? '1' : '0',
                $unit->last_reason,
                $componentsSummary,
                $activeSet?->primary_sn,
                $activeSet?->tray_code,
                $activeSet?->do_number,
            ]);
        }
    }

    /**
     * Daftar Set Rakitan (assembled_sets) termasuk filter 2 arah dari Maker/Shift/Tanggal.
     *
     * @param array<string, mixed> $filters
     */
    public function paginateAssembledSets(array $filters, int $perPage = 50): Paginator
    {
        $query = AssembledSet::query()
            ->with([
                'product:id,code,name',
                'activeParts.partUnit.part:id,part_code,name,is_composite',
                'activeParts.partUnit.maker:id,code,name',
                'activeParts.partUnit.shift:id,code,name',
            ])
            ->withCount(['activeParts', 'replacedParts']);

        if ($sn = trim((string) ($filters['sn'] ?? ''))) {
            // Prefix search agar kena index primary_sn, fallback ke part_units prefix
            $query->where(function (Builder $w) use ($sn) {
                $w->where('primary_sn', 'like', $sn . '%')
                  ->orWhere('tray_code', 'like', $sn . '%')
                  ->orWhere('do_number', 'like', $sn . '%')
                  ->orWhereHas('setParts.partUnit', fn (Builder $u) => $u->where('serial_number', 'like', $sn . '%'));
            });
        }

        if ($productId = $filters['product_id'] ?? null) {
            $query->where('product_id', (int) $productId);
        }

        // Filter 2 arah: cari set yang menggunakan part (ACTIVE atau REPLACED) dari maker/shift/tanggal tertentu
        if ($this->hasMakerShiftDateFilter($filters)) {
            $query->whereHas('setParts.partUnit', function (Builder $unitQuery) use ($filters) {
                $this->applyMakerShiftDateCriteria($unitQuery, $filters);
            });
        }

        return $query
            ->orderByDesc('assembled_sets.id')
            ->simplePaginate($perPage)
            ->withQueryString();
    }

    /**
     * Ambil 1 Set lengkap dengan pohon part aktif, sub-komponen, maker/shift, dan riwayat REPLACED.
     */
    public function getSetTree(int $setId): AssembledSet
    {
        return AssembledSet::with([
            'product:id,code,name',
            'activeParts.partUnit.part:id,part_code,name,is_composite',
            'activeParts.partUnit.maker:id,code,name,category',
            'activeParts.partUnit.shift:id,code,name',
            'activeParts.partUnit.components.componentPart:id,part_code,name',
            'activeParts.partUnit.components.maker:id,code,name,category',
            'activeParts.partUnit.components.shift:id,code,name',
            'replacedParts.partUnit.part:id,part_code,name,is_composite',
            'replacedParts.partUnit.maker:id,code,name,category',
            'replacedParts.partUnit.shift:id,code,name',
            'replacedParts.partUnit.components.componentPart:id,part_code,name',
            'replacedParts.partUnit.components.maker:id,code,name,category',
            'replacedParts.partUnit.components.shift:id,code,name',
            'statusLogs' => fn ($q) => $q->orderByDesc('changed_at')->limit(50),
        ])->findOrFail($setId);
    }

    /**
     * Ringkasan matrix per Maker x Produk (Tersedia, Good/Terpakai, Hold/NG, % Hold/NG).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getMakerMatrix(): Collection
    {
        $products = Product::orderBy('code')->get(['id', 'code', 'name']);
        $makers = Maker::orderBy('name')->get(['id', 'code', 'name', 'category'])->keyBy('id');

        $goodList = "'" . implode("','", [PartUnit::STATUS_DONE, PartUnit::STATUS_SUPPLIED]) . "'";
        $holdList = "'" . implode("','", [PartUnit::STATUS_HOLD, PartUnit::STATUS_SCRAP, PartUnit::STATUS_DECLINED]) . "'";

        $rows = DB::table('part_units')
            ->selectRaw("
                maker_id,
                allocated_product_id,
                COUNT(*) as total_count,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as available_count,
                SUM(CASE WHEN status IN ({$goodList}) THEN 1 ELSE 0 END) as good_count,
                SUM(CASE WHEN status IN ({$holdList}) THEN 1 ELSE 0 END) as hold_count
            ", [PartUnit::STATUS_TERSEDIA])
            ->groupBy('maker_id', 'allocated_product_id')
            ->get();

        $grouped = [];
        foreach ($rows as $row) {
            $makerKey = $row->maker_id !== null ? (string) $row->maker_id : 'unassigned';
            if (!isset($grouped[$makerKey])) {
                $makerObj = $row->maker_id !== null ? $makers->get($row->maker_id) : null;
                $grouped[$makerKey] = [
                    'maker_id' => $row->maker_id,
                    'maker_code' => $makerObj?->code ?? '-',
                    'maker_name' => $makerObj?->name ?? 'Belum Ada Maker',
                    'category' => $makerObj?->category ?? '-',
                    'total' => 0,
                    'available' => 0,
                    'good' => 0,
                    'hold' => 0,
                    'hold_pct' => 0.0,
                    'by_product' => [],
                ];
            }

            $prodKey = $row->allocated_product_id !== null ? (string) $row->allocated_product_id : 'free';
            $tot = (int) $row->total_count;
            $avail = (int) $row->available_count;
            $good = (int) $row->good_count;
            $hold = (int) $row->hold_count;

            $grouped[$makerKey]['total'] += $tot;
            $grouped[$makerKey]['available'] += $avail;
            $grouped[$makerKey]['good'] += $good;
            $grouped[$makerKey]['hold'] += $hold;
            $grouped[$makerKey]['by_product'][$prodKey] = [
                'total' => $tot,
                'available' => $avail,
                'good' => $good,
                'hold' => $hold,
                'hold_pct' => $tot > 0 ? round(($hold / $tot) * 100, 1) : 0.0,
            ];
        }

        foreach ($grouped as &$entry) {
            $entry['hold_pct'] = $entry['total'] > 0
                ? round(($entry['hold'] / $entry['total']) * 100, 1)
                : 0.0;
        }
        unset($entry);

        // Urutkan nama maker alfabetis, "Belum Ada Maker" ditaruh paling akhir
        return collect($grouped)
            ->sortBy(fn ($item) => $item['maker_id'] === null ? 'zzzzzz' : strtolower($item['maker_name']))
            ->values();
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function buildPartUnitsQuery(array $filters): Builder
    {
        $query = PartUnit::query();

        if ($sn = trim((string) ($filters['sn'] ?? ''))) {
            // Prefix search agar memakai index serial_number di MariaDB
            $query->where(function (Builder $w) use ($sn) {
                $w->where('part_units.serial_number', 'like', $sn . '%')
                  ->orWhereHas('activeAssembledSetLinks.assembledSet', fn (Builder $s) => $s->where('primary_sn', 'like', $sn . '%'));
            });
        }

        if ($productId = $filters['product_id'] ?? null) {
            if ($productId === 'free') {
                $query->whereNull('part_units.allocated_product_id');
            } else {
                $query->where('part_units.allocated_product_id', (int) $productId);
            }
        }

        if ($partId = $filters['part_id'] ?? null) {
            $query->where('part_units.part_id', (int) $partId);
        }

        if ($status = trim((string) ($filters['status'] ?? ''))) {
            if ($status === 'HOLD_NG') {
                $query->whereIn('part_units.status', [PartUnit::STATUS_HOLD, PartUnit::STATUS_SCRAP, PartUnit::STATUS_DECLINED]);
            } elseif ($status === 'GOOD_USED') {
                $query->whereIn('part_units.status', [PartUnit::STATUS_DONE, PartUnit::STATUS_SUPPLIED]);
            } else {
                $query->where('part_units.status', $status);
            }
        }

        if ($this->hasMakerShiftDateFilter($filters)) {
            $this->applyMakerShiftDateCriteria($query, $filters);
        }

        return $query;
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function hasMakerShiftDateFilter(array $filters): bool
    {
        return !empty($filters['maker_id'])
            || !empty($filters['shift_id'])
            || !empty($filters['date_from'])
            || !empty($filters['date_to']);
    }

    /**
     * Terapkan kriteria Maker + Shift + Rentang Tanggal Produksi pada unit utama MAUPUN sub-komponennya.
     *
     * @param array<string, mixed> $filters
     */
    private function applyMakerShiftDateCriteria(Builder $query, array $filters): void
    {
        $makerFilter = $filters['maker_id'] ?? null;
        $shiftId = !empty($filters['shift_id']) ? (int) $filters['shift_id'] : null;
        $dateFrom = !empty($filters['date_from']) ? trim((string) $filters['date_from']) : null;
        $dateTo = !empty($filters['date_to']) ? trim((string) $filters['date_to']) : null;

        if ($makerFilter === 'unassigned') {
            $query->whereNull('part_units.maker_id');
            if ($shiftId) {
                $query->where('part_units.shift_id', $shiftId);
            }
            if ($dateFrom) {
                $query->whereDate('part_units.production_date', '>=', $dateFrom);
            }
            if ($dateTo) {
                $query->whereDate('part_units.production_date', '<=', $dateTo);
            }
            return;
        }

        $makerId = $makerFilter ? (int) $makerFilter : null;

        $query->where(function (Builder $outer) use ($makerId, $shiftId, $dateFrom, $dateTo) {
            // Cocok di unit utama
            $outer->where(function (Builder $main) use ($makerId, $shiftId, $dateFrom, $dateTo) {
                if ($makerId) {
                    $main->where('part_units.maker_id', $makerId);
                }
                if ($shiftId) {
                    $main->where('part_units.shift_id', $shiftId);
                }
                if ($dateFrom) {
                    $main->whereDate('part_units.production_date', '>=', $dateFrom);
                }
                if ($dateTo) {
                    $main->whereDate('part_units.production_date', '<=', $dateTo);
                }
            })
            // Atau cocok di sub-komponen penyusun part gabungan (mis. Part 9 / Part 4 di dalam Part 15)
            ->orWhereHas('components', function (Builder $comp) use ($makerId, $shiftId, $dateFrom, $dateTo) {
                if ($makerId) {
                    $comp->where('maker_id', $makerId);
                }
                if ($shiftId) {
                    $comp->where('shift_id', $shiftId);
                }
                if ($dateFrom) {
                    $comp->whereDate('production_date', '>=', $dateFrom);
                }
                if ($dateTo) {
                    $comp->whereDate('production_date', '<=', $dateTo);
                }
            });
        });
    }
}
