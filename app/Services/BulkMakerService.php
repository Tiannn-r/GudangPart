<?php

namespace App\Services;

use App\Models\Maker;
use App\Models\Part;
use App\Models\PartUnit;
use App\Models\PartUnitComponent;
use Illuminate\Support\Facades\DB;

class BulkMakerService
{
    private const CHUNK_SIZE = 500;

    public function __construct(
        private readonly CsvStreamReader $csvReader
    ) {
    }

    /**
     * Isi maker massal untuk unit yang dipilih di tabel UI (termasuk sub-komponen jika ada).
     *
     * @param array<int, int|string> $unitIds
     * @param array<int|string, int|string|null> $componentMakerIds [component_part_id => maker_id]
     */
    public function assignBulkFromUi(array $unitIds, ?int $makerId, array $componentMakerIds = []): int
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $unitIds), fn (int $id) => $id > 0)));
        if (empty($cleanIds)) {
            return 0;
        }

        $cleanCompMakers = [];
        foreach ($componentMakerIds as $compPartId => $compMakerId) {
            $cPartId = (int) $compPartId;
            $cMakerId = $compMakerId !== null && $compMakerId !== '' ? (int) $compMakerId : null;
            if ($cPartId > 0 && $cMakerId !== null) {
                $cleanCompMakers[$cPartId] = $cMakerId;
            }
        }

        return DB::transaction(function () use ($cleanIds, $makerId, $cleanCompMakers) {
            $updated = 0;

            if ($makerId !== null) {
                $updated = PartUnit::whereIn('id', $cleanIds)->update([
                    'maker_id' => $makerId,
                    'updated_at' => now(),
                ]);
            }

            if (!empty($cleanCompMakers)) {
                $compositeUnits = PartUnit::with('part:id,is_composite')
                    ->whereIn('id', $cleanIds)
                    ->get(['id', 'part_id']);

                $now = now()->toDateTimeString();
                $upserts = [];

                foreach ($compositeUnits as $unit) {
                    if (!$unit->part?->is_composite) {
                        continue;
                    }
                    foreach ($cleanCompMakers as $compPartId => $compMakerId) {
                        $upserts[] = [
                            'part_unit_id' => $unit->id,
                            'component_part_id' => $compPartId,
                            'maker_id' => $compMakerId,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }

                foreach (array_chunk($upserts, self::CHUNK_SIZE) as $chunk) {
                    PartUnitComponent::upsert(
                        $chunk,
                        ['part_unit_id', 'component_part_id'],
                        ['maker_id', 'updated_at']
                    );
                }

                if ($updated === 0 && !empty($upserts)) {
                    $updated = $compositeUnits->filter(fn ($u) => (bool) $u->part?->is_composite)->count();
                }
            }

            return $updated;
        });
    }

    /**
     * Stream daftar part tanpa maker (maker_id IS NULL) ke CSV hemat RAM.
     */
    public function writeMissingMakerCsv($outputStream, ?string $partCode = null): void
    {
        DB::disableQueryLog();

        fwrite($outputStream, "\xEF\xBB\xBF");

        $components = Part::where('role', Part::ROLE_COMPONENT)
            ->orderBy('part_code')
            ->get(['id', 'part_code']);

        $headers = ['part_code', 'serial_number', 'status', 'set_code', 'maker_name'];
        foreach ($components as $comp) {
            $headers[] = "comp_{$comp->part_code}_maker";
        }
        fputcsv($outputStream, $headers);

        $query = PartUnit::query()
            ->with('part:id,part_code')
            ->whereNull('maker_id');

        if ($partCode !== null && trim($partCode) !== '') {
            $cleanCode = trim($partCode);
            $query->whereHas('part', fn ($q) => $q->where('part_code', $cleanCode));
        }

        foreach ($query->orderBy('id')->cursor() as $unit) {
            $row = [
                $unit->part?->part_code,
                $unit->serial_number,
                $unit->status,
                $unit->set_code,
                '',
            ];
            foreach ($components as $comp) {
                $row[] = '';
            }
            fputcsv($outputStream, $row);
        }
    }

    /**
     * Upload CSV isi maker secara chunked (500 baris per transaksi).
     *
     * @return array{
     *     processed_rows: int,
     *     updated_units: int,
     *     updated_components: int,
     *     skipped_rows: int,
     *     errors: array<int, string>
     * }
     */
    public function importMakerCsv(string $filePath, bool $onlyEmptyMaker = true, bool $autoCreateMaker = false): array
    {
        DB::disableQueryLog();

        $makersByName = $this->buildMakerLookup();
        $partsByCode = Part::with('componentParts:id,part_code')->get()->keyBy('part_code');

        $processed = 0;
        $updatedUnits = 0;
        $updatedComponents = 0;
        $skipped = 0;
        $errors = [];

        foreach ($this->csvReader->readChunks($filePath, self::CHUNK_SIZE) as $chunk) {
            $lookupPartIds = [];
            $lookupSns = [];

            foreach ($chunk as $item) {
                $r = $item['data'];
                $partCode = trim((string) ($r['part_code'] ?? $r['part_type'] ?? ''));
                $sn = trim((string) ($r['serial_number'] ?? $r['sn'] ?? ''));
                $part = $partsByCode->get($partCode);

                if ($part && $sn !== '') {
                    $lookupPartIds[$part->id] = $part->id;
                    $lookupSns[$sn] = $sn;
                }
            }

            $unitsMap = [];
            if (!empty($lookupPartIds) && !empty($lookupSns)) {
                $fetched = PartUnit::whereIn('part_id', array_values($lookupPartIds))
                    ->whereIn('serial_number', array_values($lookupSns))
                    ->get();

                foreach ($fetched as $u) {
                    $unitsMap["{$u->part_id}|{$u->serial_number}"] = $u;
                }
            }

            $now = now()->toDateTimeString();
            $componentUpserts = [];

            DB::transaction(function () use (
                $chunk,
                $partsByCode,
                &$makersByName,
                $unitsMap,
                $onlyEmptyMaker,
                $autoCreateMaker,
                $now,
                &$processed,
                &$updatedUnits,
                &$skipped,
                &$errors,
                &$componentUpserts
            ) {
                foreach ($chunk as $item) {
                    $line = $item['line'];
                    $r = $item['data'];
                    $processed++;

                    $partCode = trim((string) ($r['part_code'] ?? $r['part_type'] ?? ''));
                    $sn = trim((string) ($r['serial_number'] ?? $r['sn'] ?? ''));

                    if ($partCode === '' || $sn === '') {
                        $skipped++;
                        $this->pushError($errors, "Baris {$line}: part_code atau serial_number kosong.");
                        continue;
                    }

                    $part = $partsByCode->get($partCode);
                    if (!$part) {
                        $skipped++;
                        $this->pushError($errors, "Baris {$line}: part_code '{$partCode}' tidak ditemukan.");
                        continue;
                    }

                    /** @var PartUnit|null $unit */
                    $unit = $unitsMap["{$part->id}|{$sn}"] ?? null;
                    if (!$unit) {
                        $skipped++;
                        $this->pushError($errors, "Baris {$line}: SN '{$sn}' tidak ditemukan.");
                        continue;
                    }

                    $rowUpdated = false;
                    $makerName = trim((string) ($r['maker_name'] ?? $r['maker'] ?? ''));

                    if ($makerName !== '') {
                        $makerId = $this->resolveMakerId($makerName, $makersByName, $autoCreateMaker);
                        if ($makerId === null) {
                            $skipped++;
                            $this->pushError($errors, "Baris {$line}: Maker '{$makerName}' tidak ditemukan.");
                            continue;
                        }

                        if (!$onlyEmptyMaker || $unit->maker_id === null) {
                            $unit->maker_id = $makerId;
                            $unit->save();
                            $updatedUnits++;
                            $rowUpdated = true;
                        }
                    }

                    if ($part->is_composite && $part->componentParts->isNotEmpty()) {
                        foreach ($part->componentParts as $compPart) {
                            $cCode = $compPart->part_code;
                            $cMakerName = trim((string) ($r["comp_{$cCode}_maker"] ?? $r["comp_{$cCode}_maker_name"] ?? ''));
                            if ($cMakerName === '') {
                                continue;
                            }

                            $cMakerId = $this->resolveMakerId($cMakerName, $makersByName, $autoCreateMaker);
                            if ($cMakerId === null) {
                                $this->pushError($errors, "Baris {$line}: Maker komponen {$cCode} '{$cMakerName}' tidak ditemukan.");
                                continue;
                            }

                            $componentUpserts["{$unit->id}|{$compPart->id}"] = [
                                'part_unit_id' => $unit->id,
                                'component_part_id' => $compPart->id,
                                'maker_id' => $cMakerId,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                            $rowUpdated = true;
                        }
                    }

                    if (!$rowUpdated) {
                        $skipped++;
                    }
                }

                if (!empty($componentUpserts)) {
                    PartUnitComponent::upsert(
                        array_values($componentUpserts),
                        ['part_unit_id', 'component_part_id'],
                        ['maker_id', 'updated_at']
                    );
                }
            });

            $updatedComponents += count($componentUpserts);
        }

        return [
            'processed_rows' => $processed,
            'updated_units' => $updatedUnits,
            'updated_components' => $updatedComponents,
            'skipped_rows' => $skipped,
            'errors' => $errors,
        ];
    }

    /**
     * @return array<string, int>
     */
    private function buildMakerLookup(): array
    {
        $map = [];
        foreach (Maker::get(['id', 'name']) as $maker) {
            $map[strtolower(trim($maker->name))] = $maker->id;
        }

        return $map;
    }

    /**
     * @param array<string, int> $makersByName
     */
    private function resolveMakerId(string $makerName, array &$makersByName, bool $autoCreate): ?int
    {
        $key = strtolower(trim($makerName));
        if (isset($makersByName[$key])) {
            return $makersByName[$key];
        }

        if (!$autoCreate) {
            return null;
        }

        $maker = Maker::create(['name' => trim($makerName)]);
        $makersByName[$key] = $maker->id;

        return $maker->id;
    }

    /**
     * @param array<int, string> $errors
     */
    private function pushError(array &$errors, string $message): void
    {
        if (count($errors) < 50) {
            $errors[] = $message;
        }
    }
}
