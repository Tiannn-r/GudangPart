<?php

namespace App\Services;

use App\Enums\PartPenanda;
use App\Enums\PartTahap;
use App\Models\Maker;
use App\Models\Part;
use App\Models\PartStatusLog;
use App\Models\PartUnit;
use App\Models\PartUnitComponent;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class PartImportService
{
    private const CHUNK_SIZE = 500;

    public function __construct(
        private readonly SimpleXlsxService $xlsxService,
        private readonly CsvStreamReader $csvReader
    ) {
    }

    /**
     * Buat file template standar Excel (.xlsx) dengan Sheet Data_Part & Panduan_Standar.
     */
    public function buildStandardTemplateXlsx(string $outputPath): void
    {
        $componentParts = Part::query()
            ->where('role', Part::ROLE_COMPONENT)
            ->orderByRaw('CAST(code AS UNSIGNED), code')
            ->get(['id', 'code', 'name'])
            ->unique('code')
            ->values();

        $headers = ['product_code', 'part_code', 'sn', 'maker_name'];
        foreach ($componentParts as $comp) {
            $headers[] = "comp_{$comp->code}_maker";
        }
        $headers = array_merge($headers, ['tahap', 'penanda', 'set_code', 'wo_number']);

        $emptyComps = array_fill(0, $componentParts->count(), '');
        $compExample15 = [];
        foreach ($componentParts as $comp) {
            $compExample15[] = $comp->code === '9' ? 'Imel' : ($comp->code === '4' ? 'Heni' : 'Imel');
        }

        $dataRows = [
            $headers,
            array_merge(['M01', '1', 'M01-P1-0001', 'Budi'], $emptyComps, ['Tersedia', '', '', '']),
            array_merge(['P9', '15', 'M1104801', 'Abdul'], $compExample15, ['Dirakit', '', 'WH/ASSY/000001#01', 'WH/WO/000001']),
        ];

        $dataWidths = array_merge(
            [14, 12, 20, 18],
            array_fill(0, $componentParts->count(), 18),
            [14, 12, 22, 18]
        );

        $productsList = Product::orderBy('code')->pluck('code')->implode(', ');

        $guideRows = [
            ['Kolom', 'Sifat', 'Standar Nilai & Keterangan'],
            ['product_code', 'Wajib', 'Kode produk: ' . ($productsList ?: 'P9, M01')],
            ['part_code', 'Wajib', 'Kode part sesuai katalog produk (mis. 1, 12, 15)'],
            ['sn', 'Wajib', 'Serial number unit (unik per produk + part). Hapus baris contoh sebelum upload.'],
            ['maker_name', 'Opsional', 'Nama pembuat part perorangan (mis. Abdul, Budi).'],
        ];

        foreach ($componentParts as $comp) {
            $guideRows[] = [
                "comp_{$comp->code}_maker",
                'Opsional',
                "Nama pembuat komponen Part {$comp->code} ({$comp->name}) untuk part gabungan.",
            ];
        }

        $guideRows[] = ['tahap', 'Opsional', 'Default Tersedia. Pilihan: ' . implode(', ', PartTahap::values())];
        $guideRows[] = ['penanda', 'Opsional', 'Kosong (normal) atau: ' . implode(', ', PartPenanda::values())];
        $guideRows[] = ['set_code', 'Opsional', 'Kode set rakitan (mis. WH/ASSY/000001#01).'];
        $guideRows[] = ['wo_number', 'Opsional', 'Nomor WO produksi (mis. WH/WO/000001).'];

        $this->xlsxService->writeXlsx($outputPath, [
            [
                'name' => 'Data_Part',
                'rows' => $dataRows,
                'widths' => $dataWidths,
            ],
            [
                'name' => 'Panduan_Standar',
                'rows' => $guideRows,
                'widths' => [22, 14, 65],
            ],
        ]);
    }

    /**
     * Import data part standar dari file .xlsx atau .csv secara chunked (500 baris/transaksi).
     *
     * @return array{
     *     processed_rows: int,
     *     created: int,
     *     updated: int,
     *     skipped_rows: int,
     *     errors: array<int, string>
     * }
     */
    public function importFile(
        string $filePath,
        string $extension,
        bool $updateExisting = true,
        bool $autoCreateMaker = true
    ): array {
        DB::disableQueryLog();

        $productsByCode = Product::all()->keyBy(fn (Product $p) => strtoupper($p->code));
        $parts = Part::with('componentParts:id,code')->get();
        $partsByProdCode = [];
        foreach ($parts as $p) {
            $partsByProdCode["{$p->product_id}|{$p->code}"] = $p;
        }
        $makersByName = $this->buildMakerLookup();

        $ext = strtolower(trim($extension));
        $chunks = $ext === 'xlsx'
            ? $this->xlsxService->readChunks($filePath, self::CHUNK_SIZE)
            : $this->csvReader->readChunks($filePath, self::CHUNK_SIZE);

        $processed = 0;
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];

        foreach ($chunks as $chunk) {
            $lookupSns = [];
            foreach ($chunk as $item) {
                $r = $item['data'];
                $sn = strtoupper(trim((string) ($r['sn'] ?? $r['serial_number'] ?? '')));
                if ($sn !== '') {
                    $lookupSns[$sn] = $sn;
                }
            }

            $existingUnits = [];
            if (!empty($lookupSns)) {
                $fetched = PartUnit::whereIn('sn', array_values($lookupSns))->get();
                foreach ($fetched as $u) {
                    $existingUnits["{$u->product_id}|{$u->part_id}|{$u->sn}"] = $u;
                }
            }

            DB::transaction(function () use (
                $chunk,
                $productsByCode,
                $partsByProdCode,
                &$makersByName,
                &$existingUnits,
                $updateExisting,
                $autoCreateMaker,
                &$processed,
                &$created,
                &$updated,
                &$skipped,
                &$errors
            ) {
                $now = now();
                $nowStr = $now->toDateTimeString();
                $componentUpserts = [];
                $statusLogs = [];

                foreach ($chunk as $item) {
                    $processed++;
                    $line = $item['line'];
                    $r = $item['data'];

                    $prodCode = strtoupper(trim((string) ($r['product_code'] ?? $r['produk'] ?? 'P9')));
                    $partCode = trim((string) ($r['part_code'] ?? $r['part_type'] ?? ''));
                    $sn = strtoupper(trim((string) ($r['sn'] ?? $r['serial_number'] ?? '')));

                    if ($partCode === '' || $sn === '') {
                        $skipped++;
                        $errors[] = "Baris {$line}: part_code dan sn wajib diisi.";
                        continue;
                    }

                    $product = $productsByCode->get($prodCode);
                    if (!$product) {
                        $skipped++;
                        $errors[] = "Baris {$line}: product_code '{$prodCode}' tidak ditemukan.";
                        continue;
                    }

                    $part = $partsByProdCode[$product->id . '|' . $partCode] ?? null;
                    if (!$part) {
                        $skipped++;
                        $errors[] = "Baris {$line}: part_code '{$partCode}' belum terdaftar untuk {$prodCode}.";
                        continue;
                    }

                    $rawTahap = trim((string) ($r['tahap'] ?? $r['status'] ?? ''));
                    $tahap = $rawTahap !== '' ? PartTahap::tryFrom($rawTahap) : PartTahap::Tersedia;
                    if ($tahap === null) {
                        $skipped++;
                        $errors[] = "Baris {$line}: tahap '{$rawTahap}' tidak valid.";
                        continue;
                    }

                    $rawPenanda = trim((string) ($r['penanda'] ?? ''));
                    $penanda = null;
                    if ($rawPenanda !== '') {
                        $penanda = PartPenanda::tryFrom($rawPenanda);
                        if ($penanda === null) {
                            $skipped++;
                            $errors[] = "Baris {$line}: penanda '{$rawPenanda}' tidak valid.";
                            continue;
                        }
                    }

                    $setCode = trim((string) ($r['set_code'] ?? '')) ?: null;
                    $woNumber = trim((string) ($r['wo_number'] ?? '')) ?: null;

                    $rawMaker = trim((string) ($r['maker_name'] ?? $r['maker'] ?? ''));
                    $makerId = null;
                    if ($rawMaker !== '') {
                        $makerId = $this->resolveMakerId($rawMaker, $makersByName, $autoCreateMaker);
                        if ($makerId === null) {
                            $skipped++;
                            $errors[] = "Baris {$line}: maker '{$rawMaker}' belum terdaftar.";
                            continue;
                        }
                    }

                    $unitKey = "{$product->id}|{$part->id}|{$sn}";
                    $unit = $existingUnits[$unitKey] ?? null;

                    if ($unit) {
                        if (!$updateExisting) {
                            $skipped++;
                            continue;
                        }

                        $stateChanged = $unit->tahap !== $tahap
                            || $unit->penanda !== $penanda
                            || ($setCode !== null && $unit->set_code !== $setCode)
                            || ($woNumber !== null && $unit->wo_number !== $woNumber);

                        $dirty = $stateChanged;

                        if ($makerId !== null && $unit->maker_id === null) {
                            $unit->maker_id = $makerId;
                            $dirty = true;
                        }
                        if ($rawTahap !== '' && $unit->tahap !== $tahap) {
                            $unit->tahap = $tahap;
                        }
                        if (array_key_exists('penanda', $r) && $unit->penanda !== $penanda) {
                            $unit->penanda = $penanda;
                        }
                        if ($setCode !== null) {
                            $unit->set_code = $setCode;
                        }
                        if ($woNumber !== null) {
                            $unit->wo_number = $woNumber;
                        }

                        if ($dirty) {
                            $unit->last_event_at = $now;
                            $unit->save();
                            $updated++;

                            if ($stateChanged) {
                                $statusLogs[] = [
                                    'part_unit_id' => $unit->id,
                                    'tahap' => $unit->tahap->value,
                                    'penanda' => $unit->penanda?->value,
                                    'set_code' => $unit->set_code,
                                    'wo_number' => $unit->wo_number,
                                    'occurred_at' => $nowStr,
                                    'source' => 'admin',
                                    'created_at' => $nowStr,
                                    'updated_at' => $nowStr,
                                ];
                            }
                        }
                    } else {
                        $unit = PartUnit::create([
                            'product_id' => $product->id,
                            'part_id' => $part->id,
                            'sn' => $sn,
                            'maker_id' => $makerId,
                            'set_code' => $setCode,
                            'wo_number' => $woNumber,
                            'tahap' => $tahap,
                            'penanda' => $penanda,
                            'last_event_at' => $now,
                        ]);

                        $existingUnits[$unitKey] = $unit;
                        $created++;

                        $statusLogs[] = [
                            'part_unit_id' => $unit->id,
                            'tahap' => $tahap->value,
                            'penanda' => $penanda?->value,
                            'set_code' => $setCode,
                            'wo_number' => $woNumber,
                            'occurred_at' => $nowStr,
                            'source' => 'admin',
                            'created_at' => $nowStr,
                            'updated_at' => $nowStr,
                        ];
                    }

                    if ($part->is_composite && $part->componentParts->isNotEmpty()) {
                        foreach ($part->componentParts as $compPart) {
                            $compMakerName = trim((string) ($r["comp_{$compPart->code}_maker"] ?? ''));
                            if ($compMakerName === '') {
                                continue;
                            }
                            $compMakerId = $this->resolveMakerId($compMakerName, $makersByName, $autoCreateMaker);
                            if ($compMakerId !== null) {
                                $componentUpserts[] = [
                                    'part_unit_id' => $unit->id,
                                    'component_part_id' => $compPart->id,
                                    'maker_id' => $compMakerId,
                                    'created_at' => $nowStr,
                                    'updated_at' => $nowStr,
                                ];
                            }
                        }
                    }
                }

                foreach (array_chunk($componentUpserts, self::CHUNK_SIZE) as $compChunk) {
                    PartUnitComponent::upsert(
                        $compChunk,
                        ['part_unit_id', 'component_part_id'],
                        ['maker_id', 'updated_at']
                    );
                }

                foreach (array_chunk($statusLogs, self::CHUNK_SIZE) as $logChunk) {
                    PartStatusLog::insert($logChunk);
                }
            });
        }

        return [
            'processed_rows' => $processed,
            'created' => $created,
            'updated' => $updated,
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
        foreach (Maker::all(['id', 'name']) as $maker) {
            $map[mb_strtolower(trim($maker->name))] = $maker->id;
        }

        return $map;
    }

    /**
     * @param array<string, int> $makersByName
     */
    private function resolveMakerId(string $name, array &$makersByName, bool $autoCreate): ?int
    {
        $key = mb_strtolower(trim($name));
        if (isset($makersByName[$key])) {
            return $makersByName[$key];
        }

        if (!$autoCreate) {
            return null;
        }

        $maker = Maker::firstOrCreate(['name' => trim($name)]);
        $makersByName[$key] = $maker->id;

        return $maker->id;
    }
}
