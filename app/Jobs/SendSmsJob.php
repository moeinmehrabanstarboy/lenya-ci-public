<?php

namespace App\\Jobs;

use App\\Services\\Integrations\\SmsService;
use Illuminate\\Bus\\Queueable;
use Illuminate\\Contracts\\Queue\\ShouldBeUnique;
use Illuminate\\Contracts\\Queue\\ShouldQueue;
use Illuminate\\Foundation\\Bus\\Dispatchable;
use Illuminate\\Queue\\InteractsWithQueue;
use Illuminate\\Queue\\SerializesModels;
use Throwable;

final class SendSmsJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    public int $uniqueFor = 3600;

    public array $backoff = [60, 180, 600, 1200];

    public function __construct(public readonly int $messageId)
    {
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return 'sms:'.$this->messageId;
    }

    public function handle(SmsService $sms): void
    {
        $sms->deliver($this->messageId);
    }

    public function failed(Throwable $exception): void
    {
        app(SmsService::class)->markFailed($this->messageId, 'ارسال پس از تلاش‌های مجاز ناموفق بود.');
    }
}
