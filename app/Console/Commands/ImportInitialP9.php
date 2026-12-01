<?php

namespace App\Console\Commands;

use App\Models\Part;
use App\Models\PartUnit;
use App\Models\Product;
use App\Services\CsvStreamReader;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportInitialP9 extends Command
{
    protected $signature = 'gudang:import-initial-p9
                            {--dir= : Direktori berisi CSV snapshot P9 (default: storage/app/p9_import)}
                            {--stocks= : Path khusus file master_stocks.csv}
                            {--assemblies= : Path opsional file assemblies.csv untuk sinkronisasi set_code}';

    protected $description = 'Import snapshot CSV awal dari P9 secara chunked (500 baris upsert, maker_id = null)';

    private const CHUNK_SIZE = 500;

    public function __construct(
        private readonly CsvStreamReader $csvReader
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        DB::disableQueryLog();

        $product = Product::where('code', 'P9')->first();
        if (!$product) {
            $this->error('Produk P9 belum tersedia. Jalankan seeder terlebih dahulu.');
            return self::FAILURE;
        }

        $baseDir = $this->option('dir') ?: storage_path('app/p9_import');
        $stocksFile = $this->option('stocks') ?: $baseDir . DIRECTORY_SEPARATOR . 'master_stocks.csv';
        $assembliesFile = $this->option('assemblies') ?: $baseDir . DIRECTORY_SEPARATOR . 'assemblies.csv';

        if (!is_file($stocksFile) && !is_file($assembliesFile)) {
            $this->error("File CSV tidak ditemukan di: {$baseDir}");
            return self::FAILURE;
        }

        $partIdsByCode = Part::pluck('id', 'part_code')->all();

        if (is_file($stocksFile)) {
            $count = $this->importStocks($stocksFile, $product->id, $partIdsByCode);
            $this->info("Stok diimport/upsert: {$count} baris");
        }

        if (is_file($assembliesFile)) {
            $updated = $this->applySetCodesFromAssemblies($assembliesFile, $product->id, $partIdsByCode);
            $this->info("Set code diperbarui dari assemblies: {$updated} unit");
        }

        return self::SUCCESS;
    }

    /**
     * @param array<string, int> $partIdsByCode
     */
    private function importStocks(string $filePath, int $productId, array &$partIdsByCode): int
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
                $setCode = $this->nullIfEmpty($r['set_code'] ?? null);
                $eventAt = $this->parseTimestampOrFallback($r['updated_at'] ?? $r['created_at'] ?? null, $now);

                $rows[] = [
                    'part_id' => $partId,
                    'serial_number' => $sn,
                    'maker_id' => null,
                    'allocated_product_id' => $productId,
                    'status' => $status,
                    'set_code' => $setCode,
                    'last_event_at' => $eventAt,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (!empty($rows)) {
                // Jangan menimpa maker_id bila unit sudah dilengkapi maker-nya
                PartUnit::upsert(
                    $rows,
                    ['part_id', 'serial_number'],
                    ['allocated_product_id', 'status', 'set_code', 'last_event_at', 'updated_at']
                );
                $total += count($rows);
            }
        }

        return $total;
    }

    /**
     * @param array<string, int> $partIdsByCode
     */
    private function applySetCodesFromAssemblies(string $filePath, int $productId, array &$partIdsByCode): int
    {
        $updated = 0;
        $now = now()->toDateTimeString();

        foreach ($this->csvReader->readChunks($filePath, self::CHUNK_SIZE) as $chunk) {
            $rows = [];
            $dedup = [];

            foreach ($chunk as $item) {
                $r = $item['data'];
                $isDeclined = (int) ($r['is_declined'] ?? 0) === 1;
                $isReregistered = (int) ($r['is_reregistered'] ?? 0) === 1;
                $assyStatus = trim((string) ($r['assy_status'] ?? $r['status'] ?? ''));

                if ($isDeclined || $isReregistered || strcasecmp($assyStatus, 'Dirakit Ulang') === 0 || strcasecmp($assyStatus, 'Decline') === 0) {
                    continue;
                }

                $setCode = $this->nullIfEmpty($r['primary_sn'] ?? $r['part15_sn'] ?? $r['set_code'] ?? null);
                if ($setCode === null) {
                    continue;
                }

                $eventAt = $this->parseTimestampOrFallback($r['updated_at'] ?? $r['finished_at'] ?? null, $now);

                foreach ([
                    '15' => $this->nullIfEmpty($r['part15_sn'] ?? $setCode),
                    '12' => $this->nullIfEmpty($r['part12_sn'] ?? null),
                    '1' => $this->nullIfEmpty($r['part1_sn'] ?? null),
                ] as $partCode => $sn) {
                    if ($sn === null) {
                        continue;
                    }

                    $partId = $this->ensurePartId($partCode, $partIdsByCode);
                    $dedupKey = "{$partId}|{$sn}";
                    $rows[$dedupKey] = [
                        'part_id' => $partId,
                        'serial_number' => $sn,
                        'maker_id' => null,
                        'allocated_product_id' => $productId,
                        'status' => $assyStatus ?: PartUnit::STATUS_DONE,
                        'set_code' => $setCode,
                        'last_event_at' => $eventAt,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            if (!empty($rows)) {
                foreach (array_chunk(array_values($rows), self::CHUNK_SIZE) as $upsertChunk) {
                    PartUnit::upsert(
                        $upsertChunk,
                        ['part_id', 'serial_number'],
                        ['set_code', 'allocated_product_id', 'updated_at']
                    );
                    $updated += count($upsertChunk);
                }
            }
        }

        return $updated;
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

    private function nullIfEmpty(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);

        return ($trimmed === '' || $trimmed === '-') ? null : $trimmed;
    }

    private function parseTimestampOrFallback(?string $value, string $fallback): string
    {
        $clean = $this->nullIfEmpty($value);
        if ($clean === null) {
            return $fallback;
        }

        return Carbon::parse($clean)->toDateTimeString();
    }
}
