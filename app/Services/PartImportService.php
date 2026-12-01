<?php

namespace App\Services;

use App\Models\Maker;
use App\Models\Part;
use App\Models\PartStatusLog;
use App\Models\PartUnit;
use App\Models\PartUnitComponent;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PartImportService
{
    private const CHUNK_SIZE = 500;

    public const ALLOWED_STATUSES = [
        PartUnit::STATUS_TERSEDIA,
        PartUnit::STATUS_SUPPLIED,
        PartUnit::STATUS_DONE,
        'Good',
        PartUnit::STATUS_HOLD,
        PartUnit::STATUS_SCRAP,
        PartUnit::STATUS_DECLINED,
    ];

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
            ->orderBy('part_code')
            ->get(['id', 'part_code', 'name']);

        $mainParts = Part::query()
            ->where('role', Part::ROLE_MAIN)
            ->orderBy('part_code')
            ->get(['part_code', 'name', 'is_composite']);

        $products = Product::query()->orderBy('code')->pluck('code')->all();

        $headers = ['part_code', 'serial_number', 'maker_name'];
        foreach ($componentParts as $comp) {
            $headers[] = "comp_{$comp->part_code}_maker";
        }
        $headers = array_merge($headers, ['product_code', 'status', 'set_code']);

        // Contoh baris standar yang siap diedit di Excel
        $emptyComps = array_fill(0, $componentParts->count(), '');
        $compExample15 = [];
        foreach ($componentParts as $comp) {
            $compExample15[] = $comp->part_code === '9' ? 'Imel' : ($comp->part_code === '4' ? 'Heni' : 'Imel');
        }

        $dataRows = [
            $headers,
            array_merge(['1', 'IMP-P1-0001', 'Budi'], $emptyComps, ['Gudang', 'Tersedia', '']),
            array_merge(['12', 'IMP-P12-0001', 'Abdul'], $emptyComps, ['P9', 'Supplied', '']),
            array_merge(['15', 'IMP-P15-0001', 'Abdul'], $compExample15, ['P9', 'Done', 'IMP-P15-0001']),
        ];

        $dataWidths = array_merge(
            [14, 22, 18],
            array_fill(0, $componentParts->count(), 18),
            [15, 14, 22]
        );

        $partCodesList = $mainParts->map(fn ($p) => $p->part_code . ($p->is_composite ? ' (gabungan)' : ''))->implode(', ');
        $productsList = empty($products) ? 'Gudang' : 'Gudang, ' . implode(', ', $products);

        $guideRows = [
            ['Kolom', 'Sifat', 'Standar Nilai & Keterangan'],
            ['part_code', 'Wajib', 'Kode part sesuai katalog: ' . ($partCodesList ?: '1, 12, 15')],
            ['serial_number', 'Wajib', 'Nomor seri unit part (unik per part_code). Hapus baris contoh sebelum upload.'],
            ['maker_name', 'Opsional', 'Nama pembuat part utama perorangan (mis. Abdul, Budi).'],
        ];

        foreach ($componentParts as $comp) {
            $guideRows[] = [
                "comp_{$comp->part_code}_maker",
                'Opsional',
                "Nama pembuat komponen Part {$comp->part_code} ({$comp->name}) untuk part gabungan.",
            ];
        }

        $guideRows[] = ['product_code', 'Opsional', "Isi 'Gudang' / kosong (stok bebas) atau kode produk: {$productsList}"];
        $guideRows[] = ['status', 'Opsional', 'Default Tersedia. Pilihan: ' . implode(', ', self::ALLOWED_STATUSES)];
        $guideRows[] = ['set_code', 'Opsional', 'Kode set rakitan (umumnya SN Part 15) jika unit sudah masuk set.'];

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

        $partsByCode = Part::with('componentParts:id,part_code')->get()->keyBy('part_code');
        $productsByCode = Product::all()->mapWithKeys(fn (Product $p) => [strtoupper($p->code) => $p->id])->all();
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

            $existingUnits = [];
            if (!empty($lookupPartIds) && !empty($lookupSns)) {
                $fetched = PartUnit::whereIn('part_id', array_values($lookupPartIds))
                    ->whereIn('serial_number', array_values($lookupSns))
                    ->get();

                foreach ($fetched as $u) {
                    $existingUnits["{$u->part_id}|{$u->serial_number}"] = $u;
                }
            }

            DB::transaction(function () use (
                $chunk,
                $partsByCode,
                $productsByCode,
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

                    $partCode = trim((string) ($r['part_code'] ?? $r['part_type'] ?? ''));
                    $sn = trim((string) ($r['serial_number'] ?? $r['sn'] ?? ''));

                    if ($partCode === '' || $sn === '') {
                        $skipped++;
                        $errors[] = "Baris {$line}: part_code dan serial_number wajib diisi.";
                        continue;
                    }

                    $part = $partsByCode->get($partCode);
                    if (!$part) {
                        $skipped++;
                        $errors[] = "Baris {$line}: part_code '{$partCode}' tidak terdaftar di katalog.";
                        continue;
                    }

                    // Validasi & resolusi produk
                    $rawProduct = trim((string) ($r['product_code'] ?? $r['produk'] ?? ''));
                    $hasProductCol = array_key_exists('product_code', $r) || array_key_exists('produk', $r);
                    $productId = null;

                    if ($rawProduct !== '' && strcasecmp($rawProduct, 'Gudang') !== 0) {
                        $upperProd = strtoupper($rawProduct);
                        if (!isset($productsByCode[$upperProd])) {
                            $skipped++;
                            $errors[] = "Baris {$line}: product_code '{$rawProduct}' tidak ditemukan.";
                            continue;
                        }
                        $productId = $productsByCode[$upperProd];
                    }

                    // Validasi status
                    $rawStatus = trim((string) ($r['status'] ?? ''));
                    $status = $rawStatus !== '' ? $rawStatus : PartUnit::STATUS_TERSEDIA;
                    if (strlen($status) > 30) {
                        $skipped++;
                        $errors[] = "Baris {$line}: status maksimal 30 karakter.";
                        continue;
                    }

                    $rawSetCode = trim((string) ($r['set_code'] ?? ''));
                    $hasSetCodeCol = array_key_exists('set_code', $r);
                    $setCode = $rawSetCode !== '' ? $rawSetCode : null;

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

                    $unitKey = "{$part->id}|{$sn}";
                    $unit = $existingUnits[$unitKey] ?? null;

                    if ($unit) {
                        if (!$updateExisting) {
                            $skipped++;
                            continue;
                        }

                        $oldStatus = $unit->status;
                        $dirty = false;

                        if ($makerId !== null && $unit->maker_id !== $makerId) {
                            $unit->maker_id = $makerId;
                            $dirty = true;
                        }
                        if ($hasProductCol && $unit->allocated_product_id !== $productId) {
                            $unit->allocated_product_id = $productId;
                            $dirty = true;
                        }
                        if ($rawStatus !== '' && $unit->status !== $status) {
                            $unit->status = $status;
                            $dirty = true;
                        }
                        if ($hasSetCodeCol && $unit->set_code !== $setCode) {
                            $unit->set_code = $setCode;
                            $dirty = true;
                        }

                        if ($dirty) {
                            $unit->last_event_at = $now;
                            $unit->save();
                            $updated++;

                            if ($oldStatus !== $unit->status) {
                                $statusLogs[] = [
                                    'event_uuid' => (string) Str::uuid(),
                                    'part_unit_id' => $unit->id,
                                    'old_status' => $oldStatus,
                                    'new_status' => $unit->status,
                                    'set_code' => $unit->set_code,
                                    'changed_at' => $nowStr,
                                    'created_at' => $nowStr,
                                    'updated_at' => $nowStr,
                                ];
                            }
                        }
                    } else {
                        $unit = PartUnit::create([
                            'part_id' => $part->id,
                            'serial_number' => $sn,
                            'maker_id' => $makerId,
                            'allocated_product_id' => $productId,
                            'status' => $status,
                            'set_code' => $setCode,
                            'last_event_at' => $now,
                        ]);

                        $existingUnits[$unitKey] = $unit;
                        $created++;

                        $statusLogs[] = [
                            'event_uuid' => (string) Str::uuid(),
                            'part_unit_id' => $unit->id,
                            'old_status' => null,
                            'new_status' => $unit->status,
                            'set_code' => $unit->set_code,
                            'changed_at' => $nowStr,
                            'created_at' => $nowStr,
                            'updated_at' => $nowStr,
                        ];
                    }

                    // Proses komponen penyusun untuk part gabungan
                    if ($part->is_composite && $part->componentParts->isNotEmpty()) {
                        foreach ($part->componentParts as $compPart) {
                            $colKey = "comp_{$compPart->part_code}_maker";
                            $compMakerName = trim((string) ($r[$colKey] ?? ''));

                            if ($compMakerName === '') {
                                continue;
                            }

                            $compMakerId = $this->resolveMakerId($compMakerName, $makersByName, $autoCreateMaker);
                            if ($compMakerId === null) {
                                $errors[] = "Baris {$line}: maker penyusun '{$compMakerName}' ({$colKey}) belum terdaftar.";
                                continue;
                            }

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

                if (!empty($componentUpserts)) {
                    foreach (array_chunk($componentUpserts, self::CHUNK_SIZE) as $compChunk) {
                        PartUnitComponent::upsert(
                            $compChunk,
                            ['part_unit_id', 'component_part_id'],
                            ['maker_id', 'updated_at']
                        );
                    }
                }

                if (!empty($statusLogs)) {
                    foreach (array_chunk($statusLogs, self::CHUNK_SIZE) as $logChunk) {
                        PartStatusLog::insert($logChunk);
                    }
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
