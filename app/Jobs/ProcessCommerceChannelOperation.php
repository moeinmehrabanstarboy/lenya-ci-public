<?php

namespace App\Jobs;

use App\Services\Integrations\CommerceChannelOperationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class ProcessCommerceChannelOperation implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $uniqueFor = 900;

    public function uniqueId(): string
    {
        return 'commerce-channel-operation:'.$this->operationId.':attempt:'.$this->queueAttempt;
    }

    public function __construct(
        public readonly int $operationId,
        public readonly int $queueAttempt = 0,
    ) {}

    public function handle(CommerceChannelOperationService $operations): void
    {
        $operations->process($this->operationId);
    }
}
