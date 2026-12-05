<?php

namespace App\Jobs;

use App\Services\DataExchange\DataImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

final class PrepareDataImportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [30, 120, 300];

    public bool $afterCommit = true;

    public function __construct(public readonly int $importId) {}

    public function handle(DataImportService $imports): void
    {
        fwrite(STDERR, '[import-debug] prepare-job-handle'.PHP_EOL); fflush(STDERR);
        $imports->prepare($this->importId);
    }

    public function failed(Throwable $exception): void
    {
        app(DataImportService::class)->markFailed($this->importId);
    }
}
