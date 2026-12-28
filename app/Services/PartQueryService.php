<?php

namespace App\Services;

use App\Enums\PartPenanda;
use App\Enums\PartTahap;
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
    public const KPI_CACHE_PREFIX = 'gudang_part_kpis_v2_';
    public const FILTER_CACHE_PREFIX = 'gp_filter_';
    public const KPI_CACHE_SECONDS = 180;
    public const PANEL_PER_PAGE = 25;
    public const SETS_PER_PAGE = 25;

    /**
     * Encode parameter filter menjadi hash pendek 12 karakter dan simpan di file cache (24 jam).
     *
     * @param array<string, mixed> $params
     */
    public function encodeFilterHash(array $params): string
    {
        $clean = array_filter([
            'product_id' => isset($params['product_id']) ? (string) $params['product_id'] : '',
            'q' => trim((string) ($params['q'] ?? '')),
            'tahap' => trim((string) ($params['tahap'] ?? '')),
            'penanda' => trim((string) ($params['penanda'] ?? '')),
        ], fn (string $v) => $v !== '');

        ksort($clean);
        $hash = substr(hash_hmac('sha256', (string) json_encode($clean), (string) config('app.key')), 0, 12);
        Cache::store('file')->put(self::FILTER_CACHE_PREFIX . $hash, $clean, now()->addHours(24));

        return $hash;
    }

    /**
     * Decode hash filter dari query parameter ?f=<hash>.
     *
     * @return array<string, string>|null
     */
    public function decodeFilterHash(?string $hash): ?array
    {
        $cleanHash = preg_replace('/[^a-f0-9]/', '', strtolower((string) $hash));
        if ($cleanHash === '' || strlen($cleanHash) !== 12) {
            return null;
        }

        $cached = Cache::store('file')->get(self::FILTER_CACHE_PREFIX . $cleanHash);

        return is_array($cached) ? $cached : null;
    }

    /**
     * 8 Tahap + 3 Kondisi KPI strip (cache file 3 menit saat tanpa filter silang).
     *
     * @param array<string, mixed> $filters
     * @return array{stages: array<string, int>, flags: array<string, int>, total: int}
     */
    public function getKpis(?int $productId = null, array $filters = []): array
    {
        $hasCrossFilter = !empty($filters['tahap']) || !empty($filters['penanda']) || !empty($filters['q']);

        if (!$hasCrossFilter) {
            $cacheKey = self::KPI_CACHE_PREFIX . ($productId ?? 'all');

            return Cache::store('file')->remember($cacheKey, self::KPI_CACHE_SECONDS, fn () => $this->computeKpis([
                'product_id' => $productId,
            ]));
        }

        return $this->computeKpis([
            'product_id' => $productId,
            'q' => $filters['q'] ?? '',
            'tahap' => $filters['tahap'] ?? '',
            'penanda' => $filters['penanda'] ?? '',
        ]);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{stages: array<string, int>, flags: array<string, int>, total: int}
     */
    private function computeKpis(array $filters): array
    {
        $stageQuery = $this->buildFilteredUnitQuery([
            'product_id' => $filters['product_id'] ?? null,
            'q' => $filters['q'] ?? '',
            'penanda' => $filters['penanda'] ?? '',
        ]);

        $tahapCounts = $stageQuery
            ->select('tahap', DB::raw('COUNT(*) as cnt'))
            ->groupBy('tahap')
            ->pluck('cnt', 'tahap')
            ->all();

        $stages = [];
        $stageTotal = 0;
        foreach (PartTahap::ordered() as $stage) {
            $count = (int) ($tahapCounts[$stage->value] ?? 0);
            $stages[$stage->value] = $count;
            $stageTotal += $count;
        }

        $flagQuery = $this->buildFilteredUnitQuery([
            'product_id' => $filters['product_id'] ?? null,
            'q' => $filters['q'] ?? '',
            'tahap' => $filters['tahap'] ?? '',
        ]);

        $flagTotal = (clone $flagQuery)->count();
        $penandaCounts = $flagQuery
            ->whereNotNull('penanda')
            ->select('penanda', DB::raw('COUNT(*) as cnt'))
            ->groupBy('penanda')
            ->pluck('cnt', 'penanda')
            ->all();

        $holdCount = (int) ($penandaCounts[PartPenanda::Hold->value] ?? 0)
            + (int) ($penandaCounts[PartPenanda::Rework->value] ?? 0);
        $declinedCount = (int) ($penandaCounts[PartPenanda::Declined->value] ?? 0);
        $scrapCount = (int) ($penandaCounts[PartPenanda::Scrap->value] ?? 0);

        return [
            'stages' => $stages,
            'flags' => [
                'Good' => max(0, $flagTotal - $holdCount - $declinedCount - $scrapCount),
                'Hold' => $holdCount,
                'Declined' => $declinedCount,
                'Scrap' => $scrapCount,
            ],
            'total' => $stageTotal,
        ];
    }

    public function clearKpiCache(): void
    {
        Cache::store('file')->forget(self::KPI_CACHE_PREFIX . 'all');
        foreach (Product::pluck('id') as $pid) {
            Cache::store('file')->forget(self::KPI_CACHE_PREFIX . $pid);
        }
    }

    /**
     * Ringkasan per jenis Part untuk Tab 1 Daftar Part.
     *
     * @param array<string, mixed> $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function getPartSummaries(array $filters): Collection
    {
        $partsQuery = Part::query()
            ->with(['product:id,code,name', 'componentParts:id,code,name'])
            ->where('role', Part::ROLE_MAIN)
            ->orderBy('product_id')
            ->orderByRaw('CAST(code AS UNSIGNED), code');

        if (!empty($filters['product_id']) && is_numeric($filters['product_id'])) {
            $partsQuery->where('product_id', (int) $filters['product_id']);
        }

        $parts = $partsQuery->get();
        if ($parts->isEmpty()) {
            return collect();
        }

        $makersById = Maker::pluck('name', 'id')->all();

        return $parts->map(function (Part $part) use ($filters, $makersById) {
            $unitQuery = $this->buildFilteredUnitQuery($filters)
                ->where('part_id', $part->id);

            $totalUnits = (clone $unitQuery)->count();
            $inSetCount = (clone $unitQuery)
                ->whereNotNull('set_code')
                ->where('set_code', '!=', '')
                ->count();

            $tahapCounts = (clone $unitQuery)
                ->select('tahap', DB::raw('COUNT(*) as cnt'))
                ->groupBy('tahap')
                ->pluck('cnt', 'tahap')
                ->all();

            // Top 2 makers + "+N lainnya"
            $makerIds = (clone $unitQuery)
                ->whereNotNull('maker_id')
                ->select('maker_id', DB::raw('COUNT(*) as cnt'))
                ->groupBy('maker_id')
                ->orderByDesc('cnt')
                ->pluck('maker_id')
                ->all();

            $topMakers = [];
            foreach (array_slice($makerIds, 0, 2) as $mId) {
                if (isset($makersById[$mId])) {
                    $topMakers[] = $makersById[$mId];
                }
            }
            $extraMakerCount = max(0, count($makerIds) - 2);

            $componentSummary = [];
            if ($part->is_composite && $part->componentParts->isNotEmpty()) {
                foreach ($part->componentParts as $comp) {
                    $compMakerIds = PartUnitComponent::query()
                        ->where('component_part_id', $comp->id)
                        ->whereNotNull('maker_id')
                        ->whereIn('part_unit_id', (clone $unitQuery)->select('id'))
                        ->select('maker_id', DB::raw('COUNT(*) as cnt'))
                        ->groupBy('maker_id')
                        ->orderByDesc('cnt')
                        ->pluck('maker_id')
                        ->all();

                    $compMakers = [];
                    foreach (array_slice($compMakerIds, 0, 2) as $cmId) {
                        if (isset($makersById[$cmId])) {
                            $compMakers[] = $makersById[$cmId];
                        }
                    }

                    $componentSummary[] = [
                        'code' => $comp->code,
                        'name' => $comp->name,
                        'makers' => $compMakers,
                        'extra_count' => max(0, count($compMakerIds) - 2),
                    ];
                }
            }

            return [
                'part' => $part,
                'total_units' => $totalUnits,
                'in_set_count' => $inSetCount,
                'tahap_counts' => $tahapCounts,
                'top_makers' => $topMakers,
                'extra_maker_count' => $extraMakerCount,
                'component_summary' => $componentSummary,
            ];
        })->values();
    }

    /**
     * Header resep & daftar maker penyusun untuk Slide-Over Side Panel.
     *
     * @return array<int, array{code: string, name: string, makers: array<int, string>}>
     */
    public function getPartComponentRecipeSummary(Part $part): array
    {
        if (!$part->is_composite) {
            return [];
        }

        $part->loadMissing('componentParts:id,code,name');
        $makersById = Maker::pluck('name', 'id')->all();

        return $part->componentParts->map(function (Part $comp) use ($part, $makersById) {
            $makerIds = PartUnitComponent::query()
                ->where('component_part_id', $comp->id)
                ->whereNotNull('maker_id')
                ->whereHas('partUnit', fn ($q) => $q->where('part_id', $part->id))
                ->distinct()
                ->pluck('maker_id')
                ->all();

            $names = [];
            foreach ($makerIds as $mId) {
                if (isset($makersById[$mId])) {
                    $names[] = $makersById[$mId];
                }
            }

            return [
                'code' => $comp->code,
                'name' => $comp->name,
                'makers' => $names,
            ];
        })->values()->all();
    }

    /**
     * Server-side paginated unit SN list untuk Side Panel (25 baris/halaman).
     *
     * @param array<string, mixed> $filters
     */
    public function paginatePartUnitsForPanel(Part $part, array $filters): Paginator
    {
        return $this->buildFilteredUnitQuery($filters)
            ->where('part_id', $part->id)
            ->with([
                'maker:id,name',
                'components:id,part_unit_id,component_part_id,maker_id',
                'components.componentPart:id,code,name',
                'components.maker:id,name',
            ])
            ->orderByDesc('last_event_at')
            ->orderByDesc('id')
            ->paginate(self::PANEL_PER_PAGE);
    }

    /**
     * Daftar Set aktif (Tab 2 Daftar Set, 25 set/halaman).
     *
     * @param array<string, mixed> $filters
     * @return array{paginator: Paginator, unitsBySet: Collection<string, Collection<int, PartUnit>>}
     */
    public function paginateSets(array $filters): array
    {
        $base = $this->buildFilteredUnitQuery($filters)
            ->whereNotNull('set_code')
            ->where('set_code', '!=', '');

        $paginator = $base
            ->select('product_id', 'set_code')
            ->selectRaw('MAX(wo_number) as wo_number')
            ->selectRaw('MAX(last_event_at) as latest_event_at')
            ->groupBy('product_id', 'set_code')
            ->orderByDesc('latest_event_at')
            ->orderBy('set_code')
            ->paginate(self::SETS_PER_PAGE)
            ->withQueryString();

        $setCodes = collect($paginator->items())->pluck('set_code')->filter()->unique()->values()->all();

        $unitsBySet = collect();
        if (!empty($setCodes)) {
            $unitsBySet = PartUnit::query()
                ->with([
                    'product:id,code,name',
                    'part:id,code,name,is_composite',
                    'maker:id,name',
                    'components:id,part_unit_id,component_part_id,maker_id',
                    'components.componentPart:id,code,name',
                    'components.maker:id,name',
                ])
                ->whereIn('set_code', $setCodes)
                ->when(!empty($filters['product_id']) && is_numeric($filters['product_id']), fn ($q) => $q->where('product_id', (int) $filters['product_id']))
                ->orderByDesc('part_id')
                ->get()
                ->groupBy('set_code');
        }

        return [
            'paginator' => $paginator,
            'unitsBySet' => $unitsBySet,
        ];
    }

    /**
     * Detail 1 unit SN lengkap + pasangan set + timeline part_status_logs.
     *
     * @return array<string, mixed>
     */
    public function getUnitDetail(PartUnit $unit): array
    {
        $unit->load([
            'product:id,code,name',
            'part:id,code,name,is_composite',
            'maker:id,name',
            'components.componentPart:id,code,name',
            'components.maker:id,name',
            'statusLogs' => fn ($q) => $q->orderByDesc('occurred_at')->orderByDesc('id'),
        ]);

        $pairedUnits = collect();
        if (!empty($unit->set_code)) {
            $pairedUnits = PartUnit::query()
                ->with([
                    'part:id,code,name,is_composite',
                    'maker:id,name',
                    'components.componentPart:id,code,name',
                    'components.maker:id,name',
                ])
                ->where('product_id', $unit->product_id)
                ->where('set_code', $unit->set_code)
                ->orderByRaw('CAST((SELECT code FROM parts WHERE parts.id = part_units.part_id) AS UNSIGNED) DESC')
                ->get();
        }

        return [
            'unit' => $unit,
            'paired_units' => $pairedUnits,
        ];
    }

    /**
     * Stream export CSV via cursor() mengikuti filter aktif.
     *
     * @param resource $outputStream
     * @param array<string, mixed> $filters
     */
    public function streamExportCsv($outputStream, array $filters): void
    {
        DB::disableQueryLog();

        fwrite($outputStream, "\xEF\xBB\xBF");
        fputcsv($outputStream, [
            'Produk',
            'Part',
            'Serial Number',
            'Maker',
            'Maker Penyusun',
            'Set Code',
            'WO Number',
            'Tahap',
            'Kondisi',
            'Update Terakhir',
        ]);

        $partsById = Part::query()->get(['id', 'code', 'name', 'is_composite'])->keyBy('id');
        $makersById = Maker::query()->pluck('name', 'id')->all();
        $productsById = Product::query()->pluck('code', 'id')->all();

        $query = $this->buildFilteredUnitQuery($filters)->orderBy('id');

        foreach ($query->cursor() as $unit) {
            $part = $partsById->get($unit->part_id);
            $makerName = $unit->maker_id ? ($makersById[$unit->maker_id] ?? '') : '';
            $productCode = $productsById[$unit->product_id] ?? '';

            $componentSummary = '';
            if ($part && $part->is_composite) {
                $compRows = PartUnitComponent::query()
                    ->where('part_unit_id', $unit->id)
                    ->get(['component_part_id', 'maker_id']);

                $pairs = [];
                foreach ($compRows as $compRow) {
                    $cPart = $partsById->get($compRow->component_part_id);
                    $cCode = $cPart?->code ?? (string) $compRow->component_part_id;
                    $cMaker = $compRow->maker_id ? ($makersById[$compRow->maker_id] ?? '-') : '-';
                    $pairs[] = "Part {$cCode}: {$cMaker}";
                }
                $componentSummary = implode('; ', $pairs);
            }

            fputcsv($outputStream, [
                $productCode,
                $part ? "Part {$part->code}" : '',
                $unit->sn,
                $makerName,
                $componentSummary,
                $unit->set_code ?? '',
                $unit->wo_number ?? '',
                $unit->tahap?->value ?? '',
                $unit->penanda ? $unit->penanda->displayLabel() : 'Good',
                $unit->last_event_at?->format('Y-m-d H:i:s') ?? '',
            ]);
        }
    }

    /**
     * Query builder filter universal: product_id, q (SN/Set/WO/Maker), tahap, penanda, maker_id.
     *
     * @param array<string, mixed> $filters
     */
    public function buildFilteredUnitQuery(array $filters): Builder
    {
        $query = PartUnit::query();

        if (!empty($filters['product_id']) && is_numeric($filters['product_id'])) {
            $query->where('product_id', (int) $filters['product_id']);
        }

        if (!empty($filters['tahap'])) {
            $query->where('tahap', trim((string) $filters['tahap']));
        }

        if (!empty($filters['penanda'])) {
            $kondisi = trim((string) $filters['penanda']);
            if ($kondisi === 'Good') {
                $query->whereNull('penanda');
            } elseif ($kondisi === 'Hold') {
                $query->whereIn('penanda', [PartPenanda::Hold->value, PartPenanda::Rework->value]);
            } else {
                $query->where('penanda', $kondisi);
            }
        }

        if (isset($filters['maker_id']) && $filters['maker_id'] !== '') {
            if ($filters['maker_id'] === 'unassigned') {
                $query->whereNull('maker_id');
            } elseif (is_numeric($filters['maker_id'])) {
                $mId = (int) $filters['maker_id'];
                $query->where(function (Builder $q) use ($mId) {
                    $q->where('maker_id', $mId)
                        ->orWhereHas('components', fn (Builder $cq) => $cq->where('maker_id', $mId));
                });
            }
        }

        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $upperPrefix = strtoupper($escaped) . '%';
            $likeAny = '%' . $escaped . '%';

            $query->where(function (Builder $q) use ($upperPrefix, $likeAny) {
                $q->where('sn', 'like', $upperPrefix)
                    ->orWhere('set_code', 'like', $upperPrefix)
                    ->orWhere('wo_number', 'like', $upperPrefix)
                    ->orWhereHas('maker', fn (Builder $mq) => $mq->where('name', 'like', $likeAny))
                    ->orWhereHas('components.maker', fn (Builder $cmq) => $cmq->where('name', 'like', $likeAny));
            });
        }

        return $query;
    }
}
