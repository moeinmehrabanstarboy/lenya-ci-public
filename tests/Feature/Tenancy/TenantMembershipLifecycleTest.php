<?php

namespace Tests\Feature\Tenancy;

use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ManageTenantMembers;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\RespondToWorkspaceOwnershipTransfer;
use App\Services\Workspaces\TransferWorkspaceOwnership;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class TenantMembershipLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_mysql_rejects_direct_tenant_suspension_while_a_transfer_is_pending(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('MariaDB/MySQL Tenant membership triggers are vendor-specific.');
        }

        [$owner, $tenant, $workspace, $member] = $this->businessScenario();
        app(CurrentTenant::class)->set($tenant);
        $transfer = app(TransferWorkspaceOwnership::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $member,
        );

        try {
            DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $member->getKey())
                ->update(['status' => 'inactive']);
            $this->fail('A pending ownership recipient must be cancelled before direct Tenant suspension.');
        } catch (QueryException) {
            $this->assertDatabaseHas('tenant_user', [
                'tenant_id' => $tenant->getKey(),
                'user_id' => $member->getKey(),
                'status' => 'active',
            ]);
            $this->assertDatabaseHas('workspace_ownership_transfers', [
                'id' => $transfer->getKey(),
                'status' => 'pending',
            ]);
        }

        try {
            DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $member->getKey())
                ->delete();
            $this->fail('A pending ownership recipient membership must not be deleted directly.');
        } catch (QueryException) {
            $this->assertDatabaseHas('tenant_user', [
                'tenant_id' => $tenant->getKey(),
                'user_id' => $member->getKey(),
                'status' => 'active',
            ]);
            $this->assertDatabaseHas('workspace_ownership_transfers', [
                'id' => $transfer->getKey(),
                'status' => 'pending',
            ]);
        }
    }

    public function test_mysql_rejects_direct_tenant_membership_deletion_when_workspace_history_exists(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('MariaDB/MySQL Tenant membership retention triggers are vendor-specific.');
        }

        [$owner, $tenant, $workspaceId, $member] = $this->scenario();

        try {
            DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $member->getKey())
                ->delete();
            $this->fail('Tenant membership with Workspace history must not be physically deleted.');
        } catch (QueryException) {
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
        }
    }

    public function test_mysql_rejects_direct_tenant_owner_role_or_status_mutation(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('MariaDB/MySQL Tenant owner integrity triggers are vendor-specific.');
        }

        [$owner, $tenant, , $member] = $this->scenario();
        $original = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->first();

        $this->assertSame('owner', $original->role);
        $this->assertSame('active', $original->status);

        try {
            DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $member->getKey())
                ->update(['role' => 'owner']);
            $this->fail('A Tenant member must not be promoted to Owner through a direct role update.');
        } catch (QueryException) {
            $this->assertDatabaseHas('tenant_user', [
                'tenant_id' => $tenant->getKey(),
                'user_id' => $member->getKey(),
                'role' => 'member',
                'status' => 'active',
            ]);
        }

        try {
            DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $owner->getKey())
                ->update(['status' => 'inactive']);
            $this->fail('A Tenant owner must not be suspended by a direct membership update.');
        } catch (QueryException) {
            $this->assertDatabaseHas('tenant_user', [
                'tenant_id' => $tenant->getKey(),
                'user_id' => $owner->getKey(),
                'role' => 'owner',
                'status' => 'active',
            ]);
        }

        try {
            DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $owner->getKey())
                ->update(['role' => 'member']);
            $this->fail('A Tenant owner role must not be demoted by a direct membership update.');
        } catch (QueryException) {
            $this->assertDatabaseHas('tenant_user', [
                'tenant_id' => $tenant->getKey(),
                'user_id' => $owner->getKey(),
                'role' => 'owner',
                'status' => 'active',
            ]);
        }
    }

    public function test_mysql_rejects_direct_tenant_owner_membership_insert(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('MariaDB/MySQL Tenant owner insertion triggers are vendor-specific.');
        }

        [$owner, $tenant] = $this->scenario();
        $candidate = User::factory()->create();

        try {
            DB::table('tenant_user')->insert([
                'tenant_id' => $tenant->getKey(),
                'user_id' => $candidate->getKey(),
                'role' => 'owner',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->fail('A Tenant Owner cannot be created through a direct membership insert.');
        } catch (QueryException) {
            $this->assertDatabaseHas('tenant_user', [
                'tenant_id' => $tenant->getKey(),
                'user_id' => $owner->getKey(),
                'role' => 'owner',
                'status' => 'active',
            ]);
            $this->assertDatabaseMissing('tenant_user', [
                'tenant_id' => $tenant->getKey(),
                'user_id' => $candidate->getKey(),
                'role' => 'owner',
            ]);
        }
    }

    public function test_mysql_preserves_tenant_creator_and_personal_owner_identity(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('MariaDB/MySQL Tenant identity triggers are vendor-specific.');
        }

        [$owner, $tenant] = $this->scenario();
        $replacement = User::factory()->create();

        try {
            DB::table('tenants')
                ->where('id', $tenant->getKey())
                ->update(['created_by' => $replacement->getKey()]);
            $this->fail('Tenant creator identity must not be changed directly.');
        } catch (QueryException) {
            $this->assertDatabaseHas('tenants', [
                'id' => $tenant->getKey(),
                'created_by' => $owner->getKey(),
            ]);
        }

        try {
            DB::table('tenants')
                ->where('id', $tenant->getKey())
                ->update(['personal_owner_id' => $replacement->getKey()]);
            $this->fail('Personal Tenant owner identity must not be changed directly.');
        } catch (QueryException) {
            $this->assertDatabaseHas('tenants', [
                'id' => $tenant->getKey(),
                'personal_owner_id' => $owner->getKey(),
            ]);
        }
    }

    public function test_tenant_suspension_cancels_pending_workspace_ownership_transfers(): void
    {
        [$owner, $tenant, $workspace, $member] = $this->businessScenario();

        app(CurrentTenant::class)->set($tenant);
        $transfer = app(TransferWorkspaceOwnership::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $member,
        );

        $changed = app(ManageTenantMembers::class)->updateStatus($owner, $member, 'inactive');

        $this->assertTrue($changed);
        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $member->getKey(),
            'status' => 'inactive',
        ]);
        $this->assertDatabaseHas('workspace_ownership_transfers', [
            'id' => $transfer->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => 'cancelled',
        ]);
        $this->assertNotNull($transfer->fresh()->cancelled_at);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.ownership_transfer.cancelled',
            'subject_id' => $transfer->getKey(),
            'actor_user_id' => $owner->getKey(),
        ]);
    }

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

        $metadata = json_decode((string) $firstAuditEvent->metadata, true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('active', $metadata['status_before']);
        $this->assertSame('inactive', $metadata['status_after']);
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

    public function test_restoring_a_tenant_member_does_not_lock_or_change_workspace_owner_history(): void
    {
        [$owner, $tenant, $workspaceId, $member] = $this->scenario();

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $member->getKey())
            ->update(['status' => 'inactive']);

        app(CurrentTenant::class)->set($tenant);

        $changed = app(ManageTenantMembers::class)->updateStatus($owner, $member, 'active');

        $this->assertTrue($changed);
        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $member->getKey(),
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'user_id' => $member->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
    }

    public function test_tenant_owner_can_suspend_a_workspace_owner_when_another_eligible_owner_remains(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Legacy multi-owner records are not creatable after the MySQL/MariaDB owner-integrity migration.');
        }

        [$owner, $tenant, $workspaceId, $member] = $this->scenario();

        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $member->getKey())
            ->update(['role' => 'owner']);

        app(CurrentTenant::class)->set($tenant);

        $changed = app(ManageTenantMembers::class)->updateStatus($owner, $member, 'inactive');

        $this->assertTrue($changed);
        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $member->getKey(),
            'status' => 'inactive',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'user_id' => $member->getKey(),
            'role' => 'owner',
            'status' => 'active',
        ]);
    }

    public function test_tenant_owner_cannot_suspend_the_last_eligible_owner_of_a_workspace(): void
    {
        [$owner, $tenant, $workspace, $member] = $this->businessScenario();

        app(CurrentTenant::class)->set($tenant);
        $transfer = app(TransferWorkspaceOwnership::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $member,
        );
        app(RespondToWorkspaceOwnershipTransfer::class)->execute(
            $transfer,
            $tenant,
            $member,
            true,
        );

        try {
            app(ManageTenantMembers::class)->updateStatus($owner, $member, 'inactive');
            $this->fail('A Tenant owner must transfer the last Workspace ownership before suspending that member.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('member', $exception->errors());
        }

        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $member->getKey(),
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'owner',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('workspace_ownership_transfers', [
            'id' => $transfer->getKey(),
            'status' => 'accepted',
        ]);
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

    private function businessScenario(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Tenant membership ownership'],
            ['name' => 'Tenant membership ownership org', 'business_type' => 'retail'],
        );

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        return [$owner, $tenant, $workspace, $member];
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
}
