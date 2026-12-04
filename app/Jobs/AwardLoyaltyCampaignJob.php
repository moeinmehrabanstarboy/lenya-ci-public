<?php

namespace App\Jobs;

use App\Services\Loyalty\LoyaltyService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

final class AwardLoyaltyCampaignJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    public array $backoff = [60, 180, 600, 1200];

    public bool $afterCommit = true;

    public function __construct(public readonly int $campaignId) {}

    public function handle(LoyaltyService $loyalty): void
    {
        $campaign = \Illuminate\Support\Facades\DB::table('loyalty_campaigns')
            ->where('id', $this->campaignId)
            ->where('status', 'active')
            ->first();

        if ($campaign?->starts_at !== null && now()->lessThan($campaign->starts_at)) {
            $this->release(max(1, (int) now()->diffInSeconds($campaign->starts_at)));

            return;
        }

        $loyalty->awardCampaign($this->campaignId);
    }

    public function failed(Throwable $exception): void
    {
        \Illuminate\Support\Facades\DB::table('loyalty_campaigns')
            ->where('id', $this->campaignId)
            ->where('status', 'active')
            ->update(['status' => 'failed', 'updated_at' => now()]);
    }
}
