<?php

namespace App\Services\DataExchange;

use DOMDocument;
use DOMXPath;
use Generator;
use Illuminate\Validation\ValidationException;
use ZipArchive;

final class SpreadsheetReader
{
    private const MAX_ROWS = 50000;

    private const MAX_COLUMNS = 100;

    private const MAX_EXPANDED_BYTES = 52428800;

    public function preview(string $path, string $format, int $sampleSize = 20): array
    {
        $generator = $this->rows($path, $format);
        $headers = $generator->current();

        if (! is_array($headers) || $headers === []) {
            throw ValidationException::withMessages(['file' => 'سطر عنوان ستون‌ها در فایل پیدا نشد.']);
        }

        $headers = array_map(static fn ($value): string => trim((string) $value), $headers);
        if (count(array_filter($headers, static fn (string $value): bool => $value !== '')) !== count($headers)) {
            throw ValidationException::withMessages(['file' => 'نام تمام ستون‌های فایل باید پر باشد.']);
        }

        $normalized = array_map(static fn (string $value): string => mb_strtolower($value), $headers);
        if (count(array_unique($normalized)) !== count($normalized)) {
            throw ValidationException::withMessages(['file' => 'نام ستون‌ها نباید تکراری باشد.']);
        }

        $generator->next();
        $sample = [];
        while ($generator->valid() && count($sample) < $sampleSize) {
            $sample[] = $generator->current();
            $generator->next();
        }

        return [
            'headers' => $headers,
            'sample' => $sample,
            'sample_count' => count($sample),
        ];
    }

    /**
     * @return Generator<int, array<int, string>>
     */
    public function rows(string $path, string $format): Generator
    {
        if ($format === 'csv') {
            yield from $this->csvRows($path);

            return;
        }

        if ($format === 'xlsx') {
            yield from $this->xlsxRows($path);

            return;
        }

        throw ValidationException::withMessages(['format' => 'قالب فایل پشتیبانی نمی‌شود.']);
    }

    /**
     * @return Generator<int, array<int, string>>
     */
    private function csvRows(string $path): Generator
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw ValidationException::withMessages(['file' => 'فایل قابل خواندن نیست.']);
        }

        try {
            $prefix = fread($handle, 3);
            if ($prefix !== "\xEF\xBB\xBF") {
                rewind($handle);
            }

            $firstLine = fgets($handle);
            if ($firstLine === false) {
                return;
            }

            $delimiter = $this->detectDelimiter($firstLine);
            rewind($handle);
            if ($prefix === "\xEF\xBB\xBF") {
                fread($handle, 3);
            }

            $rowNumber = 0;
            while (($row = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
                $rowNumber++;
                if ($rowNumber > self::MAX_ROWS) {
                    throw ValidationException::withMessages(['file' => 'فایل بیش از ۵۰ هزار ردیف دارد.']);
                }

                if (count($row) > self::MAX_COLUMNS) {
                    throw ValidationException::withMessages(['file' => 'فایل بیش از ۱۰۰ ستون دارد.']);
                }

                $row = array_map(static fn ($value): string => (string) ($value ?? ''), $row);
                if (count(array_filter($row, static fn (string $value): bool => trim($value) !== '')) === 0) {
                    continue;
                }

                foreach ($row as $value) {
                    if (! mb_check_encoding($value, 'UTF-8')) {
                        throw ValidationException::withMessages(['file' => 'فایل CSV باید دارای کدگذاری UTF-8 معتبر باشد.']);
                    }
                }

                yield $row;
            }
        } finally {
            fclose($handle);
        }
    }

    private function detectDelimiter(string $line): string
    {
        $bestDelimiter = ',';
        $bestColumnCount = 1;

        foreach ([',', ';', "\t"] as $delimiter) {
            $columns = str_getcsv($line, $delimiter, '"', '\\\\');
            $columnCount = is_array($columns) ? count($columns) : 1;

            if ($columnCount > $bestColumnCount) {
                $bestColumnCount = $columnCount;
                $bestDelimiter = $delimiter;
            }
        }

        return $bestDelimiter;
    }

    /**
     * @return Generator<int, array<int, string>>
     */
    private function xlsxRows(string $path): Generator
    {
        if (! class_exists(ZipArchive::class)) {
            throw ValidationException::withMessages(['file' => 'قابلیت ZipArchive در سرور فعال نیست.']);
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages(['file' => 'ساختار فایل XLSX معتبر نیست.']);
        }

        try {
            $expandedBytes = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = (string) ($stat['name'] ?? '');
                $expandedBytes += (int) ($stat['size'] ?? 0);

                if (str_contains($name, '..') || str_starts_with($name, '/') || str_contains($name, '\\')) {
                    throw ValidationException::withMessages(['file' => 'مسیر داخلی غیرمجاز در فایل XLSX وجود دارد.']);
                }

                $lower = strtolower($name);
                if (str_contains($lower, 'vbaproject.bin') || str_starts_with($lower, 'xl/externallinks/')) {
                    throw ValidationException::withMessages(['file' => 'فایل‌های دارای Macro یا پیوند خارجی پشتیبانی نمی‌شوند.']);
                }

                if ($expandedBytes > self::MAX_EXPANDED_BYTES) {
                    throw ValidationException::withMessages(['file' => 'حجم بازشده فایل XLSX بیش از حد مجاز است.']);
                }
            }

            $workbookXml = $zip->getFromName('xl/workbook.xml');
            $relationshipsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
            if (! is_string($workbookXml) || ! is_string($relationshipsXml)) {
                throw ValidationException::withMessages(['file' => 'ساختار Workbook فایل XLSX معتبر نیست.']);
            }

            $workbookDocument = $this->loadXml($workbookXml);
            $workbookXpath = new DOMXPath($workbookDocument);
            $workbookXpath->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $workbookXpath->registerNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
            $sheets = $workbookXpath->query('/x:workbook/x:sheets/x:sheet');
            if ($sheets === false || $sheets->length !== 1) {
                throw ValidationException::withMessages(['file' => 'برای Import، فایل XLSX باید دقیقاً یک برگه داشته باشد؛ برگه‌های اضافی را جداگانه بارگذاری کنید.']);
            }

            $relationshipId = $sheets->item(0)?->getAttributeNS(
                'http://schemas.openxmlformats.org/officeDocument/2006/relationships',
                'id',
            ) ?? '';
            if ($relationshipId === '') {
                throw ValidationException::withMessages(['file' => 'پیوند برگه اصلی در فایل XLSX معتبر نیست.']);
            }

            $relationshipsDocument = $this->loadXml($relationshipsXml);
            $relationshipsXpath = new DOMXPath($relationshipsDocument);
            $relationshipsXpath->registerNamespace('p', 'http://schemas.openxmlformats.org/package/2006/relationships');
            $relationship = null;
            foreach ($relationshipsXpath->query('/p:Relationships/p:Relationship') ?: [] as $candidate) {
                if ($candidate->getAttribute('Id') === $relationshipId) {
                    $relationship = $candidate;
                    break;
                }
            }

            $target = $relationship?->getAttribute('Target') ?? '';
            if (! $relationship
                || $relationship->getAttribute('Type') !== 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet'
                || $relationship->getAttribute('TargetMode') === 'External'
                || $target === ''
                || str_starts_with($target, '/')
                || str_contains($target, '..')
                || str_contains($target, '\\\\')) {
                throw ValidationException::withMessages(['file' => 'مسیر برگه اصلی در فایل XLSX معتبر نیست.']);
            }

            $sheetEntry = str_starts_with($target, 'xl/')
                ? $target
                : 'xl/'.$target;
            if (! str_starts_with($sheetEntry, 'xl/worksheets/')) {
                throw ValidationException::withMessages(['file' => 'برگه اصلی باید در پوشه استاندارد Worksheets قرار داشته باشد.']);
            }

            $sheetXml = $zip->getFromName($sheetEntry);
            if (! is_string($sheetXml) || $sheetXml === '') {
                throw ValidationException::withMessages(['file' => 'برگه اصلی فایل XLSX خوانده نمی‌شود.']);
            }

            $sharedStrings = [];
            $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
            if (is_string($sharedXml) && $sharedXml !== '') {
                $sharedDocument = $this->loadXml($sharedXml);
                $sharedXpath = new DOMXPath($sharedDocument);
                $sharedXpath->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

                foreach ($sharedXpath->query('/x:sst/x:si') ?: [] as $item) {
                    $sharedStrings[] = $item->textContent;
                }
            }

            $document = $this->loadXml($sheetXml);
            $xpath = new DOMXPath($document);
            $xpath->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

            $rowNumber = 0;
            foreach ($xpath->query('/x:worksheet/x:sheetData/x:row') ?: [] as $rowNode) {
                $rowNumber++;
                if ($rowNumber > self::MAX_ROWS) {
                    throw ValidationException::withMessages(['file' => 'فایل بیش از ۵۰ هزار ردیف دارد.']);
                }

                $cells = [];
                $maxColumn = -1;
                foreach ($xpath->query('./x:c', $rowNode) ?: [] as $cell) {
                    if ($xpath->query('./x:f', $cell)?->length > 0) {
                        throw ValidationException::withMessages(['file' => 'سلول‌های دارای Formula در فایل ورودی مجاز نیستند.']);
                    }

                    $reference = (string) $cell->getAttribute('r');
                    if (! preg_match('/^([A-Z]+)[0-9]+$/i', $reference, $matches)) {
                        throw ValidationException::withMessages(['file' => 'آدرس سلول در فایل XLSX معتبر نیست.']);
                    }

                    $column = $this->columnIndex(strtoupper($matches[1]));
                    if ($column >= self::MAX_COLUMNS) {
                        throw ValidationException::withMessages(['file' => 'فایل بیش از ۱۰۰ ستون دارد.']);
                    }

                    $type = (string) $cell->getAttribute('t');
                    $valueNode = $xpath->query('./x:v', $cell)?->item(0);
                    $value = $valueNode?->textContent ?? '';

                    if ($type === 's') {
                        $index = (int) $value;
                        $value = $sharedStrings[$index] ?? '';
                    } elseif ($type === 'inlineStr') {
                        $value = $xpath->query('./x:is', $cell)?->item(0)?->textContent ?? '';
                    } elseif ($type === 'b') {
                        $value = $value === '1' ? 'TRUE' : 'FALSE';
                    }

                    $cells[$column] = (string) $value;
                    $maxColumn = max($maxColumn, $column);
                }

                if ($maxColumn < 0) {
                    continue;
                }

                yield array_map(
                    static fn (int $index): string => (string) ($cells[$index] ?? ''),
                    range(0, $maxColumn),
                );
            }
        } finally {
            $zip->close();
        }
    }

    private function loadXml(string $xml): DOMDocument
    {
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw ValidationException::withMessages(['file' => 'ساختار XML خارجی یا Entity در فایل مجاز نیست.']);
        }

        $document = new DOMDocument;
        $document->resolveExternals = false;
        $document->substituteEntities = false;

        if (! $document->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_COMPACT)) {
            throw ValidationException::withMessages(['file' => 'XML داخلی فایل XLSX معتبر نیست.']);
        }

        return $document;
    }

    private function columnIndex(string $letters): int
    {
        $value = 0;
        foreach (str_split($letters) as $letter) {
            $value = ($value * 26) + (ord($letter) - 64);
        }

        return $value - 1;
    }
}
