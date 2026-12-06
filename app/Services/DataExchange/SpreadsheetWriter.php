<?php

namespace App\Services\DataExchange;

use Illuminate\Validation\ValidationException;
use ZipArchive;

final class SpreadsheetWriter
{
    /**
     * @param  array<int, array{name:string,headers:array<int,string>,rows:iterable<array<int,mixed>>}>  $sheets
     */
    public function writeXlsx(array $sheets, string $targetPath): int
    {
        if (! class_exists(ZipArchive::class)) {
            throw ValidationException::withMessages(['format' => 'قابلیت ZipArchive در سرور فعال نیست.']);
        }

        if ($sheets === [] || count($sheets) > 20) {
            throw ValidationException::withMessages(['sheets' => 'فایل باید حداقل یک و حداکثر ۲۰ شیت داشته باشد.']);
        }

        $temporarySheets = [];
        $rowCounts = [];
        $expandedBytes = 0;
        $maximumExpandedBytes = 104857600;

        try {
            foreach ($sheets as $index => $sheet) {
                if (! isset($sheet['name'], $sheet['headers'], $sheet['rows']) || ! is_array($sheet['headers']) || ! is_iterable($sheet['rows'])) {
                    throw ValidationException::withMessages(['sheets' => 'ساختار شیت خروجی معتبر نیست.']);
                }

                $temporaryPath = tempnam(sys_get_temp_dir(), 'lenya-xlsx-');
                if (! is_string($temporaryPath)) {
                    throw ValidationException::withMessages(['file' => 'فایل موقت شیت ساخته نشد.']);
                }

                $temporarySheets[] = $temporaryPath;
                $handle = fopen($temporaryPath, 'wb');
                if ($handle === false) {
                    throw ValidationException::withMessages(['file' => 'فایل موقت شیت قابل نوشتن نیست.']);
                }

                $count = 0;
                try {
                    $this->writeAll($handle, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                        .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>');
                    $this->writeWorksheetRow($handle, $sheet['headers'], 1);
                    $count = 0;

                    foreach ($sheet['rows'] as $row) {
                        $count++;
                        if ($count > 50000) {
                            throw ValidationException::withMessages(['rows' => 'هر شیت حداکثر می‌تواند ۵۰ هزار ردیف داشته باشد.']);
                        }

                        if (! is_array($row)) {
                            throw ValidationException::withMessages(['rows' => 'ساختار یک ردیف خروجی معتبر نیست.']);
                        }

                        $this->writeWorksheetRow($handle, $row, $count + 1);
                        $position = ftell($handle);
                        if ($position === false || $position > $maximumExpandedBytes) {
                            throw ValidationException::withMessages(['file' => 'حجم بازشده فایل XLSX از سقف ۱۰۰ مگابایت فراتر می‌رود.']);
                        }
                    }

                    $this->writeAll($handle, '</sheetData></worksheet>');
                } finally {
                    fclose($handle);
                }

                $size = filesize($temporaryPath);
                if (! is_int($size) || $size < 1) {
                    throw ValidationException::withMessages(['file' => 'اندازه فایل موقت شیت معتبر نیست.']);
                }

                $expandedBytes += $size;
                if ($expandedBytes > $maximumExpandedBytes) {
                    throw ValidationException::withMessages(['file' => 'حجم بازشده فایل XLSX از سقف ۱۰۰ مگابایت فراتر می‌رود.']);
                }

                $rowCounts[] = $count;
            }

            $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>';

            foreach ($temporarySheets as $index => $_) {
                $contentTypes .= '<Override PartName="/xl/worksheets/sheet'.($index + 1).'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            }
            $contentTypes .= '</Types>';

            $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
            $relationships = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';

            foreach ($sheets as $index => $sheet) {
                $number = $index + 1;
                $name = $this->safeSheetName((string) $sheet['name']);
                $workbook .= '<sheet name="'.$this->xml($name).'" sheetId="'.$number.'" r:id="rId'.$number.'"/>';
                $relationships .= '<Relationship Id="rId'.$number.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$number.'.xml"/>';
            }

            $workbook .= '</sheets></workbook>';
            $relationships .= '</Relationships>';

            $zip = new ZipArchive;
            if ($zip->open($targetPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw ValidationException::withMessages(['file' => 'فایل خروجی XLSX ساخته نشد.']);
            }

            $closed = false;
            try {
                $entries = [
                    '[Content_Types].xml' => $contentTypes,
                    '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
                    'xl/workbook.xml' => $workbook,
                    'xl/_rels/workbook.xml.rels' => $relationships,
                ];

                foreach ($entries as $name => $contents) {
                    if (! $zip->addFromString($name, $contents)) {
                        throw ValidationException::withMessages(['file' => 'افزودن ساختار داخلی به فایل XLSX ناموفق بود.']);
                    }
                }

                foreach ($temporarySheets as $index => $temporaryPath) {
                    if (! $zip->addFile($temporaryPath, 'xl/worksheets/sheet'.($index + 1).'.xml')) {
                        throw ValidationException::withMessages(['file' => 'افزودن شیت به فایل خروجی ناموفق بود.']);
                    }
                }
            } finally {
                $closed = $zip->close();
            }

            if (! $closed) {
                throw ValidationException::withMessages(['file' => 'نهایی‌سازی فایل XLSX ناموفق بود.']);
            }
        } finally {
            foreach ($temporarySheets as $temporaryPath) {
                if (is_file($temporaryPath)) {
                    @unlink($temporaryPath);
                }
            }
        }

        return array_sum($rowCounts);
    }

    /**
     * @param  array<int, mixed>  $headers
     * @param  iterable<array<int, mixed>>  $rows
     */
    public function writeCsv(array $headers, iterable $rows, string $targetPath): int
    {
        $handle = fopen($targetPath, 'wb');
        if ($handle === false) {
            throw ValidationException::withMessages(['file' => 'فایل CSV خروجی ساخته نشد.']);
        }

        $count = 0;
        try {
            if (fwrite($handle, "\xEF\xBB\xBF") !== 3
                || fputcsv($handle, $this->safeRow($headers), ',', '"', '') === false) {
                throw ValidationException::withMessages(['file' => 'نوشتن سربرگ CSV ناموفق بود.']);
            }

            foreach ($rows as $row) {
                if ($count >= 50000) {
                    throw ValidationException::withMessages(['rows' => 'خروجی CSV فعلاً تا ۵۰ هزار ردیف محدود است.']);
                }
                if (fputcsv($handle, $this->safeRow($row), ',', '"', '') === false) {
                    throw ValidationException::withMessages(['file' => 'نوشتن یکی از ردیف‌های CSV ناموفق بود.']);
                }
                $count++;
            }
        } finally {
            fclose($handle);
        }

        return $count;
    }

    private function safeRow(array $values): array
    {
        return array_map(function (mixed $value): string {
            $text = $value === null ? '' : (is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            // Excel may ignore leading spaces/control characters before formula
            // prefixes, so neutralize them as well as direct formula starters.
            if ($text !== '' && ! is_numeric($text) && preg_match('/^[\x00-\x20]*[=+\-@]/', $text)) {
                return "'".$text;
            }

            return $text;
        }, $values);
    }

    /** @param resource $handle
     * @param  array<int, mixed>  $values
     */
    private function writeWorksheetRow($handle, array $values, int $rowNumber): void
    {
        $this->writeAll($handle, '<row r="'.$rowNumber.'">');

        foreach (array_values($this->safeRow($values)) as $columnIndex => $value) {
            $reference = $this->columnName($columnIndex + 1).$rowNumber;
            if ($value !== '' && is_numeric($value)) {
                $cell = '<c r="'.$reference.'"><v>'.$this->xml($value).'</v></c>';
            } else {
                $cell = '<c r="'.$reference.'" t="inlineStr"><is><t xml:space="preserve">'.$this->xml($value).'</t></is></c>';
            }

            $this->writeAll($handle, $cell);
        }

        $this->writeAll($handle, '</row>');
    }

    /** @param resource $handle */
    private function writeAll($handle, string $content): void
    {
        $length = strlen($content);
        $written = 0;

        while ($written < $length) {
            $result = fwrite($handle, substr($content, $written));
            if ($result === false || $result === 0) {
                throw ValidationException::withMessages(['file' => 'نوشتن فایل خروجی ناقص یا ناموفق بود.']);
            }

            $written += $result;
        }
    }

    private function worksheetXml(array $rows): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';

        foreach ($rows as $rowIndex => $row) {
            $number = $rowIndex + 1;
            $xml .= '<row r="'.$number.'">';
            foreach (array_values($row) as $columnIndex => $value) {
                $reference = $this->columnName($columnIndex + 1).$number;
                if ($value !== '' && is_numeric($value)) {
                    $xml .= '<c r="'.$reference.'"><v>'.$this->xml((string) $value).'</v></c>';
                } else {
                    $xml .= '<c r="'.$reference.'" t="inlineStr"><is><t xml:space="preserve">'.$this->xml((string) $value).'</t></is></c>';
                }
            }
            $xml .= '</row>';
        }

        return $xml.'</sheetData></worksheet>';
    }

    private function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function columnName(int $number): string
    {
        $name = '';
        while ($number > 0) {
            $remainder = ($number - 1) % 26;
            $name = chr(65 + $remainder).$name;
            $number = intdiv($number - 1, 26);
        }

        return $name;
    }

    private function safeSheetName(string $name): string
    {
        $name = preg_replace('/[\\\\\\/\\?\\*\\[\\]:]/', '_', $name) ?: 'Sheet';
        $name = trim($name, "' ");

        return mb_substr($name !== '' ? $name : 'Sheet', 0, 31);
    }
}
