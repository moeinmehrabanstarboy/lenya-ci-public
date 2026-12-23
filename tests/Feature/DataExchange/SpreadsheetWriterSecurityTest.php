<?php

namespace Tests\Feature\DataExchange;

use App\Services\DataExchange\SpreadsheetWriter;
use Tests\TestCase;

final class SpreadsheetWriterSecurityTest extends TestCase
{
    public function test_csv_output_neutralizes_formula_like_cells_without_changing_numeric_values(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'lenya-csv-security-');

        self::assertIsString($path);

        try {
            $writer = app(SpreadsheetWriter::class);
            $writer->writeCsv(
                ['=HEADER()'],
                [[
                    '=1+1',
                    '+SUM(A1:A2)',
                    '-1+1',
                    '@SUM(A1:A2)',
                    " \t=1+1",
                    '-12.50',
                    '12345',
                    'SKU-123',
                ]],
                $path,
            );

            $handle = fopen($path, 'rb');
            self::assertNotFalse($handle);

            try {
                self::assertSame(["\xEF\xBB\xBF'=HEADER()"], fgetcsv($handle));
                self::assertSame([
                    "'=1+1",
                    "'+SUM(A1:A2)",
                    "'-1+1",
                    "'@SUM(A1:A2)",
                    "' \t=1+1",
                    '-12.50',
                    '12345',
                    'SKU-123',
                ], fgetcsv($handle));
            } finally {
                fclose($handle);
            }
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
