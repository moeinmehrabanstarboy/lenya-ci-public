<?php

namespace Tests\Feature\Workspaces;

use App\Models\Plan;
use App\Models\User;
use App\Services\Invitations\AcceptWorkspaceInvitation;
use App\Services\Invitations\CreateWorkspaceInvitation;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\ManageBranchMembers;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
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

    public function test_workspace_member_limit_prevents_creating_another_invitation(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace, $existingMember] = $this->createBusinessWorkspaceWithMember();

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

        $this->expectException(ValidationException::class);

        app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'over-limit@example.com',
            'member',
        );
    }

    public function test_invitation_acceptance_rechecks_member_limit_after_pending_invitation_was_created(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspaceWithMember();

        $businessPlan = Plan::query()->where('code', 'business')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $businessPlan->getKey()]);

        $invitee = User::factory()->create(['email' => 'last-seat@example.com']);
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

        try {
            app(AcceptWorkspaceInvitation::class)->execute($token, $invitee);
            $this->fail('An invitation must not exceed the active plan member limit.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('plan', $exception->errors());
        }

        $this->assertDatabaseHas('workspace_invitations', [
            'id' => $created['invitation']->getKey(),
            'accepted_at' => null,
            'revoked_at' => null,
        ]);
        $this->assertDatabaseMissing('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $invitee->getKey(),
            'status' => 'active',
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
}
