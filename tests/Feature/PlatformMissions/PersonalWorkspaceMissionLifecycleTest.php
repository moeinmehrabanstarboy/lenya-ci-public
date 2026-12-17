<?php

namespace Tests\\Feature\\PlatformMissions;

use App\\Models\\PlatformMission;
use App\\Models\\User;
use App\\Services\\PlatformMissions\\PointsLedgerService;
use App\\Services\\Tenancy\\ProvisionPersonalTenant;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Tests\\TestCase;

class PersonalWorkspaceMissionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_personal_workspace_is_not_retroactively_rewarded_on_reprovisioning(): void
    {
        $user = User::factory()->create();
        $provisioner = app(ProvisionPersonalTenant::class);

        $tenant = $provisioner->execute($user);

        PlatformMission::query()->create([
            'code' => 'workspace-provisioned-once',
            'title' => 'ساخت فضای شخصی',
            'category' => 'account',
            'mission_type' => 'event',
            'verification_method' => 'automatic',
            'event_key' => 'user.personal_workspace_provisioned',
            'points_reward' => 100,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);

        $again = $provisioner->execute($user);

        $this->assertSame($tenant->getKey(), $again->getKey());
        $this->assertSame(0, app(PointsLedgerService::class)->balance($user));
        $this->assertDatabaseCount('user_mission_progress', 0);
    }

    public function test_new_personal_workspace_awards_the_active_event_mission_once(): void
    {
        $user = User::factory()->create();
        PlatformMission::query()->create([
            'code' => 'workspace-provisioned-active',
            'title' => 'ساخت فضای شخصی',
            'category' => 'account',
            'mission_type' => 'event',
            'verification_method' => 'automatic',
            'event_key' => 'user.personal_workspace_provisioned',
            'points_reward' => 100,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);

        app(ProvisionPersonalTenant::class)->execute($user);
        app(ProvisionPersonalTenant::class)->execute($user);

        $this->assertSame(100, app(PointsLedgerService::class)->balance($user));
        $this->assertDatabaseCount('user_mission_progress', 1);
        $this->assertDatabaseCount('user_points_ledger', 1);
    }
}
