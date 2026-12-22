<?php

namespace Tests\Unit\Workspaces;

use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspacePermissionCatalog;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WorkspacePermissionTest extends TestCase
{
    public function test_owner_has_all_platform_workspace_permissions(): void
    {
        $permissions = new WorkspacePermission;

        foreach ([
            'workspace.manage',
            'members.manage',
            'branches.manage',
            'finance.manage',
            'operations.manage',
            'restaurant.manage',
            'gaming.manage',
            'gaming.configuration.manage',
            'gaming.payments.receive',
            'audit.view',
            'subscription.manage',
        ] as $permission) {
            $this->assertTrue($permissions->allows('owner', $permission), $permission);
        }
    }

    public function test_manager_can_manage_day_to_day_modules_but_not_workspace_ownership(): void
    {
        $permissions = new WorkspacePermission;

        foreach (['finance.manage', 'operations.manage', 'restaurant.manage', 'gaming.manage', 'gaming.configuration.manage', 'gaming.payments.receive', 'reports.view'] as $permission) {
            $this->assertTrue($permissions->allows('manager', $permission), $permission);
        }

        foreach (['workspace.manage', 'members.manage', 'branches.manage', 'subscription.manage', 'audit.view'] as $permission) {
            $this->assertFalse($permissions->allows('manager', $permission), $permission);
        }
    }

    public function test_member_is_read_only_for_operational_areas_and_cannot_access_financial_data(): void
    {
        $permissions = new WorkspacePermission;

        $this->assertTrue($permissions->allows('member', 'workspace.view'));
        $this->assertTrue($permissions->allows('member', 'branches.view'));
        $this->assertTrue($permissions->allows('member', 'operations.view'));
        $this->assertTrue($permissions->allows('member', 'restaurant.view'));
        $this->assertTrue($permissions->allows('member', 'gaming.view'));

        foreach (['finance.view', 'finance.manage', 'operations.manage', 'restaurant.manage', 'gaming.manage', 'gaming.configuration.manage', 'gaming.payments.receive', 'reports.view'] as $permission) {
            $this->assertFalse($permissions->allows('member', $permission), $permission);
        }
    }

    public function test_store_and_hospitality_permissions_are_module_specific(): void
    {
        $permissions = new WorkspacePermission;

        foreach (['store.view', 'hospitality.view'] as $permission) {
            $this->assertTrue($permissions->allows('member', $permission), $permission);
        }

        foreach (['store.manage', 'hospitality.manage', 'finance.view', 'members.manage'] as $permission) {
            $this->assertFalse($permissions->allows('member', $permission), $permission);
        }

        foreach (['store.manage', 'hospitality.manage'] as $permission) {
            $this->assertTrue($permissions->allows('manager', $permission), $permission);
        }
    }

    public function test_custom_role_catalog_exposes_module_permissions_but_not_privileged_controls(): void
    {
        $catalog = new WorkspacePermissionCatalog;
        $assignable = $catalog->assignableKeys();

        foreach ([
            'store.view',
            'store.manage',
            'hospitality.view',
            'hospitality.manage',
            'restaurant.manage',
            'gaming.manage',
            'gaming.configuration.manage',
            'gaming.payments.receive',
            'finance.manage',
            'operations.manage',
        ] as $permission) {
            $this->assertContains($permission, $assignable);
        }

        foreach (['workspace.manage', 'members.manage', 'subscription.manage', 'audit.view'] as $permission) {
            $this->assertNotContains($permission, $assignable);
        }
    }

    public function test_locked_custom_role_permissions_are_filtered_to_assignable_grants(): void
    {
        $permissions = new WorkspacePermission;

        $resolved = $permissions->permissionsFromLockedCustomRole((object) [
            'permissions' => json_encode([
                'workspace.view',
                'members.view',
                'members.manage',
                'subscription.manage',
                'audit.view',
                'not-a-real-permission',
            ], JSON_THROW_ON_ERROR),
        ]);

        $this->assertSame(['workspace.view', 'members.view'], $resolved);
    }

    public function test_every_custom_role_permission_is_within_the_builtin_admin_delegation_ceiling(): void
    {
        $catalog = new WorkspacePermissionCatalog;
        $permissions = new WorkspacePermission;

        $assignable = $catalog->assignableKeys();
        $adminGrants = $permissions->permissionsFor('admin');

        $this->assertNotEmpty($assignable);
        $this->assertSame(
            [],
            array_values(array_diff($assignable, $adminGrants)),
            'Custom roles must never delegate a permission the built-in administrator cannot exercise.',
        );
    }

    public function test_custom_manage_permissions_automatically_include_the_matching_read_permission(): void
    {
        $catalog = new WorkspacePermissionCatalog;

        $normalized = $catalog->normalize([
            'store.manage',
            'finance.manage',
            'branches.manage',
            'hospitality.manage',
        ]);

        foreach ([
            'store.view',
            'finance.view',
            'branches.view',
            'hospitality.view',
        ] as $readPermission) {
            $this->assertContains($readPermission, $normalized);
        }
    }

    public function test_procurement_action_permissions_also_grant_read_visibility(): void
    {
        $catalog = new WorkspacePermissionCatalog;

        foreach ([
            'procurement.request',
            'procurement.approve',
            'procurement.evaluate',
        ] as $permission) {
            $normalized = $catalog->normalize([$permission]);

            $this->assertContains($permission, $normalized);
            $this->assertContains('procurement.view', $normalized);
        }
    }

    public function test_gaming_invoice_receipt_permission_requires_day_to_day_gaming_access(): void
    {
        $this->expectException(ValidationException::class);

        (new WorkspacePermissionCatalog)->normalize([
            'gaming.payments.receive',
        ]);
    }

    public function test_gaming_configuration_permission_requires_day_to_day_gaming_access(): void
    {
        $this->expectException(ValidationException::class);

        (new WorkspacePermissionCatalog)->normalize([
            'gaming.configuration.manage',
        ]);
    }

    public function test_unknown_roles_fail_closed(): void
    {
        $permissions = new WorkspacePermission;

        $this->assertSame([], $permissions->permissionsFor('custom'));
        $this->assertFalse($permissions->allows('custom', 'operations.view'));
        $this->assertFalse($permissions->allows(null, 'workspace.view'));
    }
}
