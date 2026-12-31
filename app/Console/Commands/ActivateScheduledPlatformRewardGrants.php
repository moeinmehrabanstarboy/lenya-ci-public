<?php

namespace App\Console\Commands;

use App\Models\SubscriptionRewardGrant;
use App\Services\PlatformMissions\RewardRedemptionService;
use Illuminate\Console\Command;

final class ActivateScheduledPlatformRewardGrants extends Command
{
    protected $signature = 'platform-missions:activate-scheduled-reward-grants {--limit=200}';

    protected $description = 'Activate user-claimed reward grants when their Personal Tenant schedule becomes eligible';

    public function handle(RewardRedemptionService $service): int
    {
        $limit = max(1, min(1000, (int) $this->option('limit')));
        $candidateIds = SubscriptionRewardGrant::query()
            ->where('status', 'scheduled')
            // Skip disabled owners before applying the bounded queue limit, so
            // overdue grants cannot occupy every scheduler batch indefinitely.
            ->whereHas('user', fn ($query) => $query->whereNull('disabled_at'))
            ->whereNotNull('effective_starts_at')
            ->where('effective_starts_at', '<=', now())
            ->orderBy('effective_starts_at')
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $processed = 0;
        foreach ($candidateIds as $candidateId) {
            if ($service->activateDueScheduledGrant((int) $candidateId)) {
                $processed++;
            }
        }

        $this->info("Processed {$processed} scheduled platform reward grant(s).");

        return self::SUCCESS;
    }
}
