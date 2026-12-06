<?php

namespace Tests\Unit\DataExchange;

use App\Services\DataExchange\SpreadsheetReader;
use App\Services\DataExchange\SpreadsheetWriter;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class SpreadsheetReaderResourceLimitTest extends TestCase
{
    public function test_csv_reader_rejects_more_than_fifty_thousand_rows(): void
    {
        $path = $this->temporaryCsv();

        try {
            $handle = fopen($path, 'wb');
            if (! is_resource($handle)) {
                self::fail('Unable to create the CSV fixture.');
            }

            for ($row = 0; $row < 50001; $row++) {
                fputcsv($handle, ['value-'.$row], ',', '"', '\\');
            }

            fclose($handle);

            $this->expectException(ValidationException::class);

            iterator_to_array(app(SpreadsheetReader::class)->rows($path, 'csv'));
        } finally {
            @unlink($path);
        }
    }

    public function test_csv_reader_rejects_more_than_one_hundred_columns(): void
    {
        $path = $this->temporaryCsv();

        try {
            file_put_contents($path, implode(',', array_fill(0, 101, 'column')));

            $this->expectException(ValidationException::class);

            iterator_to_array(app(SpreadsheetReader::class)->rows($path, 'csv'));
        } finally {
            @unlink($path);
        }
    }

    public function test_csv_reader_rejects_invalid_utf8_values(): void
    {
        $path = $this->temporaryCsv();

        try {
            file_put_contents($path, "name\n\xC3\x28");

            $this->expectException(ValidationException::class);

            iterator_to_array(app(SpreadsheetReader::class)->rows($path, 'csv'));
        } finally {
            @unlink($path);
        }
    }

    public function test_xlsx_writer_rejects_more_than_fifty_thousand_rows_per_sheet(): void
    {
        $rows = static function (): \Generator {
            for ($row = 0; $row < 50001; $row++) {
                yield ['value-'.$row];
            }
        };

        $target = tempnam(sys_get_temp_dir(), 'lenya-xlsx-limit-');

        if (! is_string($target)) {
            self::fail('Unable to create the XLSX target fixture.');
        }

        try {
            $this->expectException(ValidationException::class);

            app(SpreadsheetWriter::class)->writeXlsx([
                ['name' => 'Resource limit', 'headers' => ['value'], 'rows' => $rows()],
            ], $target);
        } finally {
            @unlink($target);
        }
    }


    public function test_xlsx_reader_rejects_more_than_fifty_megabytes_of_expanded_entries(): void
    {
        if (! class_exists(\ZipArchive::class)) {
            $this->markTestSkipped('ZipArchive is required to build the XLSX fixture.');
        }

        $archivePath = tempnam(sys_get_temp_dir(), 'lenya-xlsx-expanded-');
        $expandedPath = tempnam(sys_get_temp_dir(), 'lenya-xlsx-payload-');

        if (! is_string($archivePath) || ! is_string($expandedPath)) {
            self::fail('Unable to create the XLSX resource fixtures.');
        }

        try {
            $payload = fopen($expandedPath, 'wb');
            if (! is_resource($payload)) {
                self::fail('Unable to create the expanded XLSX entry.');
            }

            $chunk = str_repeat('A', 1024 * 1024);
            for ($index = 0; $index < 52; $index++) {
                fwrite($payload, $chunk);
            }
            fclose($payload);

            $zip = new \ZipArchive;
            self::assertSame(true, $zip->open($archivePath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
            self::assertTrue($zip->addFile($expandedPath, 'xl/sharedStrings.xml'));
            self::assertTrue($zip->close());

            $this->expectException(ValidationException::class);

            iterator_to_array(app(SpreadsheetReader::class)->rows($archivePath, 'xlsx'));
        } finally {
            @unlink($archivePath);
            @unlink($expandedPath);
        }
    }


    private function temporaryCsv(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'lenya-csv-limit-');

        if (! is_string($path)) {
            throw new \RuntimeException('Unable to create the CSV fixture.');
        }

        return $path;
    }
}
