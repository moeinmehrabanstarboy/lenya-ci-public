<?php

namespace Tests\Feature\Tenancy;

use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Subscriptions\ChangeSubscriptionPlan;
use App\Services\Subscriptions\ManageSubscriptionCancellation;
use App\Services\Operations\SharedOperationsService;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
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


    public function test_tenant_membership_reactivation_rechecks_the_latest_account_state_under_lock(): void
    {
        [$owner, $tenant, $workspace, $member] = $this->createTenantWithWorkspaceMember();
        $staleMember = User::query()->findOrFail($member->getKey());

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $member->getKey())
            ->update(['status' => 'inactive']);

        DB::table('users')
            ->where('id', $member->getKey())
            ->update(['disabled_at' => now()]);

        app(CurrentTenant::class)->set($tenant);

        try {
            app(\App\Services\Tenancy\ManageTenantMembers::class)->updateStatus(
                $owner,
                $staleMember,
                'active',
            );
            $this->fail('A stale User instance must not bypass a newer account-disable state.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $member->getKey(),
            'status' => 'inactive',
        ]);
        $this->assertNotNull(
            DB::table('users')->where('id', $member->getKey())->value('disabled_at'),
        );
    }

    /**
     * @return array{0: User, 1: \App\Models\Tenant, 2: \App\Models\Workspace, 3: User}
     */

    public function test_stale_disabled_tenant_owner_cannot_change_subscription_plan_or_cancellation(): void
    {
        [$owner, $tenant] = $this->createTenantWithWorkspaceMember();
        $staleOwner = User::query()->findOrFail($owner->getKey());

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        app(CurrentTenant::class)->set($tenant);
        $targetPlan = Plan::query()->where('code', 'business')->firstOrFail();

        try {
            app(ChangeSubscriptionPlan::class)->execute(
                $tenant,
                (int) $targetPlan->getKey(),
                $staleOwner,
            );
            $this->fail('A stale disabled Tenant owner must not change the subscription plan.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('tenant_user', [
                'tenant_id' => $tenant->getKey(),
                'user_id' => $owner->getKey(),
                'role' => 'owner',
                'status' => 'active',
            ]);
        }

        try {
            app(ManageSubscriptionCancellation::class)->schedule($tenant, $staleOwner);
            $this->fail('A stale disabled Tenant owner must not change subscription cancellation.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('subscriptions', [
                'tenant_id' => $tenant->getKey(),
                'cancel_at_period_end' => false,
            ]);
        }
    }

    public function test_stale_disabled_tenant_owner_cannot_suspend_members(): void
    {
        [$owner, $tenant, $workspace, $member] = $this->createTenantWithWorkspaceMember();
        $staleOwner = User::query()->findOrFail($owner->getKey());

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        app(CurrentTenant::class)->set($tenant);

        $this->expectException(AuthorizationException::class);
        app(\App\Services\Tenancy\ManageTenantMembers::class)->updateStatus(
            $staleOwner,
            $member,
            'inactive',
        );
    }

    public function test_stale_disabled_tenant_owner_cannot_use_personal_finance_entitlements(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspace = $tenant->personalWorkspace()->firstOrFail();
        $staleOwner = User::query()->findOrFail($owner->getKey());

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        $this->expectException(AuthorizationException::class);
        app(\App\Services\Subscriptions\EntitlementService::class)->assertCanUsePersonalFinance(
            $tenant,
            $workspace,
            $staleOwner,
        );
    }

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

    public function test_suspended_tenant_membership_blocks_workspace_operations_even_when_workspace_membership_remains_active(): void
    {
        [$owner, $tenant, $workspace, $member] = $this->createTenantWithWorkspaceMember();
        app(CurrentTenant::class)->set($tenant);

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $member->getKey())
            ->update(['status' => 'inactive']);

        try {
            app(SharedOperationsService::class)->storeParty(
                (int) $workspace->getKey(),
                $member,
                ['name' => 'Blocked after tenant suspension', 'type' => 'customer'],
            );
            $this->fail('A suspended Tenant member must not use Workspace operations even while the Workspace pivot remains active.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('operations_parties', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'name' => 'Blocked after tenant suspension',
            ]);
        }
    }

    public function test_suspended_tenant_owner_cannot_change_the_subscription_plan(): void
    {
        [$owner, $tenant] = $this->createTenantWithWorkspaceMember();
        app(CurrentTenant::class)->set($tenant);

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        $targetPlan = Plan::query()->where('code', 'business')->firstOrFail();

        $this->expectException(AuthorizationException::class);
        app(ChangeSubscriptionPlan::class)->execute(
            $tenant,
            (int) $targetPlan->getKey(),
            $owner,
        );
    }

    public function test_suspended_tenant_owner_cannot_manage_subscription_cancellation(): void
    {
        [$owner, $tenant] = $this->createTenantWithWorkspaceMember();
        app(CurrentTenant::class)->set($tenant);

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        $this->expectException(AuthorizationException::class);
        app(ManageSubscriptionCancellation::class)->schedule($tenant, $owner);
    }


}
