<?php

namespace Tests\Feature\Workspaces;

use App\Models\Plan;
use App\Models\User;
use App\Models\WorkspaceOwnershipTransfer;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CancelWorkspaceOwnershipTransfer;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\RespondToWorkspaceOwnershipTransfer;
use App\Services\Workspaces\TransferWorkspaceOwnership;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WorkspaceOwnershipTransferTest extends TestCase
{
    use RefreshDatabase;

    public function test_disabled_account_cannot_accept_workspace_ownership_transfer(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $newOwner = User::factory()->create();

        app(ProvisionPersonalTenant::class)->execute($newOwner);
        $tenant->users()->attach($newOwner->getKey(), ['role' => 'member']);
        $workspace->users()->attach($newOwner->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);
        app(CurrentTenant::class)->set($tenant);

        $transfer = app(TransferWorkspaceOwnership::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $newOwner,
        );
        DB::table('users')
            ->where('id', $newOwner->getKey())
            ->update(['disabled_at' => now()]);

        $this->assertNull($newOwner->disabled_at, 'The fixture intentionally retains a stale authenticated User instance.');

        $this->expectException(AuthorizationException::class);

        app(RespondToWorkspaceOwnershipTransfer::class)->execute(
            $transfer,
            $tenant,
            $newOwner,
            true,
        );
    }

    public function test_disabled_account_cannot_decline_workspace_ownership_transfer(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $recipient = User::factory()->create();

        app(ProvisionPersonalTenant::class)->execute($recipient);
        $tenant->users()->attach($recipient->getKey(), ['role' => 'member']);
        $workspace->users()->attach($recipient->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);
        app(CurrentTenant::class)->set($tenant);

        $transfer = app(TransferWorkspaceOwnership::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $recipient,
        );

        DB::table('users')
            ->where('id', $recipient->getKey())
            ->update(['disabled_at' => now()]);

        $this->assertNull($recipient->disabled_at, 'The fixture intentionally retains a stale authenticated User instance.');

        try {
            app(RespondToWorkspaceOwnershipTransfer::class)->execute(
                $transfer,
                $tenant,
                $recipient,
                false,
            );
            $this->fail('A disabled account must not respond to a pending ownership transfer.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('workspace_ownership_transfers', [
                'id' => $transfer->getKey(),
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'status' => 'pending',
            ]);
            $this->assertDatabaseMissing('audit_events', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'event_key' => 'workspace.ownership_transfer.declined',
                'subject_id' => $transfer->getKey(),
            ]);
            $this->assertDatabaseHas('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $owner->getKey(),
                'role' => 'owner',
                'status' => 'active',
            ]);
        }
    }

    public function test_inactive_tenant_member_cannot_accept_workspace_ownership_transfer(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $newOwner = User::factory()->create();

        app(ProvisionPersonalTenant::class)->execute($newOwner);
        $tenant->users()->attach($newOwner->getKey(), ['role' => 'member']);
        $workspace->users()->attach($newOwner->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);
        app(CurrentTenant::class)->set($tenant);

        $transfer = app(TransferWorkspaceOwnership::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $newOwner,
        );
        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $newOwner->getKey())
            ->update(['status' => 'inactive']);

        try {
            app(RespondToWorkspaceOwnershipTransfer::class)->execute(
                $transfer,
                $tenant,
                $newOwner,
                true,
            );
            $this->fail('An inactive Tenant member must not accept Workspace ownership.');
        } catch (ValidationException) {
            app(CurrentTenant::class)->set($tenant);
            $this->assertDatabaseHas('audit_events', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'actor_user_id' => null,
                'event_key' => 'workspace.ownership_transfer.cancelled',
                'subject_id' => $transfer->getKey(),
            ]);
            $this->assertDatabaseHas('workspace_ownership_transfers', [
                'id' => $transfer->getKey(),
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'status' => 'cancelled',
            ]);
            $this->assertDatabaseHas('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $owner->getKey(),
                'role' => 'owner',
                'status' => 'active',
            ]);
            $this->assertDatabaseHas('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $newOwner->getKey(),
                'role' => 'manager',
                'status' => 'active',
            ]);
        }
    }

    public function test_owner_requests_transfer_and_new_owner_must_accept_before_roles_change(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $newOwner = User::factory()->create();

        $recipientTenant = app(ProvisionPersonalTenant::class)->execute($newOwner);
        $tenant->users()->attach($newOwner->getKey(), ['role' => 'member', 'status' => 'active']);
        $workspace->users()->attach($newOwner->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $this->actingAs($owner)
            ->withSession([
                'current_tenant_id' => $tenant->getKey(),
                'auth.password_confirmed_at' => time(),
            ])
            ->post(route('workspaces.members.transfer-ownership', [$workspace, $newOwner]), [
                'current_password' => 'password',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $transfer = WorkspaceOwnershipTransfer::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('to_user_id', $newOwner->getKey())
            ->firstOrFail();

        $this->assertSame('pending', $transfer->status);
        $this->assertTrue($transfer->expires_at->isFuture());
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $newOwner->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $this->actingAs($newOwner)
            ->withSession(['current_tenant_id' => $recipientTenant->getKey()])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenancy.currentTenant.id', $recipientTenant->getKey())
                ->has('tenancy.pendingOwnershipTransfers', 1)
                ->where('tenancy.pendingOwnershipTransfers.0.id', $transfer->getKey())
                ->where('tenancy.pendingOwnershipTransfers.0.tenantId', $tenant->getKey())
                ->where('tenancy.pendingOwnershipTransfers.0.workspaceName', $workspace->name),
            );

        $this->post(route('tenant.switch'), ['tenant_id' => $tenant->getKey()])
            ->assertRedirect()
            ->assertSessionHas('current_tenant_id', $tenant->getKey());

        $this->post(route('workspace-ownership-transfers.accept', $transfer), [
            'current_password' => 'password',
        ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('workspace_ownership_transfers', [
            'id' => $transfer->getKey(),
            'status' => 'accepted',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $newOwner->getKey(),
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

        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
        ]);
        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $newOwner->getKey(),
            'role' => 'member',
        ]);

        $this->assertSame(
            1,
            $workspace->users()->wherePivot('role', 'owner')->wherePivot('status', 'active')->count(),
        );
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.ownership_transfer.requested',
            'subject_id' => $transfer->getKey(),
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.ownership_transfer.accepted',
            'subject_id' => $transfer->getKey(),
        ]);
    }

    public function test_ownership_cannot_be_requested_for_an_inactive_workspace_member(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $inactiveMember = User::factory()->create();

        $tenant->users()->attach($inactiveMember->getKey(), ['role' => 'member']);
        $workspace->users()->attach($inactiveMember->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'inactive',
        ]);

        $this->actingAs($owner)
            ->withSession([
                'current_tenant_id' => $tenant->getKey(),
                'auth.password_confirmed_at' => time(),
            ])
            ->from(route('workspaces.members.index', $workspace))
            ->post(route('workspaces.members.transfer-ownership', [$workspace, $inactiveMember]), [
                'current_password' => 'password',
            ])
            ->assertRedirect(route('workspaces.members.index', $workspace))
            ->assertSessionHasErrors('owner');

        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $workspace->getKey(),
            'user_id' => $inactiveMember->getKey(),
            'role' => 'manager',
            'status' => 'inactive',
        ]);
        $this->assertDatabaseMissing('workspace_ownership_transfers', [
            'workspace_id' => $workspace->getKey(),
            'to_user_id' => $inactiveMember->getKey(),
        ]);
    }

    public function test_non_owner_cannot_request_ownership_transfer(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $manager = User::factory()->create();
        $target = User::factory()->create();

        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);
        $tenant->users()->attach($target->getKey(), ['role' => 'member']);
        $workspace->users()->attach($target->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->actingAs($manager)
            ->withSession([
                'current_tenant_id' => $tenant->getKey(),
                'auth.password_confirmed_at' => time(),
            ])
            ->post(route('workspaces.members.transfer-ownership', [$workspace, $target]), [
                'current_password' => 'password',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
        ]);
        $this->assertDatabaseMissing('workspace_ownership_transfers', [
            'workspace_id' => $workspace->getKey(),
            'to_user_id' => $target->getKey(),
        ]);
    }

    public function test_owner_must_confirm_password_before_requesting_ownership_transfer(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $member = User::factory()->create();

        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.members.transfer-ownership', [$workspace, $member]))
            ->assertRedirect()
            ->assertSessionHasErrors('current_password');

        $this->assertDatabaseMissing('workspace_ownership_transfers', [
            'workspace_id' => $workspace->getKey(),
            'to_user_id' => $member->getKey(),
        ]);
    }

    public function test_only_the_requested_recipient_can_accept_ownership(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $recipient = User::factory()->create();
        $otherMember = User::factory()->create();

        foreach ([$recipient, $otherMember] as $member) {
            $tenant->users()->attach($member->getKey(), ['role' => 'member']);
            $workspace->users()->attach($member->getKey(), [
                'tenant_id' => $tenant->getKey(),
                'role' => 'member',
                'status' => 'active',
            ]);
        }

        $transfer = app(TransferWorkspaceOwnership::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $recipient,
        );

        $this->actingAs($otherMember)
            ->withSession([
                'current_tenant_id' => $tenant->getKey(),
                'auth.password_confirmed_at' => time(),
            ])
            ->post(route('workspace-ownership-transfers.accept', $transfer), [
                'current_password' => 'password',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('workspace_ownership_transfers', [
            'id' => $transfer->getKey(),
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
        ]);
    }

    public function test_recipient_must_reconfirm_password_before_accepting_ownership(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $recipient = User::factory()->create();

        $tenant->users()->attach($recipient->getKey(), ['role' => 'member']);
        $workspace->users()->attach($recipient->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $transfer = app(TransferWorkspaceOwnership::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $recipient,
        );

        $this->actingAs($recipient)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspace-ownership-transfers.accept', $transfer))
            ->assertRedirect()
            ->assertSessionHasErrors('current_password');

        $this->assertDatabaseHas('workspace_ownership_transfers', [
            'id' => $transfer->getKey(),
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
        ]);
    }

    public function test_owner_can_cancel_pending_transfer_without_changing_membership_roles(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $recipient = User::factory()->create();

        $tenant->users()->attach($recipient->getKey(), ['role' => 'member']);
        $workspace->users()->attach($recipient->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $transfer = app(TransferWorkspaceOwnership::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $recipient,
        );

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.ownership-transfers.cancel', [$workspace, $transfer]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('workspace_ownership_transfers', [
            'id' => $transfer->getKey(),
            'status' => 'cancelled',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $workspace->getKey(),
            'user_id' => $recipient->getKey(),
            'role' => 'manager',
        ]);
    }

    public function test_removing_a_member_does_not_delete_ownership_transfer_history(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $recipient = User::factory()->create();

        $tenant->users()->attach($recipient->getKey(), ['role' => 'member']);
        $workspace->users()->attach($recipient->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $transfer = app(TransferWorkspaceOwnership::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $recipient,
        );

        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $recipient->getKey())
            ->delete();

        $this->assertDatabaseHas('workspace_ownership_transfers', [
            'id' => $transfer->getKey(),
            'status' => 'pending',
            'from_user_id' => $owner->getKey(),
            'to_user_id' => $recipient->getKey(),
        ]);
    }

    public function test_archiving_workspace_cancels_pending_ownership_requests(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $recipient = User::factory()->create();

        $tenant->users()->attach($recipient->getKey(), ['role' => 'member']);
        $workspace->users()->attach($recipient->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $transfer = app(TransferWorkspaceOwnership::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $recipient,
        );

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.archive', $workspace))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('workspace_ownership_transfers', [
            'id' => $transfer->getKey(),
            'status' => 'cancelled',
        ]);
        $workspace->refresh();
        $this->assertTrue($workspace->isArchived());
    }

    public function test_cancelled_ownership_request_cannot_be_accepted(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $recipient = User::factory()->create();

        $tenant->users()->attach($recipient->getKey(), ['role' => 'member']);
        $workspace->users()->attach($recipient->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $transfer = app(TransferWorkspaceOwnership::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $recipient,
        );

        app(CancelWorkspaceOwnershipTransfer::class)->execute(
            $workspace,
            $transfer,
            $tenant,
            $owner,
        );

        $this->actingAs($recipient)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspace-ownership-transfers.accept', $transfer), [
                'current_password' => 'password',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('ownership');

        $this->assertDatabaseHas('workspace_ownership_transfers', [
            'id' => $transfer->getKey(),
            'status' => 'cancelled',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $workspace->getKey(),
            'user_id' => $recipient->getKey(),
            'role' => 'manager',
        ]);
    }

    public function test_expired_ownership_request_cannot_be_accepted(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $recipient = User::factory()->create();

        $tenant->users()->attach($recipient->getKey(), ['role' => 'member']);
        $workspace->users()->attach($recipient->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $transfer = app(TransferWorkspaceOwnership::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $recipient,
        );

        $this->travel(4)->days();

        $this->actingAs($recipient)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspace-ownership-transfers.accept', $transfer), [
                'current_password' => 'password',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('ownership');

        $this->assertDatabaseHas('workspace_ownership_transfers', [
            'id' => $transfer->getKey(),
            'status' => 'expired',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
        ]);

        $this->travelBack();
    }

    public function test_expired_ownership_transfer_is_system_audited_after_recipient_access_is_revoked(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $recipient = User::factory()->create();

        $tenant->users()->attach($recipient->getKey(), ['role' => 'member']);
        $workspace->users()->attach($recipient->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);
        app(CurrentTenant::class)->set($tenant);

        $transfer = app(TransferWorkspaceOwnership::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $recipient,
        );

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $recipient->getKey())
            ->update(['status' => 'inactive']);
        DB::table('users')
            ->where('id', $recipient->getKey())
            ->update(['disabled_at' => now()]);

        $this->assertNull($recipient->disabled_at, 'The fixture intentionally retains a stale recipient User instance.');

        $this->travel(4)->days();

        try {
            app(RespondToWorkspaceOwnershipTransfer::class)->execute(
                $transfer,
                $tenant,
                $recipient,
                true,
            );
            $this->fail('An expired transfer must not be accepted.');
        } catch (ValidationException) {
            app(CurrentTenant::class)->set($tenant);
            $this->assertDatabaseHas('workspace_ownership_transfers', [
                'id' => $transfer->getKey(),
                'status' => 'expired',
            ]);
            $this->assertDatabaseHas('audit_events', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'actor_user_id' => null,
                'event_key' => 'workspace.ownership_transfer.expired',
                'subject_id' => $transfer->getKey(),
            ]);
            $this->assertDatabaseHas('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $owner->getKey(),
                'role' => 'owner',
                'status' => 'active',
            ]);
            $this->assertDatabaseHas('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $recipient->getKey(),
                'role' => 'manager',
                'status' => 'active',
            ]);
        } finally {
            $this->travelBack();
        }
    }

    public function test_recipient_can_decline_without_changing_workspace_ownership(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $recipient = User::factory()->create();

        $tenant->users()->attach($recipient->getKey(), ['role' => 'member']);
        $workspace->users()->attach($recipient->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $transfer = app(TransferWorkspaceOwnership::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $recipient,
        );

        $this->actingAs($recipient)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspace-ownership-transfers.decline', $transfer))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('workspace_ownership_transfers', [
            'id' => $transfer->getKey(),
            'status' => 'declined',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $workspace->getKey(),
            'user_id' => $recipient->getKey(),
            'role' => 'manager',
        ]);
    }

    private function createBusinessWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای مالکیت'],
            [
                'name' => 'سازمان مالکیت',
                'business_type' => 'retail',
            ],
        );

        return [$owner, $tenant, $workspace];
    }
}
