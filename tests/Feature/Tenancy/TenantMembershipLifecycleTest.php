<?php

namespace Tests\Feature\Tenancy;

use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TenantMembershipLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_owner_can_suspend_member_without_mutating_workspace_membership_history(): void
    {
        [$owner, $tenant, $workspace, $member] = $this->createTenantWithWorkspaceMember();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('tenant.members.status', $member), [
                'status' => 'inactive',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $member->getKey(),
            'status' => 'inactive',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $tenant->personalWorkspace()->value('id'),
            'actor_user_id' => $owner->getKey(),
            'event_key' => 'tenant.member.status_changed',
            'subject_type' => 'user',
            'subject_id' => $member->getKey(),
        ]);

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->where('tenancy.currentTenant', null)
                ->where('tenancy.workspaces', []),
            );
    }

    public function test_tenant_owner_can_reactivate_member_without_rewriting_workspace_status(): void
    {
        [$owner, $tenant, $workspace, $member] = $this->createTenantWithWorkspaceMember();

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $member->getKey())
            ->update(['status' => 'inactive']);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('tenant.members.status', $member), [
                'status' => 'active',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $member->getKey(),
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $tenant->personalWorkspace()->value('id'),
            'actor_user_id' => $owner->getKey(),
            'event_key' => 'tenant.member.status_changed',
            'subject_id' => $member->getKey(),
        ]);
    }

    public function test_only_active_tenant_owner_can_view_and_manage_tenant_members(): void
    {
        [$owner, $tenant, $workspace, $member] = $this->createTenantWithWorkspaceMember();

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('tenant.members.index'))
            ->assertForbidden();

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('tenant.members.status', $owner), [
                'status' => 'inactive',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
            'status' => 'active',
        ]);
    }

    public function test_tenant_owner_cannot_suspend_themselves_or_another_tenant_owner(): void
    {
        [$owner, $tenant, $workspace, $member] = $this->createTenantWithWorkspaceMember();
        $otherOwner = User::factory()->create();

        $tenant->users()->attach($otherOwner->getKey(), [
            'role' => 'owner',
            'status' => 'active',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('tenant.members.status', $owner), [
                'status' => 'inactive',
            ])
            ->assertForbidden();

        $this->patch(route('tenant.members.status', $otherOwner), [
            'status' => 'inactive',
        ])
            ->assertSessionHasErrors('member');

        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $otherOwner->getKey(),
            'role' => 'owner',
            'status' => 'active',
        ]);
    }

    public function test_suspended_tenant_member_with_disabled_main_account_cannot_be_reactivated(): void
    {
        [$owner, $tenant, $workspace, $member] = $this->createTenantWithWorkspaceMember();

        $member->forceFill(['disabled_at' => now()])->save();
        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $member->getKey())
            ->update(['status' => 'inactive']);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->from(route('tenant.members.index'))
            ->patch(route('tenant.members.status', $member), [
                'status' => 'active',
            ])
            ->assertRedirect(route('tenant.members.index'))
            ->assertSessionHasErrors('status');

        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $member->getKey(),
            'status' => 'inactive',
        ]);
    }

    /**
     * @return array{0: User, 1: \App\Models\Tenant, 2: \App\Models\Workspace, 3: User}
     */
    private function createTenantWithWorkspaceMember(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای اعضای حساب'],
            ['name' => 'سازمان اعضای حساب', 'business_type' => 'retail'],
        );

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        return [$owner, $tenant, $workspace, $member];
    }
}
