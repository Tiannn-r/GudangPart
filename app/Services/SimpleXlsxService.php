<?php

namespace App\Services;

use Generator;
use RuntimeException;
use XMLReader;
use ZipArchive;

class SimpleXlsxService
{
    /**
     * Baca sheet pertama file .xlsx secara chunked (hemat RAM menggunakan XMLReader).
     * Mengembalikan generator berisi chunk of ['line' => int, 'data' => array<string, string>].
     *
     * @return Generator<int, array<int, array{line: int, data: array<string, string>}>>
     */
    public function readChunks(string $filePath, int $chunkSize = 500): Generator
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new RuntimeException("File Excel tidak ditemukan: {$filePath}");
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException('File .xlsx tidak valid atau rusak.');
        }

        try {
            $sharedStrings = $this->loadSharedStrings($zip);
            $sheetPath = $this->resolveFirstWorksheetPath($zip);
            $sheetXml = $zip->getFromName($sheetPath);

            if ($sheetXml === false) {
                throw new RuntimeException('Worksheet utama tidak ditemukan di file .xlsx.');
            }

            $headers = null;
            $chunk = [];

            foreach ($this->iterateSheetRows($sheetXml, $sharedStrings) as $rowNumber => $cells) {
                if ($this->isRowEmpty($cells)) {
                    continue;
                }

                if ($headers === null) {
                    $headers = $this->normalizeHeaders($cells);
                    continue;
                }

                $assoc = [];
                foreach ($headers as $colIndex => $headerName) {
                    if ($headerName === '') {
                        continue;
                    }
                    $assoc[$headerName] = isset($cells[$colIndex]) ? trim((string) $cells[$colIndex]) : '';
                }

                if ($this->isRowEmpty($assoc)) {
                    continue;
                }

                $chunk[] = [
                    'line' => $rowNumber,
                    'data' => $assoc,
                ];

                if (count($chunk) >= $chunkSize) {
                    yield $chunk;
                    $chunk = [];
                }
            }

            if (!empty($chunk)) {
                yield $chunk;
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * Tulis beberapa sheet ke file .xlsx menggunakan inlineStr & style header tebal.
     *
     * @param array<int, array{name: string, rows: array<int, array<int, string|int|float|null>>, widths?: array<int, int>}> $sheets
     */
    public function writeXlsx(string $outputPath, array $sheets): void
    {
        $zip = new ZipArchive();
        if ($zip->open($outputPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Gagal membuat file Excel: {$outputPath}");
        }

        try {
            $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml(count($sheets)));
            $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
            $zip->addFromString('xl/workbook.xml', $this->buildWorkbookXml($sheets));
            $zip->addFromString('xl/_rels/workbook.xml.rels', $this->buildWorkbookRelsXml(count($sheets)));
            $zip->addFromString('xl/styles.xml', $this->buildStylesXml());

            foreach ($sheets as $idx => $sheet) {
                $sheetNum = $idx + 1;
                $zip->addFromString(
                    "xl/worksheets/sheet{$sheetNum}.xml",
                    $this->buildWorksheetXml($sheet['rows'], $sheet['widths'] ?? [])
                );
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * @return array<int, string>
     */
    private function loadSharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }

        $strings = [];
        $reader = new XMLReader();
        $reader->XML($xml, 'UTF-8', LIBXML_NONET);

        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'si') {
                $nodeXml = $reader->readOuterXML();
                $si = @simplexml_load_string($nodeXml);
                if ($si === false) {
                    $strings[] = '';
                    continue;
                }
                if (isset($si->t)) {
                    $strings[] = (string) $si->t;
                } elseif (isset($si->r)) {
                    $text = '';
                    foreach ($si->r as $run) {
                        $text .= (string) ($run->t ?? '');
                    }
                    $strings[] = $text;
                } else {
                    $strings[] = '';
                }
            }
        }
        $reader->close();

        return $strings;
    }

    private function resolveFirstWorksheetPath(ZipArchive $zip): string
    {
        if ($zip->locateName('xl/worksheets/sheet1.xml') !== false) {
            return 'xl/worksheets/sheet1.xml';
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($name !== false && preg_match('#^xl/worksheets/sheet\d+\.xml$#i', $name)) {
                return $name;
            }
        }

        throw new RuntimeException('Worksheet tidak ditemukan dalam file .xlsx.');
    }

    /**
     * @param array<int, string> $sharedStrings
     * @return Generator<int, array<int, string>>
     */
    private function iterateSheetRows(string $sheetXml, array $sharedStrings): Generator
    {
        $reader = new XMLReader();
        $reader->XML($sheetXml, 'UTF-8', LIBXML_NONET);

        $currentRowNum = 0;
        $currentCells = [];
        $fallbackColIdx = 0;

        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'row') {
                $rAttr = $reader->getAttribute('r');
                $currentRowNum = $rAttr ? (int) $rAttr : ($currentRowNum + 1);
                $currentCells = [];
                $fallbackColIdx = 0;
            } elseif ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'c') {
                $ref = $reader->getAttribute('r');
                $colIdx = $ref ? $this->columnLettersToIndex($ref) : $fallbackColIdx;
                $fallbackColIdx = $colIdx + 1;

                $type = (string) ($reader->getAttribute('t') ?? '');
                $cellXml = $reader->readOuterXML();
                $cell = @simplexml_load_string($cellXml);

                $value = '';
                if ($cell !== false) {
                    if ($type === 's') {
                        $idx = (int) ($cell->v ?? 0);
                        $value = $sharedStrings[$idx] ?? '';
                    } elseif ($type === 'inlineStr') {
                        if (isset($cell->is->t)) {
                            $value = (string) $cell->is->t;
                        } elseif (isset($cell->is->r)) {
                            foreach ($cell->is->r as $run) {
                                $value .= (string) ($run->t ?? '');
                            }
                        }
                    } elseif ($type === 'b') {
                        $value = ((string) ($cell->v ?? '')) === '1' ? '1' : '0';
                    } else {
                        $value = (string) ($cell->v ?? '');
                    }
                }

                $currentCells[$colIdx] = $value;
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT && $reader->localName === 'row') {
                yield $currentRowNum => $currentCells;
            }
        }

        $reader->close();
    }

    private function columnLettersToIndex(string $cellRef): int
    {
        $letters = preg_replace('/[^A-Z]/i', '', $cellRef) ?? 'A';
        $letters = strtoupper($letters);
        $index = 0;
        $len = strlen($letters);

        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return max(0, $index - 1);
    }

    private function indexToColumnLetters(int $index): string
    {
        $letters = '';
        $num = $index + 1;
        while ($num > 0) {
            $mod = ($num - 1) % 26;
            $letters = chr(65 + $mod) . $letters;
            $num = intdiv($num - 1, 26);
        }

        return $letters;
    }

    /**
     * @param array<int, string> $cells
     * @return array<int, string>
     */
    private function normalizeHeaders(array $cells): array
    {
        if (empty($cells)) {
            return [];
        }

        $maxCol = max(array_keys($cells));
        $normalized = [];

        for ($i = 0; $i <= $maxCol; $i++) {
            $raw = $cells[$i] ?? '';
            $clean = preg_replace('/^\xEF\xBB\xBF/', '', trim((string) $raw)) ?? '';
            $clean = strtolower($clean);
            $clean = str_replace([' ', '-'], '_', $clean);
            $normalized[$i] = $clean;
        }

        return $normalized;
    }

    /**
     * @param array<int|string, string> $row
     */
    private function isRowEmpty(array $row): bool
    {
        foreach ($row as $value) {
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    private function buildContentTypesXml(int $sheetCount): string
    {
        $overrides = '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';

        for ($i = 1; $i <= $sheetCount; $i++) {
            $overrides .= "<Override PartName=\"/xl/worksheets/sheet{$i}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . $overrides
            . '</Types>';
    }

    private function buildRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    /**
     * @param array<int, array{name: string}> $sheets
     */
    private function buildWorkbookXml(array $sheets): string
    {
        $sheetTags = '';
        foreach ($sheets as $idx => $sheet) {
            $num = $idx + 1;
            $safeName = htmlspecialchars(substr($sheet['name'], 0, 31), ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $sheetTags .= "<sheet name=\"{$safeName}\" sheetId=\"{$num}\" r:id=\"rId{$num}\"/>";
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $sheetTags . '</sheets>'
            . '</workbook>';
    }

    private function buildWorkbookRelsXml(int $sheetCount): string
    {
        $rels = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $rels .= "<Relationship Id=\"rId{$i}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet{$i}.xml\"/>";
        }
        $styleId = $sheetCount + 1;
        $rels .= "<Relationship Id=\"rId{$styleId}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/>";

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $rels
            . '</Relationships>';
    }

    private function buildStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1E293B"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left style="thin"><color rgb="FFE2E8F0"/></left><right style="thin"><color rgb="FFE2E8F0"/></right><top style="thin"><color rgb="FFE2E8F0"/></top><bottom style="thin"><color rgb="FFE2E8F0"/></bottom><diagonal/></border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            . '</cellXfs>'
            . '</styleSheet>';
    }

    /**
     * @param array<int, array<int, string|int|float|null>> $rows
     * @param array<int, int> $widths
     */
    private function buildWorksheetXml(array $rows, array $widths): string
    {
        $colsXml = '';
        if (!empty($widths)) {
            $colsXml = '<cols>';
            foreach ($widths as $idx => $width) {
                $colNum = $idx + 1;
                $colsXml .= "<col min=\"{$colNum}\" max=\"{$colNum}\" width=\"{$width}\" customWidth=\"1\"/>";
            }
            $colsXml .= '</cols>';
        }

        $sheetData = '<sheetData>';
        foreach ($rows as $rowIdx => $cells) {
            $rowNum = $rowIdx + 1;
            $style = $rowIdx === 0 ? ' s="1"' : ' s="0"';
            $sheetData .= "<row r=\"{$rowNum}\">";

            foreach ($cells as $colIdx => $value) {
                $ref = $this->indexToColumnLetters($colIdx) . $rowNum;
                $str = htmlspecialchars((string) ($value ?? ''), ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $sheetData .= "<c r=\"{$ref}\" t=\"inlineStr\"{$style}><is><t>{$str}</t></is></c>";
            }

            $sheetData .= '</row>';
        }
        $sheetData .= '</sheetData>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . $colsXml
            . $sheetData
            . '</worksheet>';
    }
}
