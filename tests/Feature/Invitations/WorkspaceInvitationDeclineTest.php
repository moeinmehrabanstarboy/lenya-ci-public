<?php

namespace Tests\Feature\Invitations;

use App\Models\Plan;
use App\Models\User;
use App\Notifications\WorkspaceInvitationNotification;
use App\Services\Invitations\AcceptWorkspaceInvitation;
use App\Services\Invitations\CreateWorkspaceInvitation;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Support\Tenancy\CurrentTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WorkspaceInvitationDeclineTest extends TestCase
{
    use RefreshDatabase;

    public function test_invited_user_can_decline_without_becoming_a_tenant_or_workspace_member(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace, $invitee] = $this->createWorkspaceAndInvitee();

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $invitee->email,
            'member',
        );
        $token = basename(parse_url($created['acceptanceUrl'], PHP_URL_PATH));

        $this->actingAs($invitee)
            ->post(route('invitations.decline', ['token' => $token]))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasNoErrors();

        app(CurrentTenant::class)->set($tenant);
        $declined = $created['invitation']->fresh();

        $this->assertNotNull($declined->declined_at);
        $this->assertNull($declined->accepted_at);
        $this->assertNull($declined->revoked_at);
        $this->assertFalse($declined->isPending());

        $this->assertDatabaseMissing('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $invitee->getKey(),
        ]);
        $this->assertDatabaseMissing('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $invitee->getKey(),
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.invitation.declined',
            'subject_type' => 'workspace_invitation',
            'subject_id' => $created['invitation']->getKey(),
            'actor_user_id' => $invitee->getKey(),
        ]);

        try {
            app(AcceptWorkspaceInvitation::class)->execute($token, $invitee);
            $this->fail('A declined invitation must not be accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('invitation', $exception->errors());
        }
    }

    public function test_disabled_invitee_cannot_decline_workspace_invitation_directly(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace, $invitee] = $this->createWorkspaceAndInvitee();

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $invitee->email,
            'member',
        );
        $token = basename(parse_url($created['acceptanceUrl'], PHP_URL_PATH));

        $invitee->forceFill(['disabled_at' => now()])->save();

        try {
            app(\App\Services\Invitations\DeclineWorkspaceInvitation::class)->execute($token, $invitee);
            $this->fail('A disabled account must not decline a Workspace invitation.');
        } catch (AuthorizationException) {
            // The invitation remains pending for an enabled account to act on.
        }

        app(CurrentTenant::class)->set($tenant);
        $this->assertNull($created['invitation']->fresh()->declined_at);
        $this->assertTrue($created['invitation']->fresh()->isPending());
    }

    public function test_non_member_cannot_audit_decline_before_invitation_is_actually_declined(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace, $invitee] = $this->createWorkspaceAndInvitee();

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $invitee->email,
            'member',
        );

        $this->expectException(AuthorizationException::class);

        app(RecordAuditEvent::class)->execute(
            $tenant,
            $workspace,
            $invitee,
            'workspace.invitation.declined',
            (int) $created['invitation']->getKey(),
            [
                'email' => $invitee->email,
                'role' => 'member',
            ],
        );
    }

    public function test_another_email_account_cannot_decline_the_invitation(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace, $invitee] = $this->createWorkspaceAndInvitee();

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $invitee->email,
            'member',
        );
        $token = basename(parse_url($created['acceptanceUrl'], PHP_URL_PATH));
        $otherUser = User::factory()->create(['email' => 'not-invited@example.com']);

        $this->actingAs($otherUser)
            ->post(route('invitations.decline', ['token' => $token]))
            ->assertForbidden();

        app(CurrentTenant::class)->set($tenant);
        $this->assertNull($created['invitation']->fresh()->declined_at);
        $this->assertTrue($created['invitation']->fresh()->isPending());
    }

    public function test_declined_invitation_does_not_block_a_new_invitation_for_the_same_email(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace, $invitee] = $this->createWorkspaceAndInvitee();

        $first = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $invitee->email,
            'member',
        );
        $firstToken = basename(parse_url($first['acceptanceUrl'], PHP_URL_PATH));

        $this->actingAs($invitee)
            ->post(route('invitations.decline', ['token' => $firstToken]))
            ->assertRedirect(route('dashboard'));

        app(CurrentTenant::class)->set($tenant);

        $second = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $invitee->email,
            'manager',
        );

        $this->assertNotSame($first['invitation']->token_hash, $second['invitation']->token_hash);
        $this->assertNull($second['invitation']->declined_at);
        $this->assertTrue($second['invitation']->isPending());
        Notification::assertSentOnDemand(WorkspaceInvitationNotification::class);
    }

    private function createWorkspaceAndInvitee(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای دعوت'],
            [
                'name' => 'سازمان دعوت',
                'business_type' => 'retail',
            ],
        );

        $invitee = User::factory()->create([
            'email' => 'decline-invitee@example.com',
        ]);

        return [$owner, $tenant, $workspace, $invitee];
    }
}
