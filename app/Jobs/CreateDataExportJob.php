<?php

namespace App\Jobs;

use App\Services\DataExchange\DataExportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

final class CreateDataExportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 3600;

    public bool $failOnTimeout = true;

    public array $backoff = [60, 180, 600];

    public function __construct(public readonly int $exportId)
    {
        $this->afterCommit();
    }

    public function handle(DataExportService $exports): void
    {
        $exports->build($this->exportId);
    }

    public function failed(Throwable $exception): void
    {
        app(DataExportService::class)->markFailed($this->exportId);
    }
}
