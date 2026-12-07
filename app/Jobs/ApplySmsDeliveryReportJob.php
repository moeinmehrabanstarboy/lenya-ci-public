<?php

namespace App\\Jobs;

use App\\Services\\Integrations\\SmsService;
use Illuminate\\Bus\\Queueable;
use Illuminate\\Contracts\\Queue\\ShouldBeUnique;
use Illuminate\\Contracts\\Queue\\ShouldQueue;
use Illuminate\\Foundation\\Bus\\Dispatchable;
use Illuminate\\Queue\\InteractsWithQueue;
use Illuminate\\Queue\\SerializesModels;

final class ApplySmsDeliveryReportJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $uniqueFor = 3600;

    public array $backoff = [5, 15, 30, 60, 120];

    public function __construct(public readonly string $providerMessageId)
    {
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return 'sms-report:'.hash('sha256', $this->providerMessageId);
    }

    public function handle(SmsService $sms): void
    {
        $sms->applyDeliveryReport($this->providerMessageId);
    }
}
