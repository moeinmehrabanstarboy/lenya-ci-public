<?php

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Operations\SharedOperationsService;
use App\Services\Subscriptions\ManageSubscriptionCancellation;
use App\Services\Subscriptions\ChangeSubscriptionPlan;
use App\Models\Plan;
use App\Services\Tenancy\ManageTenantMembers;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Tenancy\SwitchCurrentTenant;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class TenantMembershipLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_owner_can_suspend_and_restore_member_without_changing_workspace_membership_history(): void
    {
        [$owner, $tenant, $workspaceId, $member] = $this->scenario();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('tenant.members.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenancy/members/index')
                ->has('members', 2)
                ->where('members.0.role', 'owner')
                ->where('members.1.email', $member->email));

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
            'workspace_id' => $workspaceId,
            'user_id' => $member->getKey(),
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'actor_user_id' => $owner->getKey(),
            'event_key' => 'tenant.member.status_changed',
            'subject_type' => 'user',
            'subject_id' => $member->getKey(),
        ]);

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
            'workspace_id' => $workspaceId,
            'user_id' => $member->getKey(),
            'status' => 'active',
        ]);
        $this->assertDatabaseCount('audit_events', 2);

        $firstAuditEvent = DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('event_key', 'tenant.member.status_changed')
            ->orderBy('id')
            ->first();

        $this->assertSame([
            'status_before' => 'active',
            'status_after' => 'inactive',
        ], json_decode((string) $firstAuditEvent->metadata, true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_only_an_active_tenant_owner_can_view_or_change_tenant_members(): void
    {
        [$owner, $tenant, , $member] = $this->scenario();
        app(CurrentTenant::class)->set($tenant);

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
    }

    public function test_tenant_owner_cannot_suspend_themselves_or_another_tenant_owner(): void
    {
        [$owner, $tenant, , $member] = $this->scenario();
        $otherOwner = User::factory()->create();

        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $otherOwner->getKey(),
            'role' => 'owner',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(CurrentTenant::class)->set($tenant);

        try {
            app(ManageTenantMembers::class)->updateStatus($owner, $owner, 'inactive');
            $this->fail('Tenant owners must not change their own membership status.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('tenant_user', [
                'tenant_id' => $tenant->getKey(),
                'user_id' => $owner->getKey(),
                'role' => 'owner',
                'status' => 'active',
            ]);
        }

        try {
            app(ManageTenantMembers::class)->updateStatus($owner, $otherOwner, 'inactive');
            $this->fail('A Tenant owner must not suspend another owner.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('member', $exception->errors());
        }

        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $otherOwner->getKey(),
            'role' => 'owner',
            'status' => 'active',
        ]);
    }

    public function test_disabled_member_cannot_be_restored_by_tenant_owner(): void
    {
        [$owner, $tenant, , $member] = $this->scenario();

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $member->getKey())
            ->update(['status' => 'inactive']);
        $member->forceFill(['disabled_at' => now()])->save();

        app(CurrentTenant::class)->set($tenant);

        try {
            app(ManageTenantMembers::class)->updateStatus($owner, $member, 'active');
            $this->fail('Tenant membership restoration must not reactivate a disabled main account.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $member->getKey(),
            'status' => 'inactive',
        ]);
    }

    public function test_suspended_tenant_owner_cannot_open_member_administration(): void
    {
        [$owner, $tenant] = $this->scenario();

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        app(CurrentTenant::class)->set($tenant);

        $this->expectException(AuthorizationException::class);
        app(ManageTenantMembers::class)->members($owner);
    }

    /**
     * @return array{User, \App\Models\Tenant, int, User}
     */

    public function test_disabled_main_account_cannot_manage_tenant_members_through_a_stale_user_model(): void
    {
        [$owner, $tenant] = $this->scenario();

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        app(CurrentTenant::class)->set($tenant);

        $this->expectException(AuthorizationException::class);
        app(ManageTenantMembers::class)->members($owner);
    }

    private function scenario(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspaceId = (int) DB::table('workspaces')
            ->where('tenant_id', $tenant->getKey())
            ->where('type', 'personal')
            ->value('id');
        $member = User::factory()->create();

        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'member',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'user_id' => $member->getKey(),
            'role' => 'member',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$owner, $tenant, $workspaceId, $member];
    }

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



    public function test_tenant_switch_service_rejects_disabled_accounts_and_inactive_memberships(): void
    {
        [$owner, $tenant] = $this->createTenantWithWorkspaceMember();
        $switch = app(SwitchCurrentTenant::class);
        $request = Request::create('/tenant/switch', 'POST');

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        try {
            $switch->execute($owner, (int) $tenant->getKey(), $request);
            $this->fail('A disabled account must not switch Tenant context through a direct service call.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('tenant_user', [
                'tenant_id' => $tenant->getKey(),
                'user_id' => $owner->getKey(),
                'status' => 'active',
            ]);
        }

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => null]);
        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        try {
            $switch->execute($owner, (int) $tenant->getKey(), $request);
            $this->fail('An inactive Tenant membership must not switch Tenant context through a direct service call.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('tenant_user', [
                'tenant_id' => $tenant->getKey(),
                'user_id' => $owner->getKey(),
                'status' => 'inactive',
            ]);
        }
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

}
