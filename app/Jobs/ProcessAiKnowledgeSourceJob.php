<?php

namespace App\Jobs;

use App\Ai\Knowledge\KnowledgeDocumentProcessor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

final class ProcessAiKnowledgeSourceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 300;
    public bool $failOnTimeout = true;
    public array $backoff = [30, 120];

    public function __construct(
        public readonly int $tenantId,
        public readonly int $workspaceId,
        public readonly int $sourceId,
    ) {
        $this->afterCommit();
    }

    public function handle(KnowledgeDocumentProcessor $processor): void
    {
        if (! $processor->claim($this->tenantId, $this->workspaceId, $this->sourceId)) {
            return;
        }

        try {
            $processor->processClaimed($this->tenantId, $this->workspaceId, $this->sourceId);
        } catch (Throwable $exception) {
            $processor->releaseForRetry($this->tenantId, $this->workspaceId, $this->sourceId);
            throw $exception;
        }
    }

    public function failed(Throwable $exception): void
    {
        app(KnowledgeDocumentProcessor::class)->markFailed(
            $this->tenantId,
            $this->workspaceId,
            $this->sourceId,
        );
    }
}
