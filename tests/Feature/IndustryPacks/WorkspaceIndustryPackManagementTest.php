<?php

namespace Tests\Feature\IndustryPacks;

use App\Models\Plan;
use App\Models\User;
use App\Services\Subscriptions\EntitlementService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class WorkspaceIndustryPackManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_owner_can_view_and_manage_pack_installation_lifecycle(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-packs.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/industry-packs/index')
                ->where('pack.id', 'commercial.retail')
                ->where('installation.status', 'active')
                ->where('installation.platformVersion', config('industry-packs.platform_version'))
                ->has('pack.optionalModules', 1)
                ->where('enabledModules', fn ($modules) => collect($modules)->contains('branches'))
                ->where('settingsSchema.id', 'workspace.reporting_preferences')
                ->where('settings.default_period', 'month')
                ->where('canManage', true)
                ->where('pack.rolePermissions.owner', fn ($permissions) => collect($permissions)->contains('store.manage'))
                ->where('pack.rolePermissions.member', fn ($permissions) => collect($permissions)->contains('store.view')
                    && ! collect($permissions)->contains('store.manage'))
            );

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.industry-packs.disable', $workspace))
            ->assertRedirect()
            ->assertSessionHas('status', 'industry-pack-disabled');

        $this->assertDatabaseHas('industry_pack_installations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'pack_id' => 'commercial.retail',
            'status' => 'disabled',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-packs.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('installation.status', 'disabled')
                ->where('canManage', true)
                ->has('events', 2)
            );

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.industry-packs.enable', $workspace))
            ->assertRedirect()
            ->assertSessionHas('status', 'industry-pack-enabled');

        $this->assertDatabaseHas('industry_pack_installations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'pack_id' => 'commercial.retail',
            'status' => 'active',
            'revision' => 3,
        ]);
    }

    public function test_workspace_member_can_view_pack_metadata_but_cannot_manage_installation(): void
    {
        [, $tenant, $workspace] = $this->createBusinessWorkspace();
        $member = $this->addMember($tenant, $workspace, 'pack-read-only-member');

        $session = ['current_tenant_id' => $tenant->getKey()];
        $this->actingAs($member)
            ->withSession($session)
            ->get(route('workspaces.industry-packs.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/industry-packs/index')
                ->where('pack.id', 'commercial.retail')
                ->where('installation.status', 'active')
                ->where('canManage', false)
            );

        $eventCount = DB::table('industry_pack_installation_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $this->actingAs($member)
            ->withSession($session)
            ->patch(route('workspaces.industry-packs.settings', $workspace), [
                'settings' => [
                    'default_period' => 'quarter',
                    'compare_previous_period' => true,
                ],
            ])
            ->assertForbidden();

        $this->actingAs($member)
            ->withSession($session)
            ->patch(route('workspaces.industry-packs.configure', $workspace), [
                'optional_modules' => [],
            ])
            ->assertForbidden();

        $this->actingAs($member)
            ->withSession($session)
            ->post(route('workspaces.industry-packs.enable', $workspace))
            ->assertForbidden();

        $this->actingAs($member)
            ->withSession($session)
            ->post(route('workspaces.industry-packs.disable', $workspace))
            ->assertForbidden();

        $this->assertDatabaseHas('industry_pack_installations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'pack_id' => 'commercial.retail',
            'status' => 'active',
            'revision' => 1,
        ]);
        $this->assertSame(
            $eventCount,
            DB::table('industry_pack_installation_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
        );
    }

    public function test_tenant_user_without_workspace_membership_cannot_read_or_manage_a_pack(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $outsider = User::factory()->create([
            'email' => 'pack-outsider@example.com',
        ]);
        $tenant->users()->attach($outsider->getKey(), ['role' => 'member']);

        $session = ['current_tenant_id' => $tenant->getKey()];
        $this->actingAs($outsider)
            ->withSession($session)
            ->get(route('workspaces.industry-packs.index', $workspace))
            ->assertForbidden();

        $this->actingAs($outsider)
            ->withSession($session)
            ->post(route('workspaces.industry-packs.disable', $workspace))
            ->assertForbidden();

        $this->assertDatabaseHas('industry_pack_installations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'pack_id' => 'commercial.retail',
            'status' => 'active',
            'revision' => 1,
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
            'status' => 'active',
        ]);
    }

    public function test_quota_read_only_workspace_hides_industry_pack_write_controls(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();

        $this->mock(EntitlementService::class, function ($mock): void {
            $mock->shouldReceive('snapshotForTenant')
                ->zeroOrMoreTimes()
                ->andReturn(['subscription' => null, 'features' => [], 'writable_business_workspace_ids' => [], 'quotas' => []]);
            $mock->shouldReceive('assertCanWriteBusinessWorkspace')
                ->twice()
                ->andThrow(new AuthorizationException('Workspace is read-only because of plan quota.'));
        });

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-packs.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/industry-packs/index')
                ->where('canManage', false)
                ->where('installation.status', 'active')
            );

        $eventCount = DB::table('industry_pack_installation_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.industry-packs.disable', $workspace))
            ->assertForbidden();

        $this->assertDatabaseHas('industry_pack_installations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'pack_id' => 'commercial.retail',
            'status' => 'active',
        ]);
        $this->assertSame(
            $eventCount,
            DB::table('industry_pack_installation_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
        );
    }

    public function test_workspace_owner_can_update_optional_modules_through_the_management_route(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('workspaces.industry-packs.configure', $workspace), [
                'optional_modules' => [],
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'industry-pack-configured')
            ->assertSessionHasNoErrors();

        app(CurrentTenant::class)->set($tenant);

        $installation = $workspace->industryPackInstallations()->firstOrFail()->refresh();

        $this->assertNotContains('branches', $installation->enabled_modules);
        $this->assertDatabaseHas('industry_pack_installation_events', [
            'installation_id' => $installation->getKey(),
            'event_type' => 'configured',
        ]);
    }

    public function test_workspace_owner_can_update_schema_validated_pack_settings_through_the_management_route(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('workspaces.industry-packs.settings', $workspace), [
                'settings' => [
                    'default_period' => 'quarter',
                    'compare_previous_period' => true,
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'industry-pack-settings-updated')
            ->assertSessionHasNoErrors();

        app(CurrentTenant::class)->set($tenant);

        $installation = $workspace->industryPackInstallations()->firstOrFail()->refresh();

        $this->assertSame('quarter', $installation->settings['default_period']);
        $this->assertTrue($installation->settings['compare_previous_period']);
        $this->assertDatabaseHas('industry_pack_installation_events', [
            'installation_id' => $installation->getKey(),
            'event_type' => 'settings_updated',
        ]);
    }

    public function test_legacy_workspace_without_persisted_profile_uses_business_type_fallback(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();

        $workspace->forceFill(['workspace_profile' => null])->save();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-packs.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('workspace.profileId', 'commercial.retail')
                ->where('pack.id', 'commercial.retail')
                ->where('installation.status', 'active')
            );
    }

    private function addMember($tenant, $workspace, string $suffix): User
    {
        $member = User::factory()->create([
            'email' => $suffix.'@example.com',
        ]);

        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        return $member;
    }

    private function createBusinessWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای بسته صنفی', 'workspace_profile' => 'commercial.retail'],
            ['name' => 'سازمان بسته صنفی', 'business_type' => 'retail'],
        );

        return [$owner, $tenant, $workspace];
    }
}
