<?php

namespace App\Console\Commands;

use App\Models\PlatformMissionAuditEvent;
use App\Models\RewardRedemption;
use App\Models\SubscriptionRewardGrant;
use Illuminate\Console\Command;

final class ExpirePlatformRewardGrants extends Command
{
    protected $signature = 'platform-missions:expire-reward-grants {--limit=500}';

    protected $description = 'Mark ended temporary reward grants as expired without changing base subscriptions';

    public function handle(): int
    {
        $count = 0;
        SubscriptionRewardGrant::query()
            ->where('status', 'active')
            ->where('ends_at', '<=', now())
            ->orderBy('id')
            ->limit(max(1, min(2000, (int) $this->option('limit'))))
            ->get()
            ->each(function (SubscriptionRewardGrant $grant) use (&$count): void {
                $grant->forceFill(['status' => 'expired'])->save();
                RewardRedemption::query()
                    ->whereKey($grant->source_redemption_id)
                    ->where('status', 'active')
                    ->update(['status' => 'expired', 'updated_at' => now()]);
                PlatformMissionAuditEvent::query()->create([
                    'actor_user_id' => null,
                    'subject_user_id' => $grant->user_id,
                    'event_key' => 'reward_grant.expired',
                    'subject_type' => SubscriptionRewardGrant::class,
                    'subject_id' => $grant->getKey(),
                    'metadata' => ['redemption_id' => $grant->source_redemption_id],
                    'occurred_at' => now(),
                ]);
                $count++;
            });

        $this->info("Expired {$count} platform reward grant(s).");

        return self::SUCCESS;
    }
}
