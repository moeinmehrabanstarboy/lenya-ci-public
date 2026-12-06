<?php

namespace Tests\Unit\DataExchange;

use App\Services\DataExchange\SpreadsheetReader;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\TestCase;

final class SpreadsheetReaderResourceLimitTest extends TestCase
{
    public function test_csv_reader_rejects_more_than_fifty_thousand_rows(): void
    {
        $path = $this->temporaryCsv();

        try {
            $handle = fopen($path, 'wb');
            self::assertIsResource($handle);

            for ($row = 0; $row < 50001; $row++) {
                fputcsv($handle, ['value-'.$row]);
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

    private function temporaryCsv(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'lenya-csv-limit-');

        self::assertIsString($path);

        return $path;
    }
}
