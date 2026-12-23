<?php

namespace Tests\Feature\Invitations;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Notifications\WorkspaceInvitationNotification;
use App\Services\Invitations\AcceptWorkspaceInvitation;
use App\Services\Invitations\CreateWorkspaceInvitation;
use App\Services\Invitations\DeclineWorkspaceInvitation;
use App\Services\Invitations\RevokeWorkspaceInvitation;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Support\Tenancy\CurrentTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use Inertia\Testing\AssertableInertia as Assert;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WorkspaceInvitationTest extends TestCase
{
    use RefreshDatabase;

    public function test_invitation_stores_only_a_hash_and_can_be_accepted_by_matching_email(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createWorkspace();

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'New.Member@example.com',
            'manager',
        );

        $token = basename(parse_url($created['acceptanceUrl'], PHP_URL_PATH));

        $this->assertSame(64, strlen($token));
        $this->assertSame(hash('sha256', $token), $created['invitation']->token_hash);
        $this->assertNotSame($token, $created['invitation']->token_hash);
        $this->assertSame('new.member@example.com', $created['invitation']->email);
        $this->assertTrue($created['invitation']->expires_at->isFuture());

        Notification::assertSentOnDemand(WorkspaceInvitationNotification::class);

        $invitee = User::factory()->create(['email' => 'new.member@example.com']);
        app(AcceptWorkspaceInvitation::class)->execute($token, $invitee);

        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->id,
            'user_id' => $invitee->id,
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'user_id' => $invitee->id,
            'role' => 'manager',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('workspace_invitations', [
            'id' => $created['invitation']->id,
            'accepted_by' => $invitee->id,
        ]);

        $this->expectException(ValidationException::class);
        app(AcceptWorkspaceInvitation::class)->execute($token, $invitee);
    }

    public function test_invitation_queries_are_tenant_scoped_while_valid_token_acceptance_can_cross_context(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createWorkspace();

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'cross.context@example.com',
            'manager',
        );
        $token = basename(parse_url($created['acceptanceUrl'], PHP_URL_PATH));

        $invitee = User::factory()->create([
            'email' => 'cross.context@example.com',
        ]);
        $personalTenant = app(ProvisionPersonalTenant::class)->execute($invitee);
        app(CurrentTenant::class)->set($personalTenant);

        $this->assertNull(WorkspaceInvitation::query()->find($created['invitation']->getKey()));
        $this->assertNotNull(WorkspaceInvitation::withoutGlobalScopes()->find($created['invitation']->getKey()));

        $accepted = app(AcceptWorkspaceInvitation::class)->execute($token, $invitee);

        $this->assertSame((int) $tenant->getKey(), (int) $accepted->tenant_id);
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $invitee->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);
    }

    public function test_accepting_an_invitation_switches_tenant_and_rotates_the_session(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createWorkspace();

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'new.member@example.com',
            'manager',
        );
        $token = basename(parse_url($created['acceptanceUrl'], PHP_URL_PATH));

        $invitee = User::factory()->create([
            'email' => 'new.member@example.com',
        ]);
        $inviteeTenant = app(ProvisionPersonalTenant::class)->execute($invitee);

        $this->actingAs($invitee)
            ->withSession(['current_tenant_id' => $inviteeTenant->getKey()]);

        $originalSessionId = session()->getId();

        $this->post(route('invitations.accept', ['token' => $token]))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('current_tenant_id', $tenant->getKey())
            ->assertSessionHasNoErrors();

        $this->assertNotSame($originalSessionId, session()->getId());
        $this->assertNull(app(CurrentTenant::class)->id());

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $invitee->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'actor_user_id' => $invitee->getKey(),
            'event_key' => 'workspace.invitation.accepted',
            'subject_id' => $created['invitation']->getKey(),
        ]);
    }

    public function test_inertia_workspace_summaries_only_include_active_workspace_memberships(): void
    {
        Notification::fake();
        [$owner, $tenant, $invitedWorkspace] = $this->createWorkspace();

        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری محرمانه دیگر'],
            [
                'name' => 'سازمان محرمانه دیگر',
                'business_type' => 'retail',
            ],
        );

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $invitedWorkspace,
            $tenant,
            $owner,
            'scoped.member@example.com',
            'manager',
        );
        $token = basename(parse_url($created['acceptanceUrl'], PHP_URL_PATH));

        $invitee = User::factory()->create([
            'email' => 'scoped.member@example.com',
        ]);
        $inviteeTenant = app(ProvisionPersonalTenant::class)->execute($invitee);

        $this->actingAs($invitee)
            ->withSession(['current_tenant_id' => $inviteeTenant->getKey()])
            ->post(route('invitations.accept', ['token' => $token]))
            ->assertRedirect(route('dashboard'));

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenancy.currentTenant.id', $tenant->getKey())
                ->where('tenancy.subscription.businessWorkspace.canCreate', false)
                ->where('tenancy.workspaces', function ($workspaces) use ($invitedWorkspace, $otherWorkspace): bool {
                    $ids = collect($workspaces)->pluck('id')->all();

                    return $ids === [$invitedWorkspace->getKey()]
                        && ! in_array($otherWorkspace->getKey(), $ids, true);
                }),
            );
    }

    public function test_invitation_does_not_disclose_workspace_details_to_another_email_account(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createWorkspace();

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'intended@example.com',
            'manager',
        );
        $token = basename(parse_url($created['acceptanceUrl'], PHP_URL_PATH));

        $otherUser = User::factory()->create([
            'email' => 'different.account@example.com',
        ]);

        $this->actingAs($otherUser)
            ->get(route('invitations.show', ['token' => $token]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('emailMatches', false)
                ->where('invitation.workspaceName', 'فضای کاری دعوتی')
                ->where('invitation.tenantName', 'فضای حساب دعوتی')
                ->where('invitation.inviterName', 'مدیر فضای کاری')
                ->where('invitation.email', '***')
                ->where('invitation.role', 'manager'),
            );
    }

    public function test_invitation_cannot_be_accepted_by_another_email(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createWorkspace();

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'intended@example.com',
            'member',
        );
        $token = basename(parse_url($created['acceptanceUrl'], PHP_URL_PATH));
        $otherUser = User::factory()->create(['email' => 'other@example.com']);

        try {
            app(AcceptWorkspaceInvitation::class)->execute($token, $otherUser);
            $this->fail('A different email address must not accept this invitation.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('tenant_user', [
                'tenant_id' => $tenant->id,
                'user_id' => $otherUser->id,
            ]);
        }
    }

    public function test_expired_and_revoked_invitations_cannot_be_accepted(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createWorkspace();

        $expired = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'expired@example.com',
            'member',
        );
        $expired['invitation']->forceFill(['expires_at' => now()->subMinute()])->save();

        $expiredUser = User::factory()->create(['email' => 'expired@example.com']);
        $expiredToken = basename(parse_url($expired['acceptanceUrl'], PHP_URL_PATH));

        try {
            app(AcceptWorkspaceInvitation::class)->execute($expiredToken, $expiredUser);
            $this->fail('An expired invitation must not be accepted.');
        } catch (ValidationException) {
            $this->assertDatabaseMissing('workspace_user', [
                'tenant_id' => $tenant->id,
                'workspace_id' => $workspace->id,
                'user_id' => $expiredUser->id,
            ]);
        }

        $revoked = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'revoked@example.com',
            'member',
        );
        app(RevokeWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $revoked['invitation'],
        );

        $revokedUser = User::factory()->create(['email' => 'revoked@example.com']);
        $revokedToken = basename(parse_url($revoked['acceptanceUrl'], PHP_URL_PATH));

        $this->expectException(ValidationException::class);
        app(AcceptWorkspaceInvitation::class)->execute($revokedToken, $revokedUser);
    }

    public function test_read_only_workspace_cannot_revoke_an_invitation(): void
    {
        Notification::fake();
        [$owner, $tenant, $firstWorkspace] = $this->createWorkspace();

        $readOnlyWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری فقط خواندنی'],
            ['name' => 'سازمان فقط خواندنی', 'business_type' => 'retail'],
        );

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $readOnlyWorkspace,
            $tenant,
            $owner,
            'read.only.invitee@example.com',
            'member',
        );

        $businessPlan = Plan::query()->where('code', 'business')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $businessPlan->getKey(),
        ]);

        try {
            app(RevokeWorkspaceInvitation::class)->execute(
                $readOnlyWorkspace,
                $tenant,
                $owner,
                $created['invitation'],
            );

            $this->fail('A read-only workspace must not allow invitation mutations.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('workspace_invitations', [
                'id' => $created['invitation']->getKey(),
                'revoked_at' => null,
            ]);
        }
    }

    public function test_only_workspace_owner_can_send_an_invitation(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $member = User::factory()->create();
        $tenant->users()->attach($member->id, ['role' => 'member']);

        $this->expectException(AuthorizationException::class);
        app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $member,
            'guest@example.com',
            'member',
        );
    }

    public function test_invitation_creation_locks_and_rejects_an_inactive_tenant_member(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $invitee = User::factory()->create([
            'email' => 'suspended.tenant.invitee@example.com',
        ]);
        $tenant->users()->attach($invitee->getKey(), ['role' => 'member']);
        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $invitee->getKey())
            ->update(['status' => 'inactive']);

        try {
            app(CreateWorkspaceInvitation::class)->execute(
                $workspace,
                $tenant,
                $owner,
                'suspended.tenant.invitee@example.com',
                'member',
            );
            $this->fail('An account with inactive Tenant membership must not receive a Workspace invitation.');
        } catch (ValidationException) {
            $this->assertDatabaseMissing('workspace_invitations', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'email' => 'suspended.tenant.invitee@example.com',
            ]);
        }
    }

    public function test_disabled_accounts_cannot_be_invited_or_accept_existing_invitations(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createWorkspace();

        $disabledForInvite = User::factory()->create([
            'email' => 'disabled.invite@example.com',
        ]);
        $disabledForInvite->forceFill(['disabled_at' => now()])->save();

        try {
            app(CreateWorkspaceInvitation::class)->execute(
                $workspace,
                $tenant,
                $owner,
                'disabled.invite@example.com',
                'member',
            );
            $this->fail('Disabled accounts must not receive new Workspace invitations.');
        } catch (ValidationException) {
            $this->assertDatabaseMissing('workspace_invitations', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'email' => 'disabled.invite@example.com',
            ]);
        }

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'disabled.accept@example.com',
            'member',
        );
        $disabledForAcceptance = User::factory()->create([
            'email' => 'disabled.accept@example.com',
        ]);
        $disabledForAcceptance->forceFill(['disabled_at' => now()])->save();
        $token = basename(parse_url($created['acceptanceUrl'], PHP_URL_PATH));

        try {
            app(AcceptWorkspaceInvitation::class)->execute($token, $disabledForAcceptance);
            $this->fail('Disabled accounts must not accept Workspace invitations.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $disabledForAcceptance->getKey(),
            ]);
            $this->assertDatabaseHas('workspace_invitations', [
                'id' => $created['invitation']->getKey(),
                'accepted_at' => null,
                'revoked_at' => null,
            ]);
        }
    }

    public function test_acceptance_rechecks_the_locked_accounts_current_email(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createWorkspace();

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'current.invitee@example.com',
            'member',
        );
        $token = basename(parse_url($created['acceptanceUrl'], PHP_URL_PATH));

        $staleInvitee = User::factory()->create([
            'email' => 'current.invitee@example.com',
        ]);
        DB::table('users')
            ->where('id', $staleInvitee->getKey())
            ->update(['email' => 'changed.after.invitation@example.com']);

        try {
            app(AcceptWorkspaceInvitation::class)->execute($token, $staleInvitee);
            $this->fail('Acceptance must compare the invitation to the locked account email.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('workspace_invitations', [
                'id' => $created['invitation']->getKey(),
                'accepted_at' => null,
            ]);
            $this->assertDatabaseMissing('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $staleInvitee->getKey(),
            ]);
            $this->assertDatabaseMissing('tenant_user', [
                'tenant_id' => $tenant->getKey(),
                'user_id' => $staleInvitee->getKey(),
            ]);
        }
    }

    public function test_decline_rechecks_the_locked_accounts_current_email(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createWorkspace();

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'decline.invitee@example.com',
            'member',
        );
        $token = basename(parse_url($created['acceptanceUrl'], PHP_URL_PATH));

        $staleInvitee = User::factory()->create([
            'email' => 'decline.invitee@example.com',
        ]);
        DB::table('users')
            ->where('id', $staleInvitee->getKey())
            ->update(['email' => 'new.address@example.com']);

        try {
            app(DeclineWorkspaceInvitation::class)->execute($token, $staleInvitee);
            $this->fail('Decline must compare the invitation to the locked account email.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('workspace_invitations', [
                'id' => $created['invitation']->getKey(),
                'declined_at' => null,
            ]);
        }
    }

    public function test_invitation_cannot_reactivate_an_inactive_tenant_membership(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createWorkspace();

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'inactive.tenant@example.com',
            'member',
        );
        $invitee = User::factory()->create(['email' => 'inactive.tenant@example.com']);
        $tenant->users()->attach($invitee->getKey(), ['role' => 'member']);
        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $invitee->getKey())
            ->update(['status' => 'inactive']);

        $token = basename(parse_url($created['acceptanceUrl'], PHP_URL_PATH));

        $this->expectException(ValidationException::class);
        app(AcceptWorkspaceInvitation::class)->execute($token, $invitee);
    }

    public function test_duplicate_pending_invitation_is_rejected(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createWorkspace();

        app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'duplicate@example.com',
            'member',
        );

        $this->expectException(ValidationException::class);
        app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'DUPLICATE@example.com',
            'manager',
        );
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function createWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->id,
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای آزمایشی'],
            [
                'name' => 'سازمان آزمایشی',
                'business_type' => 'retail',
            ],
        );

        return [$owner, $tenant, $workspace];
    }

    public function test_owner_role_cannot_be_invited_or_granted_by_a_legacy_invitation(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createWorkspace();

        try {
            app(CreateWorkspaceInvitation::class)->execute(
                $workspace,
                $tenant,
                $owner,
                'owner-via-invitation@example.test',
                'owner',
            );
            $this->fail('An invitation must not grant Workspace ownership.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('role', $exception->errors());
        }

        $invitee = User::factory()->create([
            'email' => 'legacy-owner-invitation@example.test',
        ]);
        $token = 'legacy-owner-invitation-token';

        // Simulate a pre-existing or tampered invitation. Acceptance must revalidate
        // the role rather than trusting the role stored when the invitation was made.
        try {
            $invitationId = DB::table('workspace_invitations')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'email' => $invitee->email,
                'role' => 'owner',
                'token_hash' => hash('sha256', $token),
                'invited_by' => $owner->getKey(),
                'expires_at' => now()->addDay(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException) {
            $this->assertDatabaseMissing('workspace_invitations', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'email' => $invitee->email,
            ]);

            return;
        }

        try {
            app(AcceptWorkspaceInvitation::class)->execute($token, $invitee);
            $this->fail('A legacy invitation must not bypass ownership-transfer approval.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('invitation', $exception->errors());
        }

        $this->assertDatabaseHas('workspace_invitations', [
            'id' => $invitationId,
            'accepted_at' => null,
            'revoked_at' => null,
        ]);
        $this->assertDatabaseMissing('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $invitee->getKey(),
        ]);
    }



    public function test_mysql_rejects_owner_role_workspace_invitations_at_database_layer(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('MariaDB/MySQL invitation role triggers are vendor-specific.');
        }

        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $now = now();

        try {
            DB::table('workspace_invitations')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'email' => 'owner-trigger-insert@example.test',
                'role' => 'owner',
                'token_hash' => hash('sha256', 'owner-trigger-insert-token'),
                'expires_at' => $now->copy()->addDay(),
                'invited_by' => $owner->getKey(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->fail('The database must reject invitations that grant Workspace ownership.');
        } catch (QueryException) {
            $this->assertDatabaseMissing('workspace_invitations', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'email' => 'owner-trigger-insert@example.test',
            ]);
        }

        $invitationId = DB::table('workspace_invitations')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'email' => 'owner-trigger-update@example.test',
            'role' => 'member',
            'token_hash' => hash('sha256', 'owner-trigger-update-token'),
            'expires_at' => $now->copy()->addDay(),
            'invited_by' => $owner->getKey(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        try {
            DB::table('workspace_invitations')
                ->where('id', $invitationId)
                ->update(['role' => 'owner', 'updated_at' => now()]);
            $this->fail('The database must reject changing an invitation role to Workspace owner.');
        } catch (QueryException) {
            $this->assertDatabaseHas('workspace_invitations', [
                'id' => $invitationId,
                'role' => 'member',
            ]);
        }
    }


}
