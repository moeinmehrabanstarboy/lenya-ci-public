<?php

namespace Tests\Feature\Workspaces;

use App\Models\Plan;
use App\Models\User;
use App\Services\Audit\ListWorkspaceAuditEvents;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageWorkspaceMembers;
use App\Services\Workspaces\ManageWorkspaceRoles;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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

    public function test_suspended_tenant_owner_cannot_manage_workspace_roles_directly(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'suspended']);

        try {
            app(ManageWorkspaceRoles::class)->create(
                $workspace,
                $tenant,
                $owner,
                'نقش غیرمجاز',
                ['reports.view'],
            );
            $this->fail('A suspended Tenant owner must not create Workspace roles through the service.');
        } catch (AuthorizationException) {
            // The service boundary rechecks persisted Tenant membership.
        }

        $this->assertDatabaseMissing('workspace_roles', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'نقش غیرمجاز',
        ]);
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

    public function test_workspace_admin_can_create_custom_roles_but_manager_cannot(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        $admin = $this->addMember($tenant, $workspace, 'custom-role-admin', 'admin');
        $manager = $this->addMember($tenant, $workspace, 'custom-role-manager', 'manager');

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $admin,
            'نقش ساخته‌شده توسط مدیر',
            ['operations.manage'],
        );

        $this->assertDatabaseHas('workspace_roles', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'نقش ساخته‌شده توسط مدیر',
        ]);

        try {
            app(ManageWorkspaceRoles::class)->create(
                $workspace,
                $tenant,
                $manager,
                'نقش ساخته‌شده توسط مدیر میانی',
                ['operations.view'],
            );

            $this->fail('A manager without members.manage must not manage custom role definitions.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('workspace_roles', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'name' => 'نقش ساخته‌شده توسط مدیر میانی',
            ]);
        }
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

    public function test_admin_cannot_assign_or_reactivate_a_custom_role_exceeding_its_own_grants(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        $admin = $this->addMember($tenant, $workspace, 'delegation-admin', 'admin');
        $member = $this->addMember($tenant, $workspace, 'delegation-target', 'member');
        $roleKey = (string) Str::uuid();

        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $roleKey,
            'name' => 'Legacy elevated custom role',
            'permissions' => json_encode([
                'workspace.view',
                'members.manage',
                'subscription.manage',
            ], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Simulate a legacy/custom catalog entry that became more privileged
        // than the built-in admin ceiling after a permission catalog change.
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
            app(ManageWorkspaceMembers::class)->add(
                $workspace,
                $tenant,
                $admin,
                (string) $member->email,
                $roleKey,
            );
            $this->fail('An administrator must not assign a role exceeding their own grants.');
        } catch (AuthorizationException) {
            // The permission ceiling must be enforced before any membership write.
        }

        try {
            app(ManageWorkspaceMembers::class)->update(
                $workspace,
                $tenant,
                $admin,
                $member,
                $roleKey,
                'active',
            );
            $this->fail('An administrator must not reactivate a member with a role exceeding their own grants.');
        } catch (AuthorizationException) {
            // Existing member role/status must remain unchanged.
        }

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'member',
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


    public function test_owner_can_update_and_copy_an_unused_custom_role_through_workspace_routes(): void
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

        $sourceRole = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'گزارش‌خوان')
            ->first();

        $this->assertNotNull($sourceRole);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('workspaces.roles.update', [$workspace, $sourceRole->role_key]), [
                'name' => 'مدیر عملیات',
                'permissions' => ['operations.manage'],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $updatedRole = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('role_key', $sourceRole->role_key)
            ->first();

        $this->assertNotNull($updatedRole);
        $this->assertSame('مدیر عملیات', $updatedRole->name);
        $updatedPermissions = json_decode((string) $updatedRole->permissions, true, 512, JSON_THROW_ON_ERROR);
        $this->assertContains('operations.manage', $updatedPermissions);
        $this->assertContains('operations.view', $updatedPermissions);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.roles.copy', [$workspace, $sourceRole->role_key]), [
                'name' => 'مدیر عملیات نسخه دوم',
                'permissions' => ['branches.manage'],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $copiedRole = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'مدیر عملیات نسخه دوم')
            ->first();

        $this->assertNotNull($copiedRole);
        $this->assertNotSame($sourceRole->role_key, $copiedRole->role_key);
        $copiedPermissions = json_decode((string) $copiedRole->permissions, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['branches.manage', 'branches.view'], $copiedPermissions);
        $this->assertNotSame($updatedPermissions, $copiedPermissions);

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.role.updated',
            'subject_type' => 'workspace_role',
            'subject_id' => $sourceRole->id,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.role.copied',
            'subject_type' => 'workspace_role',
            'subject_id' => $copiedRole->id,
        ]);
    }

    public function test_assigned_custom_role_is_immutable_and_must_be_copied_before_permission_changes(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'نقش عملیاتی',
            ['operations.view'],
        );

        $role = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'نقش عملیاتی')
            ->first();

        $this->assertNotNull($role);
        $member = $this->addMember($tenant, $workspace, 'assigned-role', $role->role_key);

        try {
            app(ManageWorkspaceRoles::class)->update(
                $workspace,
                $tenant,
                $owner,
                $role->role_key,
                'نقش عملیاتی ویرایش‌شده',
                ['operations.manage'],
            );

            $this->fail('A role with membership history must remain immutable.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('role', $exception->errors());
        }

        app(ManageWorkspaceRoles::class)->copy(
            $workspace,
            $tenant,
            $owner,
            $role->role_key,
            'نقش عملیاتی جدید',
        );

        $this->assertDatabaseHas('workspace_roles', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $role->role_key,
            'name' => 'نقش عملیاتی',
        ]);
        $this->assertDatabaseHas('workspace_roles', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'نقش عملیاتی جدید',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'role' => $role->role_key,
            'status' => 'active',
        ]);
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

    public function test_unassigned_custom_role_can_be_edited_and_permission_changes_are_audited(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'گزارش‌خوان اولیه',
            ['reports.view'],
        );

        $role = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'گزارش‌خوان اولیه')
            ->first();

        $this->assertNotNull($role);

        app(ManageWorkspaceRoles::class)->update(
            $workspace,
            $tenant,
            $owner,
            $role->role_key,
            'مدیر مالی',
            ['finance.manage'],
        );

        $updated = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('role_key', $role->role_key)
            ->first();

        $this->assertSame('مدیر مالی', $updated->name);
        $this->assertSame(
            ['finance.manage', 'finance.view'],
            json_decode((string) $updated->permissions, true, 512, JSON_THROW_ON_ERROR),
        );

        $event = DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'workspace.role.updated')
            ->where('subject_id', $role->id)
            ->first();

        $this->assertNotNull($event);
        $metadata = json_decode((string) $event->metadata, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('گزارش‌خوان اولیه', $metadata['name_before']);
        $this->assertSame('مدیر مالی', $metadata['name_after']);
        $this->assertSame(['reports.view'], $metadata['permissions_before']);
        $this->assertSame(['finance.manage', 'finance.view'], $metadata['permissions_after']);
    }


    public function test_assigned_custom_roles_cannot_be_edited_and_reserved_permissions_cannot_be_granted(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'نقش در حال استفاده',
            ['reports.view'],
        );

        $role = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'نقش در حال استفاده')
            ->first();

        $this->assertNotNull($role);
        $member = $this->addMember($tenant, $workspace, 'assigned-role-member', $role->role_key);

        try {
            app(ManageWorkspaceRoles::class)->update(
                $workspace,
                $tenant,
                $owner,
                $role->role_key,
                'تغییر غیرمجاز نقش',
                ['finance.manage'],
            );
            $this->fail('Assigned roles must remain immutable until memberships and invitations are reassigned.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('role', $exception->errors());
        }

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'role' => $role->role_key,
        ]);

        $admin = $this->addMember($tenant, $workspace, 'role-admin', 'admin');

        try {
            app(ManageWorkspaceRoles::class)->create(
                $workspace,
                $tenant,
                $admin,
                'نقش با مجوز رزروشده',
                ['workspace.manage'],
            );
            $this->fail('Reserved Workspace administration permissions must not be assignable to custom roles.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('permissions', $exception->errors());
        }

        $this->assertDatabaseMissing('workspace_roles', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'نقش با مجوز رزروشده',
        ]);
    }



    public function test_workspace_owner_can_update_an_unused_custom_role_through_the_authorized_route(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'نقش اولیه',
            ['reports.view'],
        );

        $role = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'نقش اولیه')
            ->first();

        $this->assertNotNull($role);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('workspaces.roles.update', [$workspace, $role->role_key]), [
                'name' => 'نقش ویرایش‌شده',
                'permissions' => ['branches.manage'],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $updated = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('role_key', $role->role_key)
            ->first();

        $this->assertSame('نقش ویرایش‌شده', $updated->name);
        $this->assertSame(
            ['branches.manage', 'branches.view'],
            json_decode((string) $updated->permissions, true, 512, JSON_THROW_ON_ERROR),
        );
    }


}