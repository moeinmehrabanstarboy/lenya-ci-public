<?php

namespace App\Console\Commands;

use App\Models\PlatformMissionAuditEvent;
use App\Models\RewardRedemption;
use App\Models\SubscriptionRewardGrant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ExpirePlatformRewardGrants extends Command
{
    protected $signature = 'platform-missions:expire-reward-grants {--limit=500}';

    protected $description = 'Mark ended temporary reward grants as expired without changing base subscriptions';

    public function handle(): int
    {
        $limit = max(1, min(2000, (int) $this->option('limit')));
        $candidateIds = SubscriptionRewardGrant::query()
            ->where('status', 'active')
            ->whereNotNull('effective_ends_at')
            ->where('effective_ends_at', '<=', now())
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $count = 0;
        foreach ($candidateIds as $candidateId) {
            DB::transaction(function () use ($candidateId, &$count): void {
                $grant = SubscriptionRewardGrant::query()
                    ->whereKey($candidateId)
                    ->lockForUpdate()
                    ->first();

                if (! $grant || $grant->status !== 'active'
                    || $grant->effective_ends_at === null || $grant->effective_ends_at->isFuture()) {
                    return;
                }

                $redemption = RewardRedemption::query()
                    ->whereKey($grant->source_redemption_id)
                    ->lockForUpdate()
                    ->first();

                $grant->forceFill(['status' => 'expired'])->save();
                if ($redemption && $redemption->status === 'active') {
                    $redemption->forceFill(['status' => 'expired'])->save();
                }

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
            }, 3);
        }

        $this->info("Expired {$count} platform reward grant(s).");

        return self::SUCCESS;
    }
}
