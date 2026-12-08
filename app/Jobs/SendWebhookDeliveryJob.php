<?php

namespace App\Jobs;

use App\Services\Integrations\WebhookService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

final class SendWebhookDeliveryJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 6;

    public int $uniqueFor = 7200;

    public array $backoff = [60, 120, 240, 480, 900, 1800];

    public function __construct(public readonly int $deliveryId, public readonly int $generation = 0)
    {
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return 'webhook:'.$this->deliveryId.':'.$this->generation;
    }

    public function handle(WebhookService $webhooks): void
    {
        $webhooks->deliver($this->deliveryId, $this->generation);
    }

    public function failed(Throwable $exception): void
    {
        app(WebhookService::class)->markFailed($this->deliveryId, $this->generation);
    }
}
