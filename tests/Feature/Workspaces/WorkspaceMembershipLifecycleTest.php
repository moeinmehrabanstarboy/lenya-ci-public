<?php

namespace Tests\Feature\Workspaces;

use App\Models\Plan;
use App\Models\User;
use App\Services\Workspaces\LeaveWorkspace;
use App\Services\Invitations\AcceptWorkspaceInvitation;
use App\Services\Invitations\CreateWorkspaceInvitation;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\ManageBranchMembers;
use App\Services\Workspaces\ManageWorkspaceMembers;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WorkspaceMembershipLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_leave_workspace_without_losing_tenant_membership(): void
    {
        [$owner, $tenant, $workspace, $member] = $this->createBusinessWorkspaceWithMember();

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.leave', $workspace))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'status' => 'inactive',
        ]);
        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $member->getKey(),
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.member.removed',
            'subject_id' => $member->getKey(),
            'actor_user_id' => $member->getKey(),
        ]);
    }

    public function test_leaving_workspace_deactivates_branch_membership_without_deleting_history(): void
    {
        [$owner, $tenant, $workspace, $member] = $this->createBusinessWorkspaceWithMember();
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه خروج کارمند',
            'code' => 'LEAVE-BRANCH',
            'is_main' => true,
            'status' => 'active',
        ]);

        app(ManageBranchMembers::class)->add(
            $branch,
            $owner,
            (int) $member->getKey(),
            'employee',
        );

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.leave', $workspace))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('branch_memberships', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $member->getKey(),
            'status' => 'inactive',
            'is_default' => false,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'event_key' => 'workspace.branch.member.workspace_access_revoked',
            'subject_id' => $member->getKey(),
        ]);
    }

    public function test_reinvited_member_is_reactivated_without_restoring_old_branch_access(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace, $member] = $this->createBusinessWorkspaceWithMember();
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه عضویت مجدد',
            'code' => 'REJOIN-BRANCH',
            'is_main' => true,
            'status' => 'active',
        ]);

        app(ManageBranchMembers::class)->add(
            $branch,
            $owner,
            (int) $member->getKey(),
            'employee',
        );

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.leave', $workspace))
            ->assertRedirect(route('dashboard'));

        app(CurrentTenant::class)->set($tenant);

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $member->email,
            'manager',
        );
        $token = basename(parse_url($created['acceptanceUrl'], PHP_URL_PATH));

        app(AcceptWorkspaceInvitation::class)->execute($token, $member);

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('branch_memberships', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $member->getKey(),
            'status' => 'inactive',
            'is_default' => false,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'event_key' => 'workspace.member.reactivated',
            'subject_id' => $member->getKey(),
        ]);
    }

    public function test_workspace_owner_cannot_leave_until_ownership_is_transferred(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspaceWithMember();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->from(route('workspaces.members.index', $workspace))
            ->post(route('workspaces.leave', $workspace))
            ->assertRedirect(route('workspaces.members.index', $workspace))
            ->assertSessionHasErrors('member');

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
        ]);
    }

    public function test_non_member_cannot_leave_another_users_workspace(): void
    {
        [, $tenant, $workspace] = $this->createBusinessWorkspaceWithMember();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.leave', $workspace))
            ->assertNotFound();
    }

    public function test_admin_cannot_revoke_and_resend_an_admin_invitation(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace, $admin] = $this->createBusinessWorkspaceWithAdmin();

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'privileged-invite@example.com',
            'admin',
        );

        $this->actingAs($admin)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.invitations.resend', [$workspace, $created['invitation']]))
            ->assertForbidden();

        // The request middleware clears tenant context after the response.
        app(CurrentTenant::class)->set($tenant);

        $this->assertNull($created['invitation']->fresh()->revoked_at);
        $this->assertSame(
            1,
            \App\Models\WorkspaceInvitation::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('email', 'privileged-invite@example.com')
                ->count(),
        );
    }

    public function test_admin_cannot_invite_a_member_with_a_custom_role_exceeding_own_grants(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace, $admin] = $this->createBusinessWorkspaceWithAdmin();
        app(CurrentTenant::class)->set($tenant);

        $roleKey = (string) \Illuminate\Support\Str::uuid();
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $roleKey,
            'name' => 'Legacy elevated invitation role',
            'permissions' => json_encode([
                'workspace.view',
                'members.manage',
                'subscription.manage',
            ], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $realPermissions = new WorkspacePermission;
        $permissionResolver = \Mockery::mock(WorkspacePermission::class)->makePartial();
        $permissionResolver->shouldReceive('permissionsFromLockedCustomRole')
            ->andReturn(['workspace.view', 'members.manage', 'subscription.manage']);
        $permissionResolver->shouldReceive('permissionsFor')
            ->andReturnUsing(function (?string $role, ?int $workspaceId = null, ?int $tenantId = null) use (
                $roleKey,
                $realPermissions,
            ): array {
                if ($role === 'admin') {
                    return ['workspace.view', 'members.manage'];
                }

                if ($role === $roleKey) {
                    return ['workspace.view', 'members.manage', 'subscription.manage'];
                }

                return $realPermissions->permissionsFor($role, $workspaceId, $tenantId);
            });
        $this->app->instance(WorkspacePermission::class, $permissionResolver);

        try {
            app(CreateWorkspaceInvitation::class)->execute(
                $workspace,
                $tenant,
                $admin,
                'elevated-invite@example.com',
                $roleKey,
            );
            $this->fail('A Workspace administrator must not invite someone with a role above their own grants.');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            // Elevated custom-role invitations must fail before a token or row is created.
        }

        $this->assertDatabaseMissing('workspace_invitations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'email' => 'elevated-invite@example.com',
        ]);
    }

    public function test_pending_invitation_can_be_resent_with_a_new_hashed_token(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspaceWithMember();

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'resend@example.com',
            'manager',
        );

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.invitations.resend', [$workspace, $created['invitation']]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        // Restore tenant context for the tenant-scoped invitation assertions.
        app(CurrentTenant::class)->set($tenant);

        $this->assertNotNull($created['invitation']->fresh()->revoked_at);

        $replacement = \App\Models\WorkspaceInvitation::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('email', 'resend@example.com')
            ->whereNull('revoked_at')
            ->whereNull('accepted_at')
            ->firstOrFail();

        $this->assertNotSame($created['invitation']->token_hash, $replacement->token_hash);
        Notification::assertSentOnDemand(\App\Notifications\WorkspaceInvitationNotification::class);
    }

    public function test_workspace_members_without_a_configured_limit_can_receive_invitations(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspaceWithMember();

        $businessPlan = Plan::query()->where('code', 'business')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $businessPlan->getKey()]);

        for ($index = 1; $index <= 3; $index++) {
            $member = User::factory()->create();
            $tenant->users()->attach($member->getKey(), ['role' => 'member']);
            $workspace->users()->attach($member->getKey(), [
                'tenant_id' => $tenant->getKey(),
                'role' => 'member',
                'status' => 'active',
            ]);
        }

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'additional-member@example.com',
            'member',
        );

        $this->assertDatabaseHas('workspace_invitations', [
            'id' => $created['invitation']->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'email' => 'additional-member@example.com',
            'role' => 'member',
        ]);
    }

    public function test_invitation_acceptance_is_not_blocked_when_no_member_quota_is_configured(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspaceWithMember();

        $businessPlan = Plan::query()->where('code', 'business')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $businessPlan->getKey()]);

        $invitee = User::factory()->create(['email' => 'additional-member@example.com']);
        $created = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $invitee->email,
            'member',
        );

        for ($index = 1; $index <= 3; $index++) {
            $member = User::factory()->create();
            $tenant->users()->attach($member->getKey(), ['role' => 'member']);
            $workspace->users()->attach($member->getKey(), [
                'tenant_id' => $tenant->getKey(),
                'role' => 'member',
                'status' => 'active',
            ]);
        }

        $token = basename(parse_url($created['acceptanceUrl'], PHP_URL_PATH));
        $accepted = app(AcceptWorkspaceInvitation::class)->execute($token, $invitee);

        $this->assertNotNull($accepted->fresh()->accepted_at);
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $invitee->getKey(),
            'status' => 'active',
            'role' => 'member',
        ]);
    }


    public function test_disabled_main_account_cannot_be_added_or_reactivated_in_a_workspace(): void
    {
        [$owner, $tenant, $workspace, $member] = $this->createBusinessWorkspaceWithMember();

        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $member->getKey())
            ->update(['status' => 'inactive']);

        $member->forceFill(['disabled_at' => now()])->save();
        $service = app(ManageWorkspaceMembers::class);

        try {
            $service->add($workspace, $tenant, $owner, $member->email, 'member');
            $this->fail('A disabled main account must not be reactivated by Workspace member management.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('email', $exception->errors());
        }

        try {
            $service->update($workspace, $tenant, $owner, $member, 'manager', 'active');
            $this->fail('A disabled main account must not regain Workspace access or additional permissions.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'member',
            'status' => 'inactive',
        ]);
    }


    private function createBusinessWorkspaceWithAdmin(): array
    {
        [$owner, $tenant, $workspace, $member] = $this->createBusinessWorkspaceWithMember();

        $admin = User::factory()->create(['email' => 'workspace-admin@example.com']);
        $tenant->users()->attach($admin->getKey(), ['role' => 'member']);
        $workspace->users()->attach($admin->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'admin',
            'status' => 'active',
        ]);

        return [$owner, $tenant, $workspace, $admin];
    }

    private function createBusinessWorkspaceWithMember(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای چرخه عضویت'],
            [
                'name' => 'سازمان چرخه عضویت',
                'business_type' => 'retail',
            ],
        );

        $member = User::factory()->create(['email' => 'workspace-member@example.com']);
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        return [$owner, $tenant, $workspace, $member];
    }

    public function test_disabled_account_cannot_leave_workspace_through_direct_service_invocation(): void
    {
        [$owner, $tenant, $workspace, $member] = $this->createBusinessWorkspaceWithMember();
        $member->forceFill(['disabled_at' => now()])->save();

        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(LeaveWorkspace::class)->execute($workspace, $tenant, $member);
    }


    public function test_suspended_tenant_member_cannot_leave_workspace_through_direct_service_invocation(): void
    {
        [$owner, $tenant, $workspace, $member] = $this->createBusinessWorkspaceWithMember();
        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $member->getKey())
            ->update(['status' => 'inactive']);

        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(LeaveWorkspace::class)->execute($workspace, $tenant, $member);
    }


    public function test_suspended_tenant_member_cannot_be_reactivated_from_workspace_member_management(): void
    {
        [$owner, $tenant, $workspace, $member] = $this->createBusinessWorkspaceWithMember();

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $member->getKey())
            ->update(['status' => 'inactive']);
        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $member->getKey())
            ->update(['status' => 'inactive']);

        try {
            app(ManageWorkspaceMembers::class)->update(
                $workspace,
                $tenant,
                $owner,
                $member,
                'manager',
                'active',
            );
            $this->fail('Workspace membership management must not reactivate a suspended Tenant member.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $member->getKey(),
            'status' => 'inactive',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'status' => 'inactive',
        ]);
    }


}
