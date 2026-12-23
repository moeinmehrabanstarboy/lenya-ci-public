<?php

namespace Tests\Feature\Workspaces;

use App\Models\Plan;
use App\Models\User;
use App\Models\WorkspaceOwnershipTransfer;
use App\Services\Tenancy\ManageTenantMembers;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\ManageWorkspaceMembers;
use App\Services\Workspaces\RespondToWorkspaceOwnershipTransfer;
use App\Services\Workspaces\TransferWorkspaceOwnership;
use App\Support\Tenancy\CurrentTenant;
use Inertia\Testing\AssertableInertia as Assert;
use App\Services\Workspaces\CreateBusinessWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WorkspaceOwnershipTransferTest extends TestCase
{
    use RefreshDatabase;

    public function test_mysql_rejects_direct_additional_workspace_owner_insert(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('MariaDB/MySQL Workspace ownership insert triggers are vendor-specific.');
        }

        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $secondTenantOwner = User::factory()->create();

        $tenant->users()->attach($secondTenantOwner->getKey(), [
            'role' => 'member',
            'status' => 'active',
        ]);

        try {
            DB::table('workspace_user')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $secondTenantOwner->getKey(),
                'role' => 'owner',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->fail('A second Workspace owner cannot be inserted outside the ownership-transfer workflow.');
        } catch (QueryException) {
            $this->assertDatabaseHas('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $owner->getKey(),
                'role' => 'owner',
                'status' => 'active',
            ]);
            $this->assertDatabaseMissing('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $secondTenantOwner->getKey(),
                'role' => 'owner',
            ]);
        }
    }


    public function test_mysql_rejects_pending_ownership_transfer_without_an_active_workspace_recipient(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('MariaDB/MySQL ownership-transfer triggers are vendor-specific.');
        }

        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $recipient = User::factory()->create();
        $tenant->users()->attach($recipient->getKey(), ['role' => 'member']);

        try {
            DB::table('workspace_ownership_transfers')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'from_user_id' => $owner->getKey(),
                'to_user_id' => $recipient->getKey(),
                'status' => 'pending',
                'expires_at' => now()->addDay(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('A pending transfer must not be created for a user without active Workspace membership.');
        } catch (QueryException) {
            $this->assertDatabaseMissing('workspace_ownership_transfers', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'to_user_id' => $recipient->getKey(),
                'status' => 'pending',
            ]);
        }
    }

    public function test_mysql_rejects_direct_recipient_membership_deactivation_or_deletion_while_transfer_is_pending(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('MariaDB/MySQL ownership-recipient triggers are vendor-specific.');
        }

        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $recipient = User::factory()->create();

        $tenant->users()->attach($recipient->getKey(), ['role' => 'member']);
        $workspace->users()->attach($recipient->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        app(CurrentTenant::class)->set($tenant);
        $transfer = app(\App\Services\Workspaces\TransferWorkspaceOwnership::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $recipient,
        );

        try {
            DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $recipient->getKey())
                ->update(['status' => 'inactive']);
            $this->fail('A pending ownership recipient cannot be deactivated before the transfer is cancelled.');
        } catch (QueryException) {
            $this->assertDatabaseHas('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $recipient->getKey(),
                'status' => 'active',
            ]);
        }

        try {
            DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $recipient->getKey())
                ->delete();
            $this->fail('A pending ownership recipient cannot be deleted before the transfer is cancelled.');
        } catch (QueryException) {
            $this->assertDatabaseHas('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $recipient->getKey(),
                'status' => 'active',
            ]);
            $this->assertDatabaseHas('workspace_ownership_transfers', [
                'id' => $transfer->getKey(),
                'status' => 'pending',
            ]);
        }
    }

    public function test_mysql_rejects_accepting_a_transfer_before_recipient_promotion_and_owner_handoff(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('MariaDB/MySQL ownership-transfer state triggers are vendor-specific.');
        }

        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $recipient = User::factory()->create();

        $tenant->users()->attach($recipient->getKey(), ['role' => 'member']);
        $workspace->users()->attach($recipient->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        app(CurrentTenant::class)->set($tenant);
        $transfer = app(\App\Services\Workspaces\TransferWorkspaceOwnership::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $recipient,
        );

        try {
            DB::table('workspace_ownership_transfers')
                ->where('id', $transfer->getKey())
                ->update([
                    'status' => 'accepted',
                    'accepted_at' => now(),
                ]);
            $this->fail('A transfer cannot be accepted before the recipient becomes the active Workspace owner.');
        } catch (QueryException) {
            $this->assertDatabaseHas('workspace_ownership_transfers', [
                'id' => $transfer->getKey(),
                'status' => 'pending',
                'accepted_at' => null,
            ]);
        }

        try {
            DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $owner->getKey())
                ->update(['role' => 'manager']);
            $this->fail('The current owner cannot be demoted while the transfer is merely pending.');
        } catch (QueryException) {
            $this->assertDatabaseHas('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $owner->getKey(),
                'role' => 'owner',
                'status' => 'active',
            ]);
        }
    }

    public function test_mysql_preserves_ownership_transfer_identity_and_terminal_history(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('MariaDB/MySQL ownership-transfer history triggers are vendor-specific.');
        }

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
        $originalExpiry = $transfer->expires_at->toDateTimeString();

        try {
            DB::table('workspace_ownership_transfers')
                ->where('id', $transfer->getKey())
                ->update(['expires_at' => now()->addDay()]);
            $this->fail('A pending transfer expiry must be immutable.');
        } catch (QueryException) {
            $this->assertSame(
                $originalExpiry,
                $transfer->fresh()->expires_at->toDateTimeString(),
            );
        }

        try {
            DB::table('workspace_ownership_transfers')
                ->where('id', $transfer->getKey())
                ->delete();
            $this->fail('Ownership transfer history must not be deleted.');
        } catch (QueryException) {
            $this->assertDatabaseHas('workspace_ownership_transfers', [
                'id' => $transfer->getKey(),
                'status' => 'pending',
            ]);
        }

        try {
            DB::table('workspaces')
                ->where('tenant_id', $tenant->getKey())
                ->where('id', $workspace->getKey())
                ->delete();
            $this->fail('A Workspace with ownership transfer history must not be physically deleted.');
        } catch (QueryException) {
            $this->assertDatabaseHas('workspaces', [
                'tenant_id' => $tenant->getKey(),
                'id' => $workspace->getKey(),
            ]);
            $this->assertDatabaseHas('workspace_ownership_transfers', [
                'id' => $transfer->getKey(),
                'status' => 'pending',
            ]);
        }

        app(RespondToWorkspaceOwnershipTransfer::class)->execute(
            $transfer,
            $tenant,
            $recipient,
            true,
        );

        $accepted = $transfer->fresh();
        $acceptedAt = $accepted->accepted_at->toDateTimeString();

        try {
            DB::table('workspace_ownership_transfers')
                ->where('id', $transfer->getKey())
                ->update(['accepted_at' => now()->addSecond()]);
            $this->fail('A terminal ownership transfer timestamp must be immutable.');
        } catch (QueryException) {
            $this->assertSame($acceptedAt, $transfer->fresh()->accepted_at->toDateTimeString());
        }

        try {
            DB::table('workspace_ownership_transfers')
                ->where('id', $transfer->getKey())
                ->delete();
            $this->fail('An accepted ownership transfer must remain in the audit history.');
        } catch (QueryException) {
            $this->assertDatabaseHas('workspace_ownership_transfers', [
                'id' => $transfer->getKey(),
                'status' => 'accepted',
                'accepted_at' => $acceptedAt,
            ]);
        }
    }

    public function test_mysql_rejects_direct_mutation_of_transfer_actor_identity(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('MariaDB/MySQL ownership-transfer history triggers are vendor-specific.');
        }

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

        $mutations = [
            ['from_user_id' => null],
            ['to_user_id' => null],
            ['from_user_id' => $recipient->getKey()],
            ['to_user_id' => $owner->getKey()],
        ];

        foreach ($mutations as $mutation) {
            try {
                DB::table('workspace_ownership_transfers')
                    ->where('id', $transfer->getKey())
                    ->update($mutation);
                $this->fail('Ownership transfer actor identity cannot be nulled or rebound by direct updates.');
            } catch (QueryException) {
                $this->assertDatabaseHas('workspace_ownership_transfers', [
                    'id' => $transfer->getKey(),
                    'from_user_id' => $owner->getKey(),
                    'to_user_id' => $recipient->getKey(),
                    'status' => 'pending',
                ]);
            }
        }
    }

    public function test_workspace_with_ownership_transfer_history_cannot_be_physically_deleted(): void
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

        try {
            DB::table('workspaces')
                ->where('tenant_id', $tenant->getKey())
                ->where('id', $workspace->getKey())
                ->delete();
            $this->fail('A Workspace with ownership history must not be physically deleted.');
        } catch (QueryException) {
            $this->assertDatabaseHas('workspaces', [
                'tenant_id' => $tenant->getKey(),
                'id' => $workspace->getKey(),
            ]);
            $this->assertDatabaseHas('workspace_ownership_transfers', [
                'id' => $transfer->getKey(),
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'status' => 'pending',
            ]);
        }
    }

    public function test_owner_requests_transfer_and_new_owner_must_accept_before_roles_change(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $newOwner = User::factory()->create();

        $recipientTenant = app(ProvisionPersonalTenant::class)->execute($newOwner);
        $tenant->users()->attach($newOwner->getKey(), ['role' => 'member']);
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

    public function test_disabled_account_cannot_become_workspace_owner(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $recipient = User::factory()->create();

        $tenant->users()->attach($recipient->getKey(), ['role' => 'member']);
        $workspace->users()->attach($recipient->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);
        $recipient->forceFill(['disabled_at' => now()])->save();
        app(CurrentTenant::class)->set($tenant);

        $this->expectException(AuthorizationException::class);
        app(\App\Services\Workspaces\TransferWorkspaceOwnership::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $recipient,
        );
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

        $transfer = app(\App\Services\Workspaces\TransferWorkspaceOwnership::class)->execute(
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

        $transfer = app(\App\Services\Workspaces\TransferWorkspaceOwnership::class)->execute(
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

        $transfer = app(\App\Services\Workspaces\TransferWorkspaceOwnership::class)->execute(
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

        $transfer = app(\App\Services\Workspaces\TransferWorkspaceOwnership::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $recipient,
        );

        app(CurrentTenant::class)->set($tenant);
        app(ManageWorkspaceMembers::class)->remove(
            $workspace,
            $tenant,
            $owner,
            $recipient,
        );

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $recipient->getKey(),
            'status' => 'inactive',
        ]);

        $this->assertDatabaseHas('workspace_ownership_transfers', [
            'id' => $transfer->getKey(),
            'status' => 'cancelled',
            'from_user_id' => $owner->getKey(),
            'to_user_id' => $recipient->getKey(),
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

    public function test_deactivating_a_transfer_recipient_cancels_the_pending_request(): void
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
        $transfer = app(\App\Services\Workspaces\TransferWorkspaceOwnership::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $recipient,
        );

        app(ManageWorkspaceMembers::class)->update(
            $workspace,
            $tenant,
            $owner,
            $recipient,
            'manager',
            'inactive',
        );

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $recipient->getKey(),
            'status' => 'inactive',
        ]);
        $this->assertDatabaseHas('workspace_ownership_transfers', [
            'id' => $transfer->getKey(),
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

        $transfer = app(\App\Services\Workspaces\TransferWorkspaceOwnership::class)->execute(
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

        $transfer = app(\App\Services\Workspaces\TransferWorkspaceOwnership::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $recipient,
        );

        app(\App\Services\Workspaces\CancelWorkspaceOwnershipTransfer::class)->execute(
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

        $transfer = app(\App\Services\Workspaces\TransferWorkspaceOwnership::class)->execute(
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

        $transfer = app(\App\Services\Workspaces\TransferWorkspaceOwnership::class)->execute(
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

    public function test_disabled_recipient_cannot_decline_ownership_transfer(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $recipient = User::factory()->create();

        $tenant->users()->attach($recipient->getKey(), ['role' => 'member']);
        $workspace->users()->attach($recipient->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $transfer = app(\App\Services\Workspaces\TransferWorkspaceOwnership::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $recipient,
        );
        $recipient->forceFill(['disabled_at' => now()])->save();

        try {
            app(\App\Services\Workspaces\RespondToWorkspaceOwnershipTransfer::class)->execute(
                $transfer,
                $tenant,
                $recipient,
                false,
            );
            $this->fail('A disabled account must not decline an ownership transfer.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('workspace_ownership_transfers', [
                'id' => $transfer->getKey(),
                'status' => 'pending',
                'declined_at' => null,
            ]);
        }

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
            'status' => 'active',
        ]);
    }

    public function test_tenant_suspension_cancels_pending_transfer_before_recipient_can_respond(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $recipient = User::factory()->create();

        $tenant->users()->attach($recipient->getKey(), ['role' => 'member']);
        $workspace->users()->attach($recipient->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $transfer = app(\App\Services\Workspaces\TransferWorkspaceOwnership::class)->execute(
            $workspace,
            $tenant,
            $owner,
            $recipient,
        );

        app(CurrentTenant::class)->set($tenant);
        app(ManageTenantMembers::class)->updateStatus($owner, $recipient, 'inactive');

        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $recipient->getKey(),
            'status' => 'inactive',
        ]);
        $this->assertDatabaseHas('workspace_ownership_transfers', [
            'id' => $transfer->getKey(),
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

        try {
            app(\App\Services\Workspaces\RespondToWorkspaceOwnershipTransfer::class)->execute(
                $transfer,
                $tenant,
                $recipient,
                false,
            );
            $this->fail('A cancelled transfer must not accept a later recipient response.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('ownership', $exception->errors());
        }

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
            'status' => 'active',
        ]);
    }


}
