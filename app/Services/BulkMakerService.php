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
        private readonly CsvStreamReader $csvReader,
        private readonly SimpleXlsxService $xlsxService
    ) {
    }

    /**
     * Isi maker massal dari tabel Admin UI (termasuk sub-komponen jika part gabungan).
     *
     * @param array<int, int|string> $unitIds
     * @param array<int|string, int|string|null> $componentMakerIds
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
     * Export Excel (.xlsx) daftar unit yang belum memiliki maker (maker_id IS NULL).
     * Kolom standar: Produk, Jenis Part, SN, Set Code, Tahap, Nama Maker + kolom Maker Penyusun dinamis.
     */
    public function exportMissingMakersXlsx(string $outputPath, ?int $productId = null, ?string $partCode = null): void
    {
        DB::disableQueryLog();

        $componentParts = Part::query()
            ->where('role', Part::ROLE_COMPONENT)
            ->when($productId !== null, fn ($q) => $q->where('product_id', $productId))
            ->orderByRaw('CAST(code AS UNSIGNED), code')
            ->get(['id', 'code', 'name'])
            ->unique('code')
            ->values();

        $headers = ['Produk', 'Jenis Part', 'SN', 'Set Code', 'Tahap', 'Nama Maker'];
        foreach ($componentParts as $comp) {
            $headers[] = "Maker Penyusun Part {$comp->code}";
        }

        $rows = [$headers];

        $query = PartUnit::query()
            ->with(['product:id,code', 'part:id,code'])
            ->whereNull('maker_id');

        if ($productId !== null) {
            $query->where('product_id', $productId);
        }

        if ($partCode !== null && trim($partCode) !== '') {
            $cleanCode = trim($partCode);
            $query->whereHas('part', fn ($q) => $q->where('code', $cleanCode));
        }

        foreach ($query->orderBy('id')->cursor() as $unit) {
            $row = [
                $unit->product?->code ?? '',
                $unit->part?->code ?? '',
                $unit->sn,
                $unit->set_code ?? '',
                $unit->tahap?->value ?? '',
                '',
            ];
            foreach ($componentParts as $comp) {
                $row[] = '';
            }
            $rows[] = $row;
        }

        $widths = array_merge(
            [12, 14, 22, 22, 14, 20],
            array_fill(0, $componentParts->count(), 24)
        );

        $this->xlsxService->writeXlsx($outputPath, [
            [
                'name' => 'Belum_Ada_Maker',
                'rows' => $rows,
                'widths' => $widths,
            ],
        ]);
    }

    /**
     * Buat file template standar Excel (.xlsx) untuk Import Maker (Sheet Template_Maker & Panduan_Standar).
     */
    public function buildMakerTemplateXlsx(string $outputPath): void
    {
        $componentParts = Part::query()
            ->where('role', Part::ROLE_COMPONENT)
            ->orderByRaw('CAST(code AS UNSIGNED), code')
            ->get(['id', 'code', 'name'])
            ->unique('code')
            ->values();

        $headers = ['Produk', 'Jenis Part', 'SN', 'Set Code', 'Tahap', 'Nama Maker'];
        foreach ($componentParts as $comp) {
            $headers[] = "Maker Penyusun Part {$comp->code}";
        }

        $emptyComps = array_fill(0, $componentParts->count(), '');
        $compExamples = [];
        foreach ($componentParts as $comp) {
            $compExamples[] = $comp->code === '9' ? 'Imel' : ($comp->code === '4' ? 'Heni' : 'Imel');
        }

        $dataRows = [
            $headers,
            array_merge(['P9', '1', 'P1-0001', '', 'Tersedia', 'Budi'], $emptyComps),
            array_merge(['P9', '15', 'M1104801', 'WH/WO/000001#01', 'Dirakit', 'Abdul'], $compExamples),
        ];

        $dataWidths = array_merge(
            [12, 14, 22, 22, 14, 20],
            array_fill(0, $componentParts->count(), 24)
        );

        $guideRows = [
            ['Kolom', 'Sifat', 'Keterangan & Contoh'],
            ['Produk', 'Disarankan', 'Kode produk terdaftar (mis. P9, S01, M01).'],
            ['Jenis Part', 'Wajib', 'Kode part sesuai katalog produk (mis. 1, 12, 15).'],
            ['SN', 'Wajib', 'Serial number unit yang SUDAH ADA di Gudang Part. Hapus baris contoh sebelum upload.'],
            ['Set Code', 'Opsional', 'Informatif saja (diabaikan saat import maker).'],
            ['Tahap', 'Opsional', 'Informatif saja (tidak mengubah tahap dari FA).'],
            ['Nama Maker', 'Opsional', 'Nama pembuat utama perorangan (mis. Abdul, Budi). Maker baru dibuat otomatis.'],
        ];

        foreach ($componentParts as $comp) {
            $guideRows[] = [
                "Maker Penyusun Part {$comp->code}",
                'Opsional',
                "Nama pembuat penyusun Part {$comp->code} ({$comp->name}) untuk part gabungan.",
            ];
        }

        $guideRows[] = ['Aturan Default', '-', 'Hanya mengisi maker yang masih kosong. Centang opsi Timpa jika ingin mengganti maker lama.'];

        $this->xlsxService->writeXlsx($outputPath, [
            [
                'name' => 'Template_Maker',
                'rows' => $dataRows,
                'widths' => $dataWidths,
            ],
            [
                'name' => 'Panduan_Standar',
                'rows' => $guideRows,
                'widths' => [26, 14, 72],
            ],
        ]);
    }

    /**
     * Import Maker & Penyusun dari .xlsx atau .csv (chunk 500 baris).
     * Default: hanya mengisi maker yang kosong; tidak menimpa maker yang sudah ada.
     *
     * @return array{
     *     processed_rows: int,
     *     updated_units: int,
     *     updated_components: int,
     *     skipped_rows: int,
     *     errors: array<int, string>
     * }
     */
    public function importMakerFile(
        string $filePath,
        string $extension,
        bool $onlyEmptyMaker = true,
        bool $autoCreateMaker = true,
        ?int $defaultPartId = null,
        ?string $filterOp = null
    ): array {
        DB::disableQueryLog();

        $makersByName = $this->buildMakerLookup();
        $parts = Part::with(['product:id,code', 'componentParts:id,code'])->get();
        $partsByKey = [];
        $defaultPart = null;
        foreach ($parts as $p) {
            $pCode = strtoupper((string) ($p->product?->code ?? ''));
            $partsByKey["{$pCode}|{$p->code}"] = $p;
            if (!isset($partsByKey["*|{$p->code}"])) {
                $partsByKey["*|{$p->code}"] = $p;
            }
            if ($defaultPartId !== null && $p->id === $defaultPartId) {
                $defaultPart = $p;
            }
        }

        $normalizedFilterOp = $filterOp !== null && trim($filterOp) !== ''
            ? strtoupper((string) preg_replace('/\s+/', '', trim($filterOp)))
            : null;

        $ext = strtolower(trim($extension));
        $chunks = $ext === 'xlsx'
            ? $this->xlsxService->readChunks($filePath, self::CHUNK_SIZE)
            : $this->csvReader->readChunks($filePath, self::CHUNK_SIZE);

        $processed = 0;
        $updatedUnits = 0;
        $updatedComponents = 0;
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

            $unitsMap = [];
            if (!empty($lookupSns)) {
                $fetched = PartUnit::with('part:id,code,is_composite')
                    ->whereIn('sn', array_values($lookupSns))
                    ->get();

                foreach ($fetched as $u) {
                    $unitsMap["{$u->part_id}|{$u->sn}"] = $u;
                }
            }

            $now = now()->toDateTimeString();
            $componentUpserts = [];

            DB::transaction(function () use (
                $chunk,
                $partsByKey,
                $defaultPart,
                $normalizedFilterOp,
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
                    $processed++;
                    $line = $item['line'];
                    $r = $item['data'];

                    // Filter OP opsional untuk file Apps Script (mis. OP 70)
                    if ($normalizedFilterOp !== null && array_key_exists('op', $r)) {
                        $rowOp = strtoupper((string) preg_replace('/\s+/', '', trim((string) $r['op'])));
                        if ($rowOp !== $normalizedFilterOp) {
                            $skipped++;
                            continue;
                        }
                    }

                    $productCode = strtoupper(trim((string) ($r['produk'] ?? $r['product_code'] ?? '')));
                    $partCode = trim((string) ($r['jenis_part'] ?? $r['part_code'] ?? $r['part_type'] ?? ''));
                    $sn = strtoupper(trim((string) ($r['sn'] ?? $r['serial_number'] ?? '')));
                    $makerName = trim((string) ($r['nama_maker'] ?? $r['maker_name'] ?? $r['maker'] ?? $r['operator'] ?? ''));

                    if ($sn === '') {
                        $skipped++;
                        $errors[] = "Baris {$line}: SN wajib diisi.";
                        continue;
                    }

                    if ($partCode !== '') {
                        $part = ($productCode !== '' ? ($partsByKey["{$productCode}|{$partCode}"] ?? null) : null)
                            ?? ($partsByKey["*|{$partCode}"] ?? null);
                    } else {
                        $part = $defaultPart;
                    }

                    if (!$part) {
                        $skipped++;
                        $errors[] = $partCode === ''
                            ? "Baris {$line}: Jenis Part tidak ada — pilih Part Default untuk file Apps Script."
                            : "Baris {$line}: Jenis Part '{$partCode}' tidak dikenal.";
                        continue;
                    }

                    $displayPartCode = $partCode !== '' ? $partCode : $part->code;

                    $unit = $unitsMap["{$part->id}|{$sn}"] ?? null;
                    if (!$unit) {
                        $skipped++;
                        $errors[] = "Baris {$line}: Unit {$displayPartCode} / {$sn} tidak ditemukan.";
                        continue;
                    }

                    if ($makerName !== '') {
                        if ($onlyEmptyMaker && $unit->maker_id !== null) {
                            $skipped++;
                        } else {
                            $makerId = $this->resolveMakerId($makerName, $makersByName, $autoCreateMaker);
                            if ($makerId !== null) {
                                $unit->update(['maker_id' => $makerId]);
                                $updatedUnits++;
                            } else {
                                $skipped++;
                                $errors[] = "Baris {$line}: Maker '{$makerName}' tidak terdaftar.";
                            }
                        }
                    }

                    // Cek kolom maker penyusun untuk part gabungan
                    if ($part->is_composite && $part->componentParts->isNotEmpty()) {
                        $existingComps = PartUnitComponent::where('part_unit_id', $unit->id)
                            ->pluck('maker_id', 'component_part_id')
                            ->all();

                        foreach ($part->componentParts as $compPart) {
                            $compVal = trim((string) (
                                $r["maker_penyusun_part_{$compPart->code}"]
                                ?? $r["comp_{$compPart->code}_maker"]
                                ?? ''
                            ));

                            if ($compVal === '') {
                                continue;
                            }

                            if ($onlyEmptyMaker && !empty($existingComps[$compPart->id])) {
                                continue;
                            }

                            $compMakerId = $this->resolveMakerId($compVal, $makersByName, $autoCreateMaker);
                            if ($compMakerId !== null) {
                                $componentUpserts[] = [
                                    'part_unit_id' => $unit->id,
                                    'component_part_id' => $compPart->id,
                                    'maker_id' => $compMakerId,
                                    'created_at' => $now,
                                    'updated_at' => $now,
                                ];
                            }
                        }
                    }
                }

                foreach (array_chunk($componentUpserts, self::CHUNK_SIZE) as $upsertChunk) {
                    PartUnitComponent::upsert(
                        $upsertChunk,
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
