<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PlatformMissions\MissionEvaluator;
use Illuminate\Console\Command;

final class BackfillStart30DayClubCampaign extends Command
{
    protected $signature = 'platform-missions:backfill-start-30d {--limit=500} {--after=0}';

    protected $description = 'Backfill only verifiable email and profile milestones for existing Lenya Club campaign users';

    public function handle(MissionEvaluator $missions): int
    {
        $limit = max(1, min(2000, (int) $this->option('limit')));
        $after = max(0, (int) $this->option('after'));

        $userIds = User::query()
            ->where('id', '>', $after)
            ->whereNull('disabled_at')
            ->whereNotNull('email_verified_at')
            ->whereNotNull('name')
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $processed = 0;
        $awards = 0;

        foreach ($userIds as $userId) {
            $user = User::query()->find($userId);
            if (! $user || $user->disabled_at !== null || $user->email_verified_at === null || blank($user->name)) {
                continue;
            }

            // These source facts are persisted account state, not synthetic events.
            // Registration alone is intentionally never rewarded.
            $awards += $missions->evaluate($user, 'auth.email_verified', (int) $user->getKey());
            $awards += $missions->evaluate($user, 'user.profile_completed', (int) $user->getKey());
            $processed++;
        }

        $this->info("Checked {$processed} verifiable existing account(s); completed {$awards} campaign mission(s).");

        return self::SUCCESS;
    }
}
