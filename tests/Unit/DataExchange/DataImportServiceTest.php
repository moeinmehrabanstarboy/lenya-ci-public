<?php

namespace Tests\Unit\DataExchange;

use App\Services\DataExchange\DataImportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class DataImportServiceTest extends TestCase
{
    private function fileReportingSize(int|false $size): UploadedFile
    {
        $smallFile = UploadedFile::fake()->create('upload.csv', 1);

        return new class(
            $smallFile->getPathname(),
            $size,
        ) extends UploadedFile {
            public function __construct(string $path, private int|false $reportedSize)
            {
                parent::__construct($path, 'upload.csv', 'text/csv', UPLOAD_ERR_OK, true);
            }

            public function getSize(): int|false
            {
                return $this->reportedSize;
            }
        };
    }

    public function test_upload_size_guard_rejects_files_above_ten_mib(): void
    {
        $this->expectException(ValidationException::class);

        DataImportService::assertUploadSize($this->fileReportingSize((10 * 1024 * 1024) + 1));
    }

    public function test_upload_size_guard_accepts_exactly_ten_mib(): void
    {
        DataImportService::assertUploadSize($this->fileReportingSize(10 * 1024 * 1024));

        $this->assertTrue(true);
    }

    public function test_upload_size_guard_rejects_empty_or_unknown_sizes(): void
    {
        foreach ([0, false] as $size) {
            try {
                DataImportService::assertUploadSize($this->fileReportingSize($size));
                $this->fail('Empty or unknown upload sizes must be rejected.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('file', $exception->errors());
            }
        }
    }
}
