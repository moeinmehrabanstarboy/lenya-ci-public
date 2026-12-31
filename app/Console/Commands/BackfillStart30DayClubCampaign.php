<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PlatformMissions\MissionEvaluator;
use Illuminate\Console\Command;

final class BackfillStart30DayClubCampaign extends Command
{
    protected $signature = 'platform-missions:backfill-start-30d {--limit=500} {--after=0}';

    protected $description = 'Backfill verifiable legacy account and Personal Tenant milestones without synthetic events';

    public function handle(MissionEvaluator $missions): int
    {
        $limit = max(1, min(2000, (int) $this->option('limit')));
        $after = max(0, (int) $this->option('after'));

        $users = User::query()
            ->where('id', '>', $after)
            ->whereNull('disabled_at')
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'name', 'email_verified_at']);

        $processed = 0;
        $awards = 0;

        foreach ($users as $user) {
            // These evaluations inspect persisted facts and owned records. They do
            // not manufacture registration, tool-save or activity-day events.
            if ($user->email_verified_at !== null) {
                $awards += $missions->evaluate($user, 'auth.email_verified', (int) $user->getKey());

                if (filled($user->name)) {
                    $awards += $missions->evaluate($user, 'user.profile_completed', (int) $user->getKey());
                }
            }

            // The evaluator verifies Personal Tenant ownership, its linked
            // workspace and active owner memberships before any mission can pass.
            $awards += $missions->evaluate($user, 'user.personal_workspace_provisioned');
            $processed++;
        }

        $this->info("Checked {$processed} existing account(s); completed {$awards} verifiable mission(s).");

        return self::SUCCESS;
    }
}
