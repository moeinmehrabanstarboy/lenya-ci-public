<?php

namespace Tests\Feature\PlatformMissions;

use App\Models\User;
use App\Services\PlatformMissions\PointsLedgerService;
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

        $this->artisan('platform-missions:backfill-start-30d --limit=100')
            ->assertExitCode(0);

        $this->assertSame(200, app(PointsLedgerService::class)->balance($verified));
        $this->assertSame(0, app(PointsLedgerService::class)->balance($unverified));
        $this->assertDatabaseCount('user_mission_progress', 2);
        $this->assertDatabaseHas('user_mission_progress', [
            'user_id' => $verified->getKey(),
            'status' => 'completed',
        ]);
        $this->assertDatabaseMissing('user_mission_progress', [
            'user_id' => $unverified->getKey(),
            'status' => 'completed',
        ]);

        $this->artisan('platform-missions:backfill-start-30d --limit=100')
            ->assertExitCode(0);

        $this->assertSame(200, app(PointsLedgerService::class)->balance($verified));
        $this->assertDatabaseCount('user_mission_progress', 2);
        $this->assertDatabaseCount('user_points_ledger', 2);
    }
}
