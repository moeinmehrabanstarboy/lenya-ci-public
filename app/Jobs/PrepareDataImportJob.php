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

    public int $timeout = 3600;

    public bool $failOnTimeout = true;

    public array $backoff = [30, 120, 300];

    public function __construct(public readonly int $importId)
    {
        $this->afterCommit();
    }

    public function handle(DataImportService $imports): void
    {
        $imports->prepare($this->importId);
    }

    public function failed(Throwable $exception): void
    {
        app(DataImportService::class)->markFailed($this->importId);
    }
}
