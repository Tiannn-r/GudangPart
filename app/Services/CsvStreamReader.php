<?php

namespace App\Services;

use Generator;
use RuntimeException;

class CsvStreamReader
{
    /**
     * Stream baris CSV sebagai associative array secara hemat memori (O(1) RAM).
     * Mendukung BOM UTF-8 serta auto-deteksi delimiter koma, titik-koma, atau tab.
     *
     * @return Generator<int, array<string, ?string>>
     */
    public function readRows(string $filePath): Generator
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new RuntimeException("File CSV tidak ditemukan atau tidak dapat dibaca: {$filePath}");
        }

        $handle = fopen($filePath, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Gagal membuka file CSV: {$filePath}");
        }

        try {
            $firstLine = fgets($handle);
            if ($firstLine === false) {
                return;
            }

            $firstLine = $this->stripBom($firstLine);
            $delimiter = $this->detectDelimiter($firstLine);

            $headers = str_getcsv(trim($firstLine, "\r\n"), $delimiter);
            $headers = array_map(fn ($h) => $this->normalizeHeader((string) $h), $headers);

            $lineNumber = 1;
            while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                $lineNumber++;

                // Lewati baris kosong
                if ($row === [null] || (count($row) === 1 && trim((string) $row[0]) === '')) {
                    continue;
                }

                $assoc = [];
                foreach ($headers as $idx => $header) {
                    if ($header === '') {
                        continue;
                    }
                    $val = $row[$idx] ?? null;
                    $assoc[$header] = $val !== null ? trim((string) $val) : null;
                }

                yield $lineNumber => $assoc;
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * Potong stream menjadi chunk berukuran tetap tanpa memuat seluruh file ke RAM.
     *
     * @return Generator<int, array<int, array{line: int, data: array<string, ?string>}>>
     */
    public function readChunks(string $filePath, int $chunkSize = 500): Generator
    {
        $chunk = [];
        foreach ($this->readRows($filePath) as $line => $data) {
            $chunk[] = ['line' => $line, 'data' => $data];
            if (count($chunk) >= $chunkSize) {
                yield $chunk;
                $chunk = [];
            }
        }

        if (!empty($chunk)) {
            yield $chunk;
        }
    }

    private function stripBom(string $text): string
    {
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            return substr($text, 3);
        }

        return $text;
    }

    private function detectDelimiter(string $headerLine): string
    {
        $candidates = [',', ';', "\t"];
        $bestDelimiter = ',';
        $bestCount = 0;

        foreach ($candidates as $delimiter) {
            $count = count(str_getcsv($headerLine, $delimiter));
            if ($count > $bestCount) {
                $bestCount = $count;
                $bestDelimiter = $delimiter;
            }
        }

        return $bestDelimiter;
    }

    private function normalizeHeader(string $header): string
    {
        $clean = trim($this->stripBom($header));
        return strtolower(preg_replace('/\s+/', '_', $clean) ?? $clean);
    }
}
