<?php

namespace Tests\Feature\Workspaces;

use App\Models\Plan;
use App\Models\User;
use App\Services\Audit\ListWorkspaceAuditEvents;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageWorkspaceMembers;
use App\Services\Workspaces\ManageWorkspacePermissionDefinitions;
use App\Services\Workspaces\ManageWorkspaceRoles;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class WorkspaceRolesTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_permissions_exclude_subscription_management(): void
    {
        $permissions = app(WorkspacePermission::class);

        $this->assertTrue($permissions->allows('admin', 'workspace.manage'));
        $this->assertTrue($permissions->allows('admin', 'members.manage'));
        $this->assertFalse($permissions->allows('admin', 'subscription.manage'));
    }

    public function test_admin_can_manage_regular_members_but_cannot_grant_or_manage_another_admin(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $admin = $this->addMember($tenant, $workspace, 'admin', 'admin');
        $member = $this->addMember($tenant, $workspace, 'member', 'member');
        $otherAdmin = $this->addMember($tenant, $workspace, 'other-admin', 'admin');

        $this->actingAs($admin)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('workspaces.members.update', [$workspace, $member]), [
                'role' => 'manager',
                'status' => 'active',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('workspaces.members.update', [$workspace, $member]), [
                'role' => 'admin',
                'status' => 'active',
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('workspaces.members.update', [$workspace, $otherAdmin]), [
                'role' => 'manager',
                'status' => 'active',
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->delete(route('workspaces.members.destroy', [$workspace, $otherAdmin]))
            ->assertForbidden();

        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $workspace->getKey(),
            'user_id' => $otherAdmin->getKey(),
            'role' => 'admin',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
        ]);
    }

    public function test_workspace_owner_can_promote_a_member_to_admin_and_audit_the_change(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $member = $this->addMember($tenant, $workspace, 'new-admin', 'member');

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('workspaces.members.update', [$workspace, $member]), [
                'role' => 'admin',
                'status' => 'active',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'admin',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.member.updated',
            'subject_id' => $member->getKey(),
        ]);
    }

    public function test_admin_cannot_invite_another_admin_but_owner_can(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $admin = $this->addMember($tenant, $workspace, 'admin-inviter', 'admin');

        $this->actingAs($admin)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.members.store', $workspace), [
                'email' => 'blocked-admin@example.com',
                'role' => 'admin',
            ])
            ->assertForbidden();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.members.store', $workspace), [
                'email' => 'invited-admin@example.com',
                'role' => 'admin',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('workspace_invitations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'email' => 'invited-admin@example.com',
            'role' => 'admin',
        ]);
    }

    public function test_owner_can_create_and_assign_a_tenant_scoped_custom_role(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'انباردار',
            ['operations.view', 'operations.manage', 'branches.view'],
        );

        $role = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'انباردار')
            ->first();

        $this->assertNotNull($role);
        $this->assertTrue(app(WorkspacePermission::class)->allows($role->role_key, 'operations.view', (int) $workspace->getKey()));
        $this->assertTrue(app(WorkspacePermission::class)->allows($role->role_key, 'operations.manage', (int) $workspace->getKey()));
        $this->assertFalse(app(WorkspacePermission::class)->allows($role->role_key, 'members.manage', (int) $workspace->getKey()));
        $this->assertFalse(app(WorkspacePermission::class)->allows($role->role_key, 'subscription.manage', (int) $workspace->getKey()));

        $member = $this->addMember($tenant, $workspace, 'custom-warehouse', 'member');
        app(ManageWorkspaceMembers::class)->update(
            $workspace,
            $tenant,
            $owner,
            $member,
            $role->role_key,
            'active',
        );

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'role' => $role->role_key,
            'status' => 'active',
        ]);
    }

    public function test_custom_cheque_roles_require_the_finance_permissions_used_by_the_service(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        try {
            app(ManageWorkspaceRoles::class)->create(
                $workspace,
                $tenant,
                $owner,
                'مشاهده‌گر چک بدون مجوز مالی',
                ['cheques.view'],
            );

            $this->fail('Cheque view permission must not create a role that the service will reject at runtime.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('permissions', $exception->errors());
        }

        try {
            app(ManageWorkspaceRoles::class)->create(
                $workspace,
                $tenant,
                $owner,
                'مدیر چک بدون مجوز مالی',
                ['cheques.manage'],
            );

            $this->fail('Cheque management permission must require explicit finance management permission.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('permissions', $exception->errors());
        }

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'مدیر چک و مالی',
            ['cheques.manage', 'finance.manage'],
        );

        $role = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'مدیر چک و مالی')
            ->first();

        $this->assertNotNull($role);
        $permissions = json_decode((string) $role->permissions, true, 512, JSON_THROW_ON_ERROR);
        $this->assertContains('cheques.manage', $permissions);
        $this->assertContains('cheques.view', $permissions);
        $this->assertContains('finance.manage', $permissions);
        $this->assertContains('finance.view', $permissions);
    }

    public function test_custom_role_creation_and_deletion_are_recorded_in_workspace_audit_log(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'نقش موقت',
            ['reports.view'],
        );

        $role = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'نقش موقت')
            ->first();

        $this->assertNotNull($role);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.role.created',
            'subject_type' => 'workspace_role',
            'subject_id' => $role->id,
        ]);

        app(ManageWorkspaceRoles::class)->delete(
            $workspace,
            $tenant,
            $owner,
            $role->role_key,
        );

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.role.deleted',
            'subject_type' => 'workspace_role',
            'subject_id' => $role->id,
        ]);
        $this->assertDatabaseMissing('workspace_roles', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $role->id,
        ]);
    }

    public function test_custom_role_permissions_and_assignment_are_isolated_to_their_workspace_and_tenant(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'گزارش‌خوان',
            ['reports.view'],
        );

        $roleKey = (string) DB::table('workspace_roles')
            ->where('workspace_id', $workspace->getKey())
            ->value('role_key');

        $anotherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای دوم'],
            ['name' => 'سازمان دوم', 'business_type' => 'retail'],
        );

        $this->assertFalse(app(WorkspacePermission::class)->isAssignableRole($anotherWorkspace, $tenant, $roleKey));
        $permissions = app(WorkspacePermission::class);
        $this->assertTrue($permissions->allows($roleKey, 'reports.view', (int) $workspace->getKey()));
        $this->assertFalse($permissions->allows($roleKey, 'reports.view', (int) $anotherWorkspace->getKey()));
        $this->assertFalse($permissions->allows($roleKey, 'reports.view'));

        $otherOwner = User::factory()->create();
        $otherTenant = app(ProvisionPersonalTenant::class)->execute($otherOwner);
        app(CurrentTenant::class)->set($otherTenant);

        $this->assertFalse(app(WorkspacePermission::class)->allows($roleKey, 'reports.view'));
    }

    public function test_custom_role_cannot_be_deleted_while_members_still_use_it(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'گزارش‌خوان',
            ['reports.view'],
        );

        $roleKey = (string) DB::table('workspace_roles')
            ->where('workspace_id', $workspace->getKey())
            ->value('role_key');
        $member = $this->addMember($tenant, $workspace, 'custom-delete', $roleKey);

        try {
            app(ManageWorkspaceRoles::class)->delete($workspace, $tenant, $owner, $roleKey);
            $this->fail('A role assigned to a member must not be deleted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('role', $exception->errors());
        }

        $this->assertDatabaseHas('workspace_roles', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $roleKey,
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'role' => $roleKey,
        ]);
    }

    public function test_database_triggers_protect_assigned_custom_roles_and_reject_unknown_role_keys(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'گزارش‌خوان',
            ['reports.view'],
        );

        $roleKey = (string) DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'گزارش‌خوان')
            ->value('role_key');

        $member = $this->addMember($tenant, $workspace, 'role-trigger-member', $roleKey);

        try {
            DB::table('workspace_roles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('role_key', $roleKey)
                ->update(['permissions' => json_encode(['workspace.manage'], JSON_THROW_ON_ERROR)]);

            $this->fail('Assigned role permissions must not be redefined through direct SQL.');
        } catch (QueryException) {
            $this->assertDatabaseHas('workspace_roles', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'role_key' => $roleKey,
            ]);
        }

        try {
            DB::table('workspace_roles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('role_key', $roleKey)
                ->delete();

            $this->fail('An assigned custom role must not be deleted through direct SQL.');
        } catch (QueryException) {
            $this->assertDatabaseHas('workspace_roles', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'role_key' => $roleKey,
            ]);
        }

        $invalidMember = User::factory()->create([
            'email' => 'invalid-role-assignment@example.test',
        ]);
        $tenant->users()->attach($invalidMember->getKey(), ['role' => 'member']);

        try {
            DB::table('workspace_user')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $invalidMember->getKey(),
                'role' => 'not-a-valid-role-key',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->fail('A role key outside the Workspace role catalog must not be stored.');
        } catch (QueryException) {
            $this->assertDatabaseMissing('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $invalidMember->getKey(),
            ]);
        }

        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $member->getKey())
            ->update(['status' => 'inactive']);

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'role' => $roleKey,
            'status' => 'inactive',
        ]);

        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای نقش جدا'],
            ['name' => 'سازمان نقش جدا', 'business_type' => 'retail'],
        );
        app(ManageWorkspaceRoles::class)->create(
            $otherWorkspace,
            $tenant,
            $owner,
            'نقش فضای دوم',
            ['reports.view'],
        );
        $foreignRoleKey = (string) DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $otherWorkspace->getKey())
            ->value('role_key');
        $crossWorkspaceUser = User::factory()->create([
            'email' => 'cross-workspace-role@example.test',
        ]);
        $tenant->users()->attach($crossWorkspaceUser->getKey(), ['role' => 'member']);

        try {
            DB::table('workspace_user')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $crossWorkspaceUser->getKey(),
                'role' => $foreignRoleKey,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->fail('A role belonging to another Workspace must not be assigned.');
        } catch (QueryException) {
            $this->assertDatabaseMissing('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $crossWorkspaceUser->getKey(),
            ]);
        }

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'role' => $roleKey,
            'status' => 'inactive',
        ]);
    }

    public function test_members_view_only_exposes_member_audit_events_while_admin_can_view_full_audit(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'فقط مشاهده اعضا',
            ['members.view'],
        );

        $roleKey = (string) DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'فقط مشاهده اعضا')
            ->value('role_key');
        $viewer = $this->addMember($tenant, $workspace, 'members-audit-viewer', $roleKey);
        $admin = $this->addMember($tenant, $workspace, 'full-audit-admin', 'admin');

        foreach ([
            'workspace.member.added',
            'financial.transaction.recorded',
            'subscription.plan_changed',
            'workspace.ownership_transfer.requested',
        ] as $index => $eventKey) {
            DB::table('audit_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'actor_user_id' => $owner->getKey(),
                'event_key' => $eventKey,
                'subject_type' => 'test',
                'subject_id' => $index + 1,
                'metadata' => json_encode([], JSON_THROW_ON_ERROR),
                'occurred_at' => now()->addSeconds($index),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $viewerEvents = app(ListWorkspaceAuditEvents::class)->execute(
            $workspace,
            $tenant,
            $viewer,
        );
        $viewerKeys = $viewerEvents->pluck('event_key')->all();

        $this->assertContains('workspace.member.added', $viewerKeys);
        $this->assertNotContains('financial.transaction.recorded', $viewerKeys);
        $this->assertNotContains('subscription.plan_changed', $viewerKeys);
        $this->assertNotContains('workspace.ownership_transfer.requested', $viewerKeys);

        $adminEvents = app(ListWorkspaceAuditEvents::class)->execute(
            $workspace,
            $tenant,
            $admin,
        );
        $adminKeys = $adminEvents->pluck('event_key')->all();

        $this->assertContains('financial.transaction.recorded', $adminKeys);
        $this->assertContains('subscription.plan_changed', $adminKeys);
        $this->assertContains('workspace.ownership_transfer.requested', $adminKeys);
    }

    public function test_owner_can_update_a_custom_role_and_existing_member_and_invitation_references_are_reassigned_atomically(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'گزارش‌خوان',
            ['reports.view'],
        );

        $role = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'گزارش‌خوان')
            ->firstOrFail();
        $oldRoleId = (int) $role->id;
        $oldRoleKey = (string) $role->role_key;
        $member = $this->addMember($tenant, $workspace, 'role-update-user', $oldRoleKey);

        $invitationId = DB::table('workspace_invitations')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'email' => 'role-update-invitation@example.test',
            'role' => $oldRoleKey,
            'token_hash' => hash('sha256', 'role-update-invitation-token'),
            'invited_by' => $owner->getKey(),
            'expires_at' => now()->addDay(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $permissions = app(WorkspacePermission::class);
        $this->assertTrue($permissions->allows($oldRoleKey, 'reports.view', (int) $workspace->getKey()));
        $this->assertFalse($permissions->allows($oldRoleKey, 'operations.manage', (int) $workspace->getKey()));

        app(ManageWorkspaceRoles::class)->update(
            $workspace,
            $tenant,
            $owner,
            $oldRoleKey,
            'مدیر عملیات',
            ['operations.manage'],
        );

        $updatedRole = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'مدیر عملیات')
            ->firstOrFail();

        $this->assertNotSame($oldRoleKey, $updatedRole->role_key);
        $this->assertNotSame($oldRoleId, (int) $updatedRole->id);
        $this->assertDatabaseMissing('workspace_roles', [
            'id' => $oldRoleId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $oldRoleKey,
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'role' => $updatedRole->role_key,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('workspace_invitations', [
            'id' => $invitationId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role' => $updatedRole->role_key,
        ]);
        $this->assertTrue($permissions->allows((string) $updatedRole->role_key, 'operations.manage', (int) $workspace->getKey()));
        $this->assertTrue($permissions->allows((string) $updatedRole->role_key, 'operations.view', (int) $workspace->getKey()));
        $this->assertFalse($permissions->allows((string) $updatedRole->role_key, 'reports.view', (int) $workspace->getKey()));
        $this->assertFalse($permissions->allows($oldRoleKey, 'operations.manage', (int) $workspace->getKey()));

        $audit = DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'workspace.role.updated')
            ->where('subject_type', 'workspace_role')
            ->where('subject_id', $updatedRole->id)
            ->first();

        $this->assertNotNull($audit);
        $metadata = json_decode((string) $audit->metadata, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($oldRoleId, $metadata['role_id_before']);
        $this->assertSame((int) $updatedRole->id, $metadata['role_id_after']);
        $this->assertSame($oldRoleKey, $metadata['role_key_before']);
        $this->assertSame((string) $updatedRole->role_key, $metadata['role_key_after']);
    }

    public function test_owner_can_copy_a_workspace_role_without_copying_memberships_or_crossing_workspace_scope(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'گزارش‌خوان',
            ['reports.view'],
        );

        $source = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'گزارش‌خوان')
            ->firstOrFail();

        app(ManageWorkspaceRoles::class)->copy(
            $workspace,
            $tenant,
            $owner,
            (string) $source->role_key,
            'گزارش‌خوان نسخه دوم',
        );

        $copy = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'گزارش‌خوان نسخه دوم')
            ->firstOrFail();

        $this->assertNotSame($source->role_key, $copy->role_key);
        $this->assertSame(
            json_decode((string) $source->permissions, true, 512, JSON_THROW_ON_ERROR),
            json_decode((string) $copy->permissions, true, 512, JSON_THROW_ON_ERROR),
        );
        $this->assertSame(0, DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('role', $copy->role_key)
            ->count());

        $anotherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای نقش دوم'],
            ['name' => 'سازمان نقش دوم', 'business_type' => 'retail'],
        );

        try {
            app(ManageWorkspaceRoles::class)->copy(
                $anotherWorkspace,
                $tenant,
                $owner,
                (string) $source->role_key,
                'کپی خارج از فضا',
            );

            $this->fail('A role key from another Workspace must not be copied.');
        } catch (NotFoundHttpException) {
            $this->assertDatabaseMissing('workspace_roles', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $anotherWorkspace->getKey(),
                'name' => 'کپی خارج از فضا',
            ]);
        }

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.role.copied',
            'subject_type' => 'workspace_role',
            'subject_id' => $copy->id,
        ]);
    }

    public function test_unassigned_custom_role_can_be_updated_without_changing_its_identity(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'گزارش‌خوان',
            ['reports.view'],
        );

        $role = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'گزارش‌خوان')
            ->firstOrFail();

        app(ManageWorkspaceRoles::class)->update(
            $workspace,
            $tenant,
            $owner,
            (string) $role->role_key,
            'گزارش‌خوان مالی',
            ['finance.view'],
        );

        $updated = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('role_key', $role->role_key)
            ->firstOrFail();

        $this->assertSame((int) $role->id, (int) $updated->id);
        $this->assertSame((string) $role->role_key, (string) $updated->role_key);
        $this->assertSame('گزارش‌خوان مالی', $updated->name);
        $this->assertTrue(app(WorkspacePermission::class)->allows(
            (string) $updated->role_key,
            'finance.view',
            (int) $workspace->getKey(),
        ));
    }

    public function test_owner_is_a_resolvable_role_but_never_an_assignable_role(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();

        $permissions = app(WorkspacePermission::class);

        $this->assertFalse($permissions->isAssignableRole($workspace, $tenant, 'owner'));
        $this->assertTrue($permissions->allows(
            'owner',
            'members.manage',
            (int) $workspace->getKey(),
        ));
    }

    public function test_owner_role_cannot_be_granted_through_direct_workspace_member_management(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $target = User::factory()->create();
        app(CurrentTenant::class)->set($tenant);

        try {
            app(ManageWorkspaceMembers::class)->add(
                $workspace,
                $tenant,
                $owner,
                $target->email,
                'owner',
            );
            $this->fail('The owner role must only be granted through the ownership-transfer workflow.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('role', $exception->errors());
        }

        try {
            app(ManageWorkspaceMembers::class)->update(
                $workspace,
                $tenant,
                $owner,
                $target,
                'owner',
                'active',
            );
            $this->fail('A member must not be promoted directly to Workspace owner.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('role', $exception->errors());
        }

        $this->assertSame(1, DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('role', 'owner')
            ->where('status', 'active')
            ->count());
        $this->assertDatabaseMissing('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $target->getKey(),
            'role' => 'owner',
        ]);
    }

    public function test_custom_role_updates_cannot_rename_a_role_to_a_reserved_system_role(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'گزارش‌خوان',
            ['reports.view'],
        );

        $roleKey = (string) DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'گزارش‌خوان')
            ->value('role_key');

        try {
            app(ManageWorkspaceRoles::class)->update(
                $workspace,
                $tenant,
                $owner,
                $roleKey,
                'owner',
                ['reports.view'],
            );

            $this->fail('Built-in role names must remain reserved.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('name', $exception->errors());
        }

        $this->assertDatabaseHas('workspace_roles', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $roleKey,
            'name' => 'گزارش‌خوان',
        ]);
    }

    public function test_workspace_custom_permission_definitions_are_scoped_and_resolved_only_in_their_workspace(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        $definition = app(ManageWorkspacePermissionDefinitions::class)->create(
            $workspace,
            $tenant,
            $owner,
            'inventory_reconcile',
            'تطبیق موجودی',
            'اجازه ثبت تطبیق موجودی انبار',
        );

        $this->assertSame('workspace.custom.inventory_reconcile', $definition->permission_key);
        $this->assertTrue(app(WorkspacePermission::class)->allows(
            'owner',
            $definition->permission_key,
            (int) $workspace->getKey(),
        ));
        $this->assertTrue(app(WorkspacePermission::class)->allows(
            'admin',
            $definition->permission_key,
            (int) $workspace->getKey(),
        ));

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'کارشناس تطبیق',
            [$definition->permission_key],
        );

        $role = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'کارشناس تطبیق')
            ->first();

        $this->assertNotNull($role);
        $this->assertTrue(app(WorkspacePermission::class)->allows(
            $role->role_key,
            $definition->permission_key,
            (int) $workspace->getKey(),
        ));

        app(ManageWorkspaceRoles::class)->update(
            $workspace,
            $tenant,
            $owner,
            $role->role_key,
            'کارشناس تطبیق به‌روز',
            [$definition->permission_key],
        );

        app(ManageWorkspaceRoles::class)->copy(
            $workspace,
            $tenant,
            $owner,
            $role->role_key,
            'کپی کارشناس تطبیق',
        );

        $this->assertTrue(app(WorkspacePermission::class)->allows(
            $role->role_key,
            $definition->permission_key,
            (int) $workspace->getKey(),
        ));
        $this->assertFalse(app(WorkspacePermission::class)->allows(
            $role->role_key,
            $definition->permission_key,
            (int) ($workspace->getKey() + 9999),
        ));

        $secondWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای دوم'],
            ['name' => 'سازمان دوم', 'business_type' => 'retail'],
        );
        $secondDefinition = app(ManageWorkspacePermissionDefinitions::class)->create(
            $secondWorkspace,
            $tenant,
            $owner,
            'inventory_reconcile',
            'تطبیق موجودی دوم',
        );

        $this->assertSame($definition->permission_key, $secondDefinition->permission_key);
        $this->assertDatabaseHas('workspace_permission_definitions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $secondWorkspace->getKey(),
            'permission_key' => $definition->permission_key,
        ]);
        $this->assertFalse(app(WorkspacePermission::class)->allows(
            $role->role_key,
            $definition->permission_key,
            (int) $secondWorkspace->getKey(),
        ));

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.permission.created',
            'subject_type' => 'workspace_permission',
            'subject_id' => $definition->getKey(),
        ]);
    }

    public function test_workspace_custom_permission_cannot_be_deleted_while_a_custom_role_uses_it(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        $definitionService = app(ManageWorkspacePermissionDefinitions::class);
        $definition = $definitionService->create(
            $workspace,
            $tenant,
            $owner,
            'stock_adjust',
            'اصلاح موجودی',
        );

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'نقش اصلاح موجودی',
            [$definition->permission_key],
        );

        try {
            $definitionService->delete($workspace, $tenant, $owner, (int) $definition->getKey());
            $this->fail('A permission definition referenced by a custom role must not be deleted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('permission', $exception->errors());
        }

        $role = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'نقش اصلاح موجودی')
            ->firstOrFail();

        app(ManageWorkspaceRoles::class)->delete(
            $workspace,
            $tenant,
            $owner,
            $role->role_key,
        );

        $definitionService->delete($workspace, $tenant, $owner, (int) $definition->getKey());

        $this->assertDatabaseMissing('workspace_permission_definitions', [
            'id' => $definition->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.permission.deleted',
            'subject_id' => $definition->getKey(),
        ]);
    }

    public function test_permission_definition_deletion_fails_closed_when_a_role_has_invalid_stored_permissions(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        $definitionService = app(ManageWorkspacePermissionDefinitions::class);
        $definition = $definitionService->create(
            $workspace,
            $tenant,
            $owner,
            'stock_adjust',
            'اصلاح موجودی',
        );

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'نقش دارای داده نامعتبر',
            ['reports.view'],
        );

        $roleQuery = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'نقش دارای داده نامعتبر');

        if (DB::connection()->getDriverName() === 'mysql') {
            // MySQL JSON columns reject malformed JSON before it can be stored.
            try {
                $roleQuery->update(['permissions' => '{invalid-json']);
                $this->fail('MySQL must reject malformed JSON in the Workspace role column.');
            } catch (QueryException $exception) {
                $this->assertStringContainsString('3140', $exception->getMessage());
            }

            $this->assertSame(
                ['reports.view'],
                json_decode((string) $roleQuery->value('permissions'), true, flags: JSON_THROW_ON_ERROR),
            );
        } else {
            // SQLite permits malformed text in a JSON-affinity column, so the
            // application service must fail closed when it encounters it.
            $roleQuery->update(['permissions' => '{invalid-json']);

            try {
                $definitionService->delete($workspace, $tenant, $owner, (int) $definition->getKey());
                $this->fail('Invalid role permission JSON must block permission definition deletion.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('permission', $exception->errors());
            }
        }

        $this->assertDatabaseHas('workspace_permission_definitions', [
            'id' => $definition->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
        ]);
    }

    public function test_disabled_workspace_owner_cannot_create_a_workspace_permission_definition(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        DB::table('users')->where('id', $owner->getKey())->update(['disabled_at' => now()]);

        try {
            app(ManageWorkspacePermissionDefinitions::class)->create(
                $workspace,
                $tenant,
                $owner,
                'restricted_action',
                'عملیات محدود',
            );

            $this->fail('A disabled Workspace owner must not create permission definitions.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('workspace_permission_definitions', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'code' => 'restricted_action',
            ]);
        }
    }

    public function test_inactive_tenant_owner_cannot_create_a_workspace_permission_definition(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        try {
            app(ManageWorkspacePermissionDefinitions::class)->create(
                $workspace,
                $tenant,
                $owner,
                'restricted_action',
                'عملیات محدود',
            );

            $this->fail('An inactive Tenant owner must not create permission definitions.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('workspace_permission_definitions', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'code' => 'restricted_action',
            ]);
        }
    }

    public function test_workspace_member_cannot_create_a_workspace_permission_definition(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $member = $this->addMember($tenant, $workspace, 'permission-member', 'member');
        app(CurrentTenant::class)->set($tenant);

        try {
            app(ManageWorkspacePermissionDefinitions::class)->create(
                $workspace,
                $tenant,
                $member,
                'restricted_action',
                'عملیات محدود',
            );

            $this->fail('A regular Workspace member must not create permission definitions.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('workspace_permission_definitions', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'code' => 'restricted_action',
            ]);
        }
    }

    public function test_workspace_custom_permission_is_enforced_by_the_backend_authorization_boundary(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        $definition = app(ManageWorkspacePermissionDefinitions::class)->create(
            $workspace,
            $tenant,
            $owner,
            'inventory_reconcile',
            'تطبیق موجودی',
        );

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'کارشناس تطبیق موجودی',
            [$definition->permission_key],
        );

        $roleKey = (string) DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'کارشناس تطبیق موجودی')
            ->value('role_key');

        $grantee = $this->addMember($tenant, $workspace, 'custom-permission-grantee', 'member');
        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $grantee->getKey())
            ->update(['role' => $roleKey]);

        $authorization = app(WorkspaceAuthorization::class);
        $authorization->assertCanManage(
            $workspace,
            $tenant,
            $grantee,
            false,
            $definition->permission_key,
        );

        $ordinaryMember = $this->addMember($tenant, $workspace, 'custom-permission-denied', 'member');

        try {
            $authorization->assertCanManage(
                $workspace,
                $tenant,
                $ordinaryMember,
                false,
                $definition->permission_key,
            );

            $this->fail('A member without the Workspace-specific grant must be denied by the backend boundary.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $ordinaryMember->getKey(),
                'role' => 'member',
                'status' => 'active',
            ]);
        }
    }

    public function test_disabled_workspace_owner_cannot_manage_custom_roles(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        try {
            app(ManageWorkspaceRoles::class)->create(
                $workspace,
                $tenant,
                $owner,
                'نقش غیرمجاز',
                ['reports.view'],
            );

            $this->fail('A disabled Workspace owner must not create a custom role.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('workspace_roles', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'name' => 'نقش غیرمجاز',
            ]);
        }
    }

    public function test_workspace_owner_with_inactive_tenant_membership_cannot_manage_custom_roles(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        try {
            app(ManageWorkspaceRoles::class)->create(
                $workspace,
                $tenant,
                $owner,
                'نقش با عضویت تعلیق‌شده',
                ['reports.view'],
            );

            $this->fail('An owner with inactive Tenant membership must not create a custom role.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('workspace_roles', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'name' => 'نقش با عضویت تعلیق‌شده',
            ]);
        }
    }

    public function test_workspace_custom_permissions_have_no_undocumented_count_limit(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        $service = app(ManageWorkspacePermissionDefinitions::class);

        for ($index = 1; $index <= 41; $index++) {
            $service->create(
                $workspace,
                $tenant,
                $owner,
                'custom_action_'.$index,
                'عملیات اختصاصی '.$index,
            );
        }

        $this->assertSame(
            41,
            DB::table('workspace_permission_definitions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
        );
    }

    public function test_role_management_rechecks_admin_permission_after_optimistic_authorization(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'نقش موجود',
            ['reports.view'],
        );

        $role = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'نقش موجود')
            ->firstOrFail();

        $admin = $this->addMember($tenant, $workspace, 'role-admin-lock', 'admin');
        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $admin->getKey())
            ->update(['role' => 'member']);

        $authorization = \Mockery::mock(WorkspaceAuthorization::class);
        $authorization->shouldReceive('assertCanManage')->once();
        app()->instance(WorkspaceAuthorization::class, $authorization);
        app()->forgetInstance(ManageWorkspaceRoles::class);

        try {
            app(ManageWorkspaceRoles::class)->update(
                $workspace,
                $tenant,
                $admin,
                $role->role_key,
                'نقش تغییر یافته',
                ['reports.view'],
            );

            $this->fail('A role downgraded after optimistic authorization must not keep role-management access.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('workspace_roles', [
                'id' => $role->id,
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'name' => 'نقش موجود',
            ]);
        }
    }

    private function addMember($tenant, $workspace, string $suffix, string $role): User
    {
        $user = User::factory()->create([
            'email' => $suffix.'@example.com',
        ]);

        $tenant->users()->attach($user->getKey(), ['role' => 'member']);
        $workspace->users()->attach($user->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => $role,
            'status' => 'active',
        ]);

        return $user;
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
            ['name' => 'فضای نقش‌ها'],
            [
                'name' => 'سازمان نقش‌ها',
                'business_type' => 'retail',
            ],
        );

        return [$owner, $tenant, $workspace];
    }
}
