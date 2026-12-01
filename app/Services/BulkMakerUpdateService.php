<?php

namespace App\Services;

use App\Models\Maker;
use App\Models\Part;
use App\Models\PartUnit;
use App\Models\PartUnitComponent;
use App\Models\Shift;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class BulkMakerUpdateService
{
    private const CHUNK_SIZE = 500;

    public function __construct(
        private readonly CsvStreamReader $csvReader
    ) {
    }

    /**
     * Stream daftar part yang belum memiliki maker (maker_id IS NULL) ke output CSV hemat RAM.
     */
    public function writeMissingMakerCsv($outputStream, ?string $partCode = null): void
    {
        DB::disableQueryLog();

        // UTF-8 BOM agar Excel langsung membaca UTF-8 dengan benar
        fwrite($outputStream, "\xEF\xBB\xBF");

        $components = Part::where('role', Part::ROLE_COMPONENT)
            ->orderBy('part_code')
            ->get(['id', 'part_code']);

        $headers = [
            'part_code',
            'serial_number',
            'status',
            'maker_code',
            'shift_code',
            'production_date',
        ];

        foreach ($components as $comp) {
            $headers[] = "comp_{$comp->part_code}_maker_code";
            $headers[] = "comp_{$comp->part_code}_shift_code";
            $headers[] = "comp_{$comp->part_code}_production_date";
        }

        fputcsv($outputStream, $headers);

        $query = PartUnit::query()
            ->with(['part:id,part_code,is_composite'])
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
                '',
                '',
                '',
            ];

            foreach ($components as $comp) {
                $row[] = '';
                $row[] = '';
                $row[] = '';
            }

            fputcsv($outputStream, $row);
        }
    }

    /**
     * Import massal maker & shift dari file CSV secara chunked (500 baris per transaksi).
     *
     * @return array{
     *     processed_rows: int,
     *     updated_units: int,
     *     updated_components: int,
     *     skipped_rows: int,
     *     errors: array<int, string>
     * }
     */
    public function importFromCsv(string $filePath, bool $onlyEmptyMaker = true): array
    {
        DB::disableQueryLog();

        $makersByKey = $this->buildMakerLookup();
        $shiftsByKey = $this->buildShiftLookup();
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
                $fetchedUnits = PartUnit::whereIn('part_id', array_values($lookupPartIds))
                    ->whereIn('serial_number', array_values($lookupSns))
                    ->get();

                foreach ($fetchedUnits as $u) {
                    $unitsMap["{$u->part_id}|{$u->serial_number}"] = $u;
                }
            }

            $now = now()->toDateTimeString();
            $componentUpserts = [];

            DB::transaction(function () use (
                $chunk,
                $partsByCode,
                $makersByKey,
                $shiftsByKey,
                $unitsMap,
                $onlyEmptyMaker,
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
                        $this->pushError($errors, "Baris {$line}: SN '{$sn}' (Part {$partCode}) belum ada di database.");
                        continue;
                    }

                    $makerInput = trim((string) ($r['maker_code'] ?? $r['maker'] ?? ''));
                    $shiftInput = trim((string) ($r['shift_code'] ?? $r['shift'] ?? ''));
                    $dateInput = trim((string) ($r['production_date'] ?? ''));

                    $makerId = $makerInput !== '' ? ($makersByKey[strtoupper($makerInput)] ?? null) : null;
                    if ($makerInput !== '' && $makerId === null) {
                        $skipped++;
                        $this->pushError($errors, "Baris {$line}: Maker '{$makerInput}' tidak ditemukan.");
                        continue;
                    }

                    $shiftId = $shiftInput !== '' ? ($shiftsByKey[strtoupper($shiftInput)] ?? null) : null;
                    if ($shiftInput !== '' && $shiftId === null) {
                        $skipped++;
                        $this->pushError($errors, "Baris {$line}: Shift '{$shiftInput}' tidak dikenal.");
                        continue;
                    }

                    $prodDate = null;
                    if ($dateInput !== '') {
                        $prodDate = $this->parseDateStrict($dateInput);
                        if ($prodDate === null) {
                            $skipped++;
                            $this->pushError($errors, "Baris {$line}: Format production_date '{$dateInput}' harus YYYY-MM-DD.");
                            continue;
                        }
                    }

                    $rowUpdated = false;
                    $hasMainUpdates = ($makerId !== null || $shiftId !== null || $prodDate !== null);
                    if ($hasMainUpdates && (!$onlyEmptyMaker || $unit->maker_id === null)) {
                        if ($makerId !== null) {
                            $unit->maker_id = $makerId;
                        }
                        if ($shiftId !== null) {
                            $unit->shift_id = $shiftId;
                        }
                        if ($prodDate !== null) {
                            $unit->production_date = $prodDate;
                        }
                        $unit->save();
                        $updatedUnits++;
                        $rowUpdated = true;
                    }

                    // Tangani komponen penyusun jika part adalah composite (mis. Part 15 -> Part 9 & Part 4)
                    if ($part->is_composite && $part->componentParts->isNotEmpty()) {
                        foreach ($part->componentParts as $compPart) {
                            $cCode = $compPart->part_code;
                            $cMakerRaw = trim((string) ($r["comp_{$cCode}_maker_code"] ?? $r["comp_{$cCode}_maker"] ?? ''));
                            $cShiftRaw = trim((string) ($r["comp_{$cCode}_shift_code"] ?? $r["comp_{$cCode}_shift"] ?? ''));
                            $cDateRaw = trim((string) ($r["comp_{$cCode}_production_date"] ?? ''));

                            if ($cMakerRaw === '' && $cShiftRaw === '' && $cDateRaw === '') {
                                continue;
                            }

                            $cMakerId = $cMakerRaw !== '' ? ($makersByKey[strtoupper($cMakerRaw)] ?? null) : null;
                            if ($cMakerRaw !== '' && $cMakerId === null) {
                                $this->pushError($errors, "Baris {$line}: Maker komponen {$cCode} '{$cMakerRaw}' tidak ditemukan.");
                                continue;
                            }

                            $cShiftId = $cShiftRaw !== ''
                                ? ($shiftsByKey[strtoupper($cShiftRaw)] ?? null)
                                : ($shiftId ?? $unit->shift_id);

                            if ($cShiftRaw !== '' && $cShiftId === null) {
                                $this->pushError($errors, "Baris {$line}: Shift komponen {$cCode} '{$cShiftRaw}' tidak dikenal.");
                                continue;
                            }

                            $cDate = $cDateRaw !== ''
                                ? $this->parseDateStrict($cDateRaw)
                                : ($prodDate ?? $unit->production_date?->toDateString());

                            if ($cDateRaw !== '' && $cDate === null) {
                                $this->pushError($errors, "Baris {$line}: Tanggal komponen {$cCode} '{$cDateRaw}' harus YYYY-MM-DD.");
                                continue;
                            }

                            $componentUpserts["{$unit->id}|{$compPart->id}"] = [
                                'part_unit_id' => $unit->id,
                                'component_part_id' => $compPart->id,
                                'maker_id' => $cMakerId,
                                'shift_id' => $cShiftId,
                                'production_date' => $cDate,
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
                        ['maker_id', 'shift_id', 'production_date', 'updated_at']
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
        foreach (Maker::get(['id', 'code', 'name']) as $maker) {
            $map[strtoupper(trim($maker->code))] = $maker->id;
            $map[strtoupper(trim($maker->name))] = $maker->id;
        }

        return $map;
    }

    /**
     * @return array<string, int>
     */
    private function buildShiftLookup(): array
    {
        $map = [];
        foreach (Shift::get(['id', 'code', 'name']) as $shift) {
            $codeUpper = strtoupper(trim($shift->code));
            $map[$codeUpper] = $shift->id;
            $map[strtoupper(trim($shift->name))] = $shift->id;
            if (preg_match('/(\d+)$/', $codeUpper, $m)) {
                $map[$m[1]] = $shift->id;
            }
        }

        return $map;
    }

    private function parseDateStrict(string $dateStr): ?string
    {
        try {
            $parsed = Carbon::createFromFormat('!Y-m-d', $dateStr);
            if ($parsed !== false && $parsed->format('Y-m-d') === $dateStr) {
                return $parsed->toDateString();
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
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
