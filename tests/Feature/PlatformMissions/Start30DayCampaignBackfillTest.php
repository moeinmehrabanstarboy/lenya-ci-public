<?php

namespace Tests\Feature\PlatformMissions;

use App\Models\PlatformMission;
use App\Models\User;
use App\Services\PlatformMissions\PointsLedgerService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class Start30DayCampaignBackfillTest extends TestCase
{
    use RefreshDatabase;

    public function test_backfill_awards_only_verified_existing_email_and_profile_facts_and_is_idempotent(): void
    {
        $verified = User::factory()->create([
            'name' => 'Existing verified account',
            'email_verified_at' => now()->subMonths(2),
        ]);
        $unverified = User::factory()->unverified()->create([
            'name' => 'Existing unverified account',
        ]);
        $legacyWorkspaceOwner = User::factory()->unverified()->create([
            'name' => 'Legacy Personal Tenant owner',
        ]);
        // Create the Personal Tenant before the mission exists: this represents
        // an existing account whose workspace event was never recorded.
        app(ProvisionPersonalTenant::class)->execute($legacyWorkspaceOwner);

        PlatformMission::query()->create([
            'code' => 'legacy-personal-workspace-backfill',
            'title' => 'فضای شخصی موجود',
            'category' => 'account',
            'mission_type' => 'event',
            'verification_method' => 'automatic',
            'event_key' => 'user.personal_workspace_provisioned',
            'points_reward' => 70,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);

        $this->artisan('platform-missions:backfill-start-30d --limit=100')
            ->assertExitCode(0);

        $points = app(PointsLedgerService::class);
        $this->assertSame(200, $points->balance($verified));
        $this->assertSame(0, $points->balance($unverified));
        $this->assertSame(70, $points->balance($legacyWorkspaceOwner));
        $this->assertDatabaseCount('user_mission_progress', 3);
        $this->assertDatabaseHas('user_mission_progress', [
            'user_id' => $verified->getKey(),
            'status' => 'completed',
        ]);
        $this->assertDatabaseHas('user_mission_progress', [
            'user_id' => $legacyWorkspaceOwner->getKey(),
            'platform_mission_id' => PlatformMission::query()
                ->where('code', 'legacy-personal-workspace-backfill')
                ->value('id'),
            'status' => 'completed',
        ]);
        $this->assertDatabaseMissing('user_mission_progress', [
            'user_id' => $unverified->getKey(),
            'status' => 'completed',
        ]);

        $this->artisan('platform-missions:backfill-start-30d --limit=100')
            ->assertExitCode(0);

        $this->assertSame(200, $points->balance($verified));
        $this->assertSame(70, $points->balance($legacyWorkspaceOwner));
        $this->assertDatabaseCount('user_mission_progress', 3);
        $this->assertDatabaseCount('user_points_ledger', 3);
    }
}
