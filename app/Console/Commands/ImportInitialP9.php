<?php

namespace App\Console\Commands;

use App\Models\AssembledSet;
use App\Models\AssembledSetPart;
use App\Models\Part;
use App\Models\PartUnit;
use App\Models\Product;
use App\Services\CsvStreamReader;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportInitialP9 extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'gudang:import-initial-p9
                            {--dir= : Direktori berisi CSV snapshot P9 (default: storage/app/p9_import)}
                            {--stocks= : Path khusus file master_stocks.csv}
                            {--assemblies= : Path khusus file assemblies.csv}
                            {--replacements= : Path khusus file part_replacement_requests.csv}';

    /**
     * The console command description.
     */
    protected $description = 'Import snapshot CSV awal dari Final Assy P9 secara bertahap (chunk 500 upsert, maker_id NULL)';

    private const CHUNK_SIZE = 500;

    public function __construct(
        private readonly CsvStreamReader $csvReader
    ) {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        DB::disableQueryLog();

        $product = Product::where('code', 'P9')->first();
        if (!$product) {
            $this->error('Produk P9 belum ada di tabel products. Jalankan seeder terlebih dahulu.');
            return self::FAILURE;
        }

        $baseDir = $this->option('dir') ?: storage_path('app/p9_import');
        $stocksFile = $this->option('stocks') ?: $baseDir . DIRECTORY_SEPARATOR . 'master_stocks.csv';
        $assembliesFile = $this->option('assemblies') ?: $baseDir . DIRECTORY_SEPARATOR . 'assemblies.csv';
        $replacementsFile = $this->option('replacements') ?: $baseDir . DIRECTORY_SEPARATOR . 'part_replacement_requests.csv';

        if (!is_file($stocksFile) && !is_file($assembliesFile) && !is_file($replacementsFile)) {
            $this->error("Tidak ada file CSV snapshot ditemukan di: {$baseDir}");
            return self::FAILURE;
        }

        $partIdsByCode = Part::pluck('id', 'part_code')->all();

        if (is_file($stocksFile)) {
            $count = $this->importMasterStocks($stocksFile, $product->id, $partIdsByCode);
            $this->info("- master_stocks selesai diimport/upsert: {$count} baris");
        } else {
            $this->warn("- File master_stocks tidak ditemukan, dilewati ({$stocksFile})");
        }

        if (is_file($assembliesFile)) {
            $count = $this->importAssemblies($assembliesFile, $product->id, $partIdsByCode);
            $this->info("- assemblies selesai diimport/upsert: {$count} set");
        } else {
            $this->warn("- File assemblies tidak ditemukan, dilewati ({$assembliesFile})");
        }

        if (is_file($replacementsFile)) {
            $count = $this->importReplacements($replacementsFile, $product->id, $partIdsByCode);
            $this->info("- part_replacement_requests selesai diproses: {$count} item penggantian");
        } else {
            $this->warn("- File part_replacement_requests tidak ditemukan, dilewati ({$replacementsFile})");
        }

        $this->info('Import snapshot awal P9 selesai.');
        return self::SUCCESS;
    }

    /**
     * @param array<string, int> $partIdsByCode
     */
    private function importMasterStocks(string $filePath, int $productId, array &$partIdsByCode): int
    {
        $total = 0;
        $now = now()->toDateTimeString();

        foreach ($this->csvReader->readChunks($filePath, self::CHUNK_SIZE) as $chunk) {
            $rows = [];
            $dedup = [];

            foreach ($chunk as $item) {
                $r = $item['data'];
                $partCode = trim((string) ($r['part_code'] ?? $r['part_type'] ?? ''));
                $sn = trim((string) ($r['serial_number'] ?? $r['sn'] ?? ''));

                if ($partCode === '' || $sn === '') {
                    continue;
                }

                $partId = $this->ensurePartId($partCode, $partIdsByCode);
                $dedupKey = "{$partId}|{$sn}";
                if (isset($dedup[$dedupKey])) {
                    continue;
                }
                $dedup[$dedupKey] = true;

                $status = trim((string) ($r['status'] ?? PartUnit::STATUS_TERSEDIA)) ?: PartUnit::STATUS_TERSEDIA;
                $isReplaced = (bool) ((int) ($r['is_replaced_from_assy'] ?? 0));
                $reason = $this->nullIfEmpty($r['reason'] ?? $r['last_reason'] ?? null);
                $eventAt = $this->parseTimestampOrFallback($r['updated_at'] ?? $r['created_at'] ?? null, $now);

                $rows[] = [
                    'part_id' => $partId,
                    'serial_number' => $sn,
                    'incoming_batch_id' => null,
                    'maker_id' => null,
                    'shift_id' => null,
                    'production_date' => null,
                    'allocated_product_id' => $productId,
                    'status' => $status,
                    'is_replaced_from_assy' => $isReplaced ? 1 : 0,
                    'last_reason' => $reason,
                    'last_event_at' => $eventAt,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (!empty($rows)) {
                PartUnit::upsert(
                    $rows,
                    ['part_id', 'serial_number'],
                    ['allocated_product_id', 'status', 'is_replaced_from_assy', 'last_reason', 'last_event_at', 'updated_at']
                );
                $total += count($rows);
            }
        }

        return $total;
    }

    /**
     * @param array<string, int> $partIdsByCode
     */
    private function importAssemblies(string $filePath, int $productId, array &$partIdsByCode): int
    {
        $total = 0;
        $now = now()->toDateTimeString();

        foreach ($this->csvReader->readChunks($filePath, self::CHUNK_SIZE) as $chunk) {
            $setRows = [];
            $partsByExtId = [];
            $neededUnits = [];

            foreach ($chunk as $item) {
                $r = $item['data'];
                $extId = (int) ($r['external_assembly_id'] ?? $r['id'] ?? 0);
                if ($extId <= 0) {
                    continue;
                }

                $p15 = $this->nullIfEmpty($r['part15_sn'] ?? $r['primary_sn'] ?? null);
                $p12 = $this->nullIfEmpty($r['part12_sn'] ?? null);
                $p1 = $this->nullIfEmpty($r['part1_sn'] ?? null);
                $primarySn = $this->nullIfEmpty($r['primary_sn'] ?? $p15);

                $assembledAt = $this->parseNullableTimestamp($r['finished_at'] ?? $r['assembled_at'] ?? $r['started_at'] ?? null);
                $lastEventAt = $this->parseTimestampOrFallback($r['updated_at'] ?? $r['created_at'] ?? null, $now);

                $setRows[$extId] = [
                    'product_id' => $productId,
                    'external_assembly_id' => $extId,
                    'tray_code' => $this->nullIfEmpty($r['tray_code'] ?? null),
                    'set_number' => isset($r['set_number']) && $r['set_number'] !== '' ? (int) $r['set_number'] : null,
                    'primary_sn' => $primarySn,
                    'assy_status' => $this->nullIfEmpty($r['assy_status'] ?? $r['status'] ?? null),
                    'tf1_status' => $this->nullIfEmpty($r['tf1_status'] ?? $r['assy_test_status'] ?? null),
                    'qc_status' => $this->nullIfEmpty($r['qc_status'] ?? null),
                    'wh_status' => $this->nullIfEmpty($r['wh_status'] ?? $r['warehouse_receipt_status'] ?? null),
                    'do_number' => $this->nullIfEmpty($r['do_number'] ?? null),
                    'assembled_at' => $assembledAt,
                    'last_event_at' => $lastEventAt,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $setPartRefs = [];
                foreach (['15' => $p15, '12' => $p12, '1' => $p1] as $partCode => $sn) {
                    if ($sn !== null && $sn !== '-') {
                        $partId = $this->ensurePartId($partCode, $partIdsByCode);
                        $setPartRefs[] = [$partId, $sn];
                        $neededUnits["{$partId}|{$sn}"] = [
                            'part_id' => $partId,
                            'serial_number' => $sn,
                            'allocated_product_id' => $productId,
                            'status' => PartUnit::STATUS_DONE,
                            'last_event_at' => $lastEventAt,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }
                $partsByExtId[$extId] = ['refs' => $setPartRefs, 'linked_at' => $assembledAt ?? $lastEventAt];
            }

            if (empty($setRows)) {
                continue;
            }

            DB::transaction(function () use ($productId, $setRows, $neededUnits, $partsByExtId, $now) {
                AssembledSet::upsert(
                    array_values($setRows),
                    ['product_id', 'external_assembly_id'],
                    ['tray_code', 'set_number', 'primary_sn', 'assy_status', 'tf1_status', 'qc_status', 'wh_status', 'do_number', 'assembled_at', 'last_event_at', 'updated_at']
                );

                if (!empty($neededUnits)) {
                    PartUnit::insertOrIgnore(array_values($neededUnits));
                }

                $extIds = array_keys($setRows);
                $setIdMap = AssembledSet::where('product_id', $productId)
                    ->whereIn('external_assembly_id', $extIds)
                    ->pluck('id', 'external_assembly_id')
                    ->all();

                $unitIdMap = $this->fetchUnitIdMap(array_values($neededUnits));

                $existingLinks = AssembledSetPart::whereIn('assembled_set_id', array_values($setIdMap))
                    ->get(['assembled_set_id', 'part_unit_id', 'link_status'])
                    ->mapWithKeys(fn ($l) => ["{$l->assembled_set_id}|{$l->part_unit_id}|{$l->link_status}" => true])
                    ->all();

                $linkInserts = [];
                foreach ($partsByExtId as $extId => $meta) {
                    $setId = $setIdMap[$extId] ?? null;
                    if (!$setId) {
                        continue;
                    }
                    foreach ($meta['refs'] as [$partId, $sn]) {
                        $unitId = $unitIdMap["{$partId}|{$sn}"] ?? null;
                        if (!$unitId) {
                            continue;
                        }
                        if (isset($existingLinks["{$setId}|{$unitId}|" . AssembledSetPart::LINK_ACTIVE])
                            || isset($existingLinks["{$setId}|{$unitId}|" . AssembledSetPart::LINK_REPLACED])) {
                            continue;
                        }

                        $linkInserts[] = [
                            'assembled_set_id' => $setId,
                            'part_unit_id' => $unitId,
                            'link_status' => AssembledSetPart::LINK_ACTIVE,
                            'linked_at' => $meta['linked_at'],
                            'replaced_at' => null,
                            'replace_reason' => null,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                        $existingLinks["{$setId}|{$unitId}|" . AssembledSetPart::LINK_ACTIVE] = true;
                    }
                }

                foreach (array_chunk($linkInserts, 500) as $linkChunk) {
                    AssembledSetPart::insert($linkChunk);
                }
            });

            $total += count($setRows);
        }

        return $total;
    }

    /**
     * @param array<string, int> $partIdsByCode
     */
    private function importReplacements(string $filePath, int $productId, array &$partIdsByCode): int
    {
        $total = 0;
        $now = now()->toDateTimeString();

        foreach ($this->csvReader->readChunks($filePath, self::CHUNK_SIZE) as $chunk) {
            $parsedItems = [];
            $neededUnits = [];
            $extIds = [];

            foreach ($chunk as $item) {
                $r = $item['data'];
                $extId = (int) ($r['external_assembly_id'] ?? $r['assembly_id'] ?? 0);
                if ($extId <= 0) {
                    continue;
                }

                $entries = $this->extractReplacementEntries($r);
                if (empty($entries)) {
                    continue;
                }

                $extIds[$extId] = true;
                $verifiedAt = $this->parseTimestampOrFallback($r['verified_at'] ?? $r['updated_at'] ?? null, $now);

                foreach ($entries as $entry) {
                    $partId = $this->ensurePartId($entry['part_code'], $partIdsByCode);
                    $oldSn = $entry['old_sn'];
                    $newSn = $entry['new_sn'];
                    $oldStatus = $entry['old_new_status'];

                    if ($oldSn !== '') {
                        $neededUnits["{$partId}|{$oldSn}"] = [
                            'part_id' => $partId,
                            'serial_number' => $oldSn,
                            'allocated_product_id' => $oldStatus === PartUnit::STATUS_TERSEDIA ? null : $productId,
                            'status' => $oldStatus,
                            'is_replaced_from_assy' => $oldStatus === PartUnit::STATUS_TERSEDIA ? 0 : 1,
                            'last_reason' => $entry['reason'],
                            'last_event_at' => $verifiedAt,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }

                    if ($newSn !== '') {
                        $neededUnits["{$partId}|{$newSn}"] = [
                            'part_id' => $partId,
                            'serial_number' => $newSn,
                            'allocated_product_id' => $productId,
                            'status' => PartUnit::STATUS_SUPPLIED,
                            'is_replaced_from_assy' => 0,
                            'last_reason' => null,
                            'last_event_at' => $verifiedAt,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }

                    $parsedItems[] = [
                        'ext_id' => $extId,
                        'part_id' => $partId,
                        'part_code' => $entry['part_code'],
                        'old_sn' => $oldSn,
                        'new_sn' => $newSn,
                        'reason' => $entry['reason'],
                        'verified_at' => $verifiedAt,
                    ];
                }
            }

            if (empty($parsedItems)) {
                continue;
            }

            DB::transaction(function () use ($productId, $extIds, $neededUnits, $parsedItems, $now) {
                if (!empty($neededUnits)) {
                    PartUnit::insertOrIgnore(array_values($neededUnits));
                }

                $setIdMap = AssembledSet::where('product_id', $productId)
                    ->whereIn('external_assembly_id', array_keys($extIds))
                    ->pluck('id', 'external_assembly_id')
                    ->all();

                $unitIdMap = $this->fetchUnitIdMap(array_values($neededUnits));

                foreach ($parsedItems as $entry) {
                    $setId = $setIdMap[$entry['ext_id']] ?? null;
                    if (!$setId) {
                        continue;
                    }

                    if ($entry['old_sn'] !== '' && isset($unitIdMap["{$entry['part_id']}|{$entry['old_sn']}"])) {
                        $oldUnitId = $unitIdMap["{$entry['part_id']}|{$entry['old_sn']}"];

                        $updated = AssembledSetPart::where('assembled_set_id', $setId)
                            ->where('part_unit_id', $oldUnitId)
                            ->where('link_status', AssembledSetPart::LINK_ACTIVE)
                            ->update([
                                'link_status' => AssembledSetPart::LINK_REPLACED,
                                'replaced_at' => $entry['verified_at'],
                                'replace_reason' => $entry['reason'],
                                'updated_at' => $now,
                            ]);

                        if ($updated === 0) {
                            $hasReplaced = AssembledSetPart::where('assembled_set_id', $setId)
                                ->where('part_unit_id', $oldUnitId)
                                ->where('link_status', AssembledSetPart::LINK_REPLACED)
                                ->exists();

                            if (!$hasReplaced) {
                                AssembledSetPart::create([
                                    'assembled_set_id' => $setId,
                                    'part_unit_id' => $oldUnitId,
                                    'link_status' => AssembledSetPart::LINK_REPLACED,
                                    'linked_at' => $entry['verified_at'],
                                    'replaced_at' => $entry['verified_at'],
                                    'replace_reason' => $entry['reason'],
                                ]);
                            }
                        }
                    }

                    if ($entry['new_sn'] !== '' && isset($unitIdMap["{$entry['part_id']}|{$entry['new_sn']}"])) {
                        $newUnitId = $unitIdMap["{$entry['part_id']}|{$entry['new_sn']}"];

                        $existsLink = AssembledSetPart::where('assembled_set_id', $setId)
                            ->where('part_unit_id', $newUnitId)
                            ->exists();

                        if (!$existsLink) {
                            AssembledSetPart::create([
                                'assembled_set_id' => $setId,
                                'part_unit_id' => $newUnitId,
                                'link_status' => AssembledSetPart::LINK_ACTIVE,
                                'linked_at' => $entry['verified_at'],
                            ]);
                        }
                    }
                }
            });

            $total += count($parsedItems);
        }

        return $total;
    }

    /**
     * @param array<string, ?string> $row
     * @return array<int, array{part_code: string, old_sn: string, new_sn: string, old_new_status: string, reason: ?string}>
     */
    private function extractReplacementEntries(array $row): array
    {
        if (isset($row['part_code']) || isset($row['part_type'])) {
            $partCode = trim((string) ($row['part_code'] ?? $row['part_type'] ?? ''));
            if ($partCode === '') {
                return [];
            }

            return [[
                'part_code' => $partCode,
                'old_sn' => trim((string) ($row['old_serial_number'] ?? $row['old_sn'] ?? '')),
                'new_sn' => trim((string) ($row['new_serial_number'] ?? $row['new_sn'] ?? '')),
                'old_new_status' => trim((string) ($row['old_new_status'] ?? $row['old_part_status'] ?? PartUnit::STATUS_HOLD)) ?: PartUnit::STATUS_HOLD,
                'reason' => $this->nullIfEmpty($row['reason'] ?? $row['admin_notes'] ?? null),
            ]];
        }

        $decoded = json_decode((string) ($row['replacements_json'] ?? '[]'), true);
        if (!is_array($decoded)) {
            return [];
        }
        if (isset($decoded['part_type'])) {
            $decoded = [$decoded];
        }

        $entries = [];
        $fallbackOldStatus = trim((string) ($row['old_part_status'] ?? PartUnit::STATUS_HOLD)) ?: PartUnit::STATUS_HOLD;
        if ($fallbackOldStatus === 'Rework') {
            $fallbackOldStatus = PartUnit::STATUS_HOLD;
        }
        $fallbackReason = $this->nullIfEmpty($row['reason'] ?? $row['admin_notes'] ?? null);

        foreach ($decoded as $item) {
            if (!is_array($item)) {
                continue;
            }
            $partCode = trim((string) ($item['part_type'] ?? $item['part_code'] ?? ''));
            if ($partCode === '') {
                continue;
            }

            $entries[] = [
                'part_code' => $partCode,
                'old_sn' => trim((string) ($item['old_sn'] ?? $item['old_serial_number'] ?? '')),
                'new_sn' => trim((string) ($item['new_sn'] ?? $item['new_serial_number'] ?? '')),
                'old_new_status' => $fallbackOldStatus,
                'reason' => $this->nullIfEmpty($item['reason'] ?? $fallbackReason),
            ];
        }

        return $entries;
    }

    /**
     * @param array<string, int> $partIdsByCode
     */
    private function ensurePartId(string $partCode, array &$partIdsByCode): int
    {
        if (isset($partIdsByCode[$partCode])) {
            return (int) $partIdsByCode[$partCode];
        }

        $part = Part::firstOrCreate(
            ['part_code' => $partCode],
            ['name' => "Part {$partCode}", 'role' => Part::ROLE_MAIN, 'is_composite' => false]
        );
        $partIdsByCode[$partCode] = $part->id;

        return $part->id;
    }

    /**
     * @param array<int, array<string, mixed>> $units
     * @return array<string, int>
     */
    private function fetchUnitIdMap(array $units): array
    {
        if (empty($units)) {
            return [];
        }

        $partIds = array_values(array_unique(array_column($units, 'part_id')));
        $sns = array_values(array_unique(array_column($units, 'serial_number')));

        $rows = PartUnit::whereIn('part_id', $partIds)
            ->whereIn('serial_number', $sns)
            ->get(['id', 'part_id', 'serial_number']);

        $map = [];
        foreach ($rows as $u) {
            $map["{$u->part_id}|{$u->serial_number}"] = $u->id;
        }

        return $map;
    }

    private function nullIfEmpty(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);

        return ($trimmed === '' || $trimmed === '-') ? null : $trimmed;
    }

    private function parseNullableTimestamp(?string $value): ?string
    {
        $clean = $this->nullIfEmpty($value);
        if ($clean === null) {
            return null;
        }

        return Carbon::parse($clean)->toDateTimeString();
    }

    private function parseTimestampOrFallback(?string $value, string $fallback): string
    {
        return $this->parseNullableTimestamp($value) ?? $fallback;
    }
}
