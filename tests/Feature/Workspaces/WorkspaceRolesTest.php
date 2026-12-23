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
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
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

    public function test_custom_role_names_cannot_shadow_builtin_system_roles(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        foreach (['owner', 'Admin', 'MANAGER', 'Member'] as $name) {
            try {
                app(ManageWorkspaceRoles::class)->create(
                    $workspace,
                    $tenant,
                    $owner,
                    $name,
                    ['finance.view'],
                );
                $this->fail('A custom role must not shadow a built-in system role name.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('name', $exception->errors());
            }
        }

        $this->assertDatabaseCount('workspace_roles', 0);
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

    public function test_role_delegation_resolver_rejects_custom_grants_outside_actor_permissions(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'بازبین حقوق',
            ['payroll.compensation.view'],
        );

        $restrictedRole = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'بازبین حقوق')
            ->value('role_key');

        $this->expectException(AuthorizationException::class);

        app(WorkspacePermission::class)->assertCanDelegateRole(
            (int) $tenant->getKey(),
            'manager',
            (string) $restrictedRole,
            (int) $workspace->getKey(),
        );
    }

    public function test_custom_permission_resolution_uses_explicit_tenant_even_when_current_tenant_differs(): void
    {
        [$ownerA, $tenantA, $workspaceA] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenantA);

        app(ManageWorkspaceRoles::class)->create(
            $workspaceA,
            $tenantA,
            $ownerA,
            'بازبین مالیاتی',
            ['payroll.compensation.view'],
        );

        $roleKey = DB::table('workspace_roles')
            ->where('tenant_id', $tenantA->getKey())
            ->where('workspace_id', $workspaceA->getKey())
            ->where('name', 'بازبین مالیاتی')
            ->value('role_key');

        [, $tenantB] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenantB);

        $resolver = app(WorkspacePermission::class);

        $explicitTenantPermissions = $resolver->permissionsFor(
            (string) $roleKey,
            (int) $workspaceA->getKey(),
            (int) $tenantA->getKey(),
        );

        $implicitContextPermissions = $resolver->permissionsFor(
            (string) $roleKey,
            (int) $workspaceA->getKey(),
        );

        $this->assertContains('payroll.compensation.view', $explicitTenantPermissions);
        $this->assertTrue($resolver->allows(
            (string) $roleKey,
            'payroll.compensation.view',
            (int) $workspaceA->getKey(),
            (int) $tenantA->getKey(),
        ));
        $this->assertFalse($resolver->allows(
            (string) $roleKey,
            'payroll.compensation.view',
            (int) $workspaceA->getKey(),
            (int) $tenantB->getKey(),
        ));
        $this->assertSame([], $implicitContextPermissions);

        try {
            $resolver->assert(
                (string) $roleKey,
                'payroll.compensation.view',
                (int) $workspaceA->getKey(),
                (int) $tenantA->getKey(),
            );
            $this->fail('Authorization assertions must reject a stale CurrentTenant even with an explicit target Tenant.');
        } catch (AuthorizationException $exception) {
            $this->assertStringContainsString('active Tenant context', $exception->getMessage());
        }
    }

    public function test_owner_can_update_an_assigned_custom_role_and_copy_it(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'انباردار',
            ['operations.view'],
        );

        $source = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'انباردار')
            ->first();

        $this->assertNotNull($source);

        $member = $this->addMember($tenant, $workspace, 'role-editor-member', $source->role_key);

        DB::table('workspace_invitations')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'email' => 'role-version-invite@example.test',
            'role' => $source->role_key,
            'token_hash' => hash('sha256', 'role-version-invite-token'),
            'expires_at' => now()->addDay(),
            'invited_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(ManageWorkspaceRoles::class)->update(
            $workspace,
            $tenant,
            $owner,
            $source->role_key,
            'انباردار ارشد',
            ['operations.view', 'operations.manage'],
        );

        $updated = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'انباردار ارشد')
            ->first();

        $this->assertNotNull($updated);
        $this->assertNotSame($source->role_key, $updated->role_key);
        $this->assertDatabaseMissing('workspace_roles', [
            'id' => $source->id,
            'role_key' => $source->role_key,
        ]);

        $updatedPermissions = json_decode((string) $updated->permissions, true, 512, JSON_THROW_ON_ERROR);
        $this->assertContains('operations.manage', $updatedPermissions);
        $this->assertContains('operations.view', $updatedPermissions);
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'role' => $updated->role_key,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('workspace_invitations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'email' => 'role-version-invite@example.test',
            'role' => $updated->role_key,
        ]);

        app(ManageWorkspaceRoles::class)->copy(
            $workspace,
            $tenant,
            $owner,
            $updated->role_key,
            'کپی انباردار',
        );

        $copy = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'کپی انباردار')
            ->first();

        $this->assertNotNull($copy);
        $this->assertNotSame($updated->role_key, $copy->role_key);
        $this->assertSame(
            $updatedPermissions,
            json_decode((string) $copy->permissions, true, 512, JSON_THROW_ON_ERROR),
        );
        $this->assertDatabaseHas('audit_events', [
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.role.updated',
            'subject_id' => $updated->id,
        ]);
        $history = DB::table('workspace_role_history')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('from_role_key', $source->role_key)
            ->where('to_role_key', $updated->role_key)
            ->first();

        $this->assertNotNull($history);
        $this->assertSame(
            $updatedPermissions,
            json_decode((string) $history->permissions_after, true, 512, JSON_THROW_ON_ERROR),
        );
        $this->assertSame(
            ['operations.view'],
            json_decode((string) $history->permissions_before, true, 512, JSON_THROW_ON_ERROR),
        );
        $this->assertSame('انباردار', $history->name_before);
        $this->assertSame('انباردار ارشد', $history->name_after);
        $this->assertSame((int) $owner->getKey(), (int) $history->changed_by);

        try {
            DB::table('workspace_role_history')
                ->where('id', $history->id)
                ->update(['name_after' => 'tampered']);
            $this->fail('Workspace role version history must be append-only.');
        } catch (QueryException) {
            $this->assertDatabaseHas('workspace_role_history', [
                'id' => $history->id,
                'name_after' => 'انباردار ارشد',
            ]);
        }

        try {
            DB::table('workspace_role_history')
                ->where('id', $history->id)
                ->delete();
            $this->fail('Workspace role version history must not be deleted.');
        } catch (QueryException) {
            $this->assertDatabaseHas('workspace_role_history', [
                'id' => $history->id,
            ]);
        }

        try {
            DB::table('workspaces')
                ->where('tenant_id', $tenant->getKey())
                ->where('id', $workspace->getKey())
                ->delete();
            $this->fail('Workspace deletion must not cascade away retained role history.');
        } catch (QueryException) {
            $this->assertDatabaseHas('workspaces', [
                'tenant_id' => $tenant->getKey(),
                'id' => $workspace->getKey(),
            ]);
            $this->assertDatabaseHas('workspace_role_history', [
                'id' => $history->id,
            ]);
        }
        $this->assertDatabaseHas('audit_events', [
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.role.copied',
            'subject_id' => $copy->id,
        ]);
    }

    public function test_role_version_history_is_hidden_from_members_with_view_only_permission(): void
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
        $readerKey = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'فقط مشاهده اعضا')
            ->value('role_key');
        $viewer = $this->addMember($tenant, $workspace, 'role-history-reader', (string) $readerKey);

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'نقش دارای تاریخچه',
            ['operations.view'],
        );
        $editableKey = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'نقش دارای تاریخچه')
            ->value('role_key');

        app(ManageWorkspaceRoles::class)->update(
            $workspace,
            $tenant,
            $owner,
            (string) $editableKey,
            'نقش دارای تاریخچه به‌روزشده',
            ['operations.manage'],
        );

        $this->actingAs($owner)
            ->get(route('workspaces.members.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('roleHistory', 1)
                ->where('roleHistory.0.nameBefore', 'نقش دارای تاریخچه'));

        $this->actingAs($viewer)
            ->get(route('workspaces.members.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('roleHistory', 0));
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

    public function test_owner_role_cannot_be_granted_through_standard_member_management(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        $this->assertFalse(
            app(WorkspacePermission::class)->isAssignableRole($workspace, $tenant, 'owner'),
        );

        try {
            app(ManageWorkspaceMembers::class)->add(
                $workspace,
                $tenant,
                $owner,
                'ordinary-owner-assignment@example.test',
                'owner',
            );
            $this->fail('The owner role must only be granted through an accepted ownership transfer.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('role', $exception->errors());
        }

        $member = $this->addMember($tenant, $workspace, 'ordinary-owner-update', 'member');

        try {
            app(ManageWorkspaceMembers::class)->update(
                $workspace,
                $tenant,
                $owner,
                $member,
                'owner',
                'active',
            );
            $this->fail('A standard member update must not promote a user to workspace owner.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('role', $exception->errors());
        }

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        $this->assertSame(
            1,
            DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('role', 'owner')
                ->where('status', 'active')
                ->count(),
        );
    }



    public function test_mysql_rejects_direct_owner_assignment_without_a_pending_transfer(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('MariaDB/MySQL owner assignment triggers are vendor-specific.');
        }

        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);
        $member = $this->addMember($tenant, $workspace, 'direct-owner-trigger', 'member');

        try {
            DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $member->getKey())
                ->update(['role' => 'owner']);
            $this->fail('The database must reject owner assignment without a pending ownership transfer.');
        } catch (QueryException) {
            $this->assertDatabaseHas('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $member->getKey(),
                'role' => 'member',
                'status' => 'active',
            ]);
        }
        try {
            DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $member->getKey())
                ->update(['role' => 'owner', 'status' => 'inactive']);
            $this->fail('The database must reject inactive Workspace owner assignment.');
        } catch (QueryException) {
            $this->assertDatabaseHas('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $member->getKey(),
                'role' => 'member',
                'status' => 'active',
            ]);
        }

        $inactiveOwnerCandidate = User::factory()->create();
        $tenant->users()->attach($inactiveOwnerCandidate->getKey(), ['role' => 'owner']);

        try {
            DB::table('workspace_user')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $inactiveOwnerCandidate->getKey(),
                'role' => 'owner',
                'status' => 'inactive',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('The database must reject inserting an inactive Workspace owner membership.');
        } catch (QueryException) {
            $this->assertDatabaseMissing('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $inactiveOwnerCandidate->getKey(),
            ]);
        }

    }



    public function test_mysql_prevents_active_owner_demotion_deactivation_and_deletion_without_transfer(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('MariaDB/MySQL owner lifecycle triggers are vendor-specific.');
        }

        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        app(CurrentTenant::class)->set($tenant);

        $ownerMembership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->first();

        $this->assertNotNull($ownerMembership);

        try {
            DB::table('workspace_user')
                ->where('id', $ownerMembership->id)
                ->update(['role' => 'manager']);
            $this->fail('An active owner must not be demoted without a valid ownership transfer.');
        } catch (QueryException) {
            $this->assertDatabaseHas('workspace_user', [
                'id' => $ownerMembership->id,
                'role' => 'owner',
                'status' => 'active',
            ]);
        }

        try {
            DB::table('workspace_user')
                ->where('id', $ownerMembership->id)
                ->update(['status' => 'inactive']);
            $this->fail('An active owner must not be deactivated through a direct membership update.');
        } catch (QueryException) {
            $this->assertDatabaseHas('workspace_user', [
                'id' => $ownerMembership->id,
                'role' => 'owner',
                'status' => 'active',
            ]);
        }

        try {
            DB::table('workspace_user')
                ->where('id', $ownerMembership->id)
                ->delete();
            $this->fail('An active owner membership must not be deleted directly.');
        } catch (QueryException) {
            $this->assertDatabaseHas('workspace_user', [
                'id' => $ownerMembership->id,
                'role' => 'owner',
                'status' => 'active',
            ]);
        }

        $replacementAccount = User::factory()->create();
        $tenant->users()->attach($replacementAccount->getKey(), ['role' => 'member']);

        try {
            DB::table('workspace_user')
                ->where('id', $ownerMembership->id)
                ->update(['user_id' => $replacementAccount->getKey()]);
            $this->fail('An active Workspace owner membership must not be rebound to another account.');
        } catch (QueryException) {
            $this->assertDatabaseHas('workspace_user', [
                'id' => $ownerMembership->id,
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $owner->getKey(),
                'role' => 'owner',
                'status' => 'active',
            ]);
            $this->assertDatabaseMissing('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $replacementAccount->getKey(),
            ]);
        }
    }


}
