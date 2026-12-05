<?php

namespace Tests\Unit\Workspaces;

use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspacePermissionCatalog;
use PHPUnit\Framework\TestCase;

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
            'payroll.manage',
            'payroll.compensation.view',
            'tax_invoices.manage',
            'cheques.manage',
            'operations.manage',
            'restaurant.manage',
            'gaming.manage',
            'audit.view',
            'subscription.manage',
        ] as $permission) {
            $this->assertTrue($permissions->allows('owner', $permission), $permission);
        }

        $this->assertTrue($permissions->allows('admin', 'payroll.compensation.view'));
    }

    public function test_manager_can_manage_day_to_day_modules_but_not_workspace_ownership(): void
    {
        $permissions = new WorkspacePermission;

        foreach ([
            'finance.manage', 'tax_invoices.view', 'tax_invoices.manage',
            'cheques.view', 'cheques.manage', 'operations.manage',
            'restaurant.manage', 'gaming.manage', 'reports.view',
        ] as $permission) {
            $this->assertTrue($permissions->allows('manager', $permission), $permission);
        }

        foreach ([
            'workspace.manage', 'members.manage', 'branches.manage',
            'subscription.manage', 'audit.view', 'payroll.view', 'payroll.compensation.view', 'payroll.manage',
        ] as $permission) {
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

        foreach ([
            'finance.view', 'finance.manage', 'payroll.view', 'payroll.compensation.view', 'payroll.manage',
            'tax_invoices.view', 'tax_invoices.manage', 'cheques.view', 'cheques.manage',
            'operations.manage', 'restaurant.manage', 'gaming.manage', 'reports.view',
        ] as $permission) {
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
            'store.view', 'store.manage',
            'hospitality.view', 'hospitality.manage',
            'restaurant.manage', 'gaming.manage',
            'finance.manage', 'operations.manage',
            'payroll.view', 'payroll.compensation.view', 'payroll.manage',
            'tax_invoices.view', 'tax_invoices.manage',
            'cheques.view', 'cheques.manage',
        ] as $permission) {
            $this->assertContains($permission, $assignable);
        }

        foreach (['workspace.manage', 'members.manage', 'subscription.manage', 'audit.view'] as $permission) {
            $this->assertNotContains($permission, $assignable);
        }
    }

    public function test_custom_manage_permissions_automatically_include_the_matching_read_permission(): void
    {
        $catalog = new WorkspacePermissionCatalog;

        $normalized = $catalog->normalize([
            'store.manage',
            'finance.manage',
            'branches.manage',
            'hospitality.manage',
            'payroll.manage',
            'tax_invoices.manage',
            'cheques.manage',
        ]);

        foreach ([
            'store.view', 'finance.view', 'branches.view', 'hospitality.view',
            'payroll.view', 'tax_invoices.view', 'cheques.view',
        ] as $readPermission) {
            $this->assertContains($readPermission, $normalized);
        }
    }

    public function test_payroll_compensation_visibility_is_separate_and_manage_implies_full_payroll_access(): void
    {
        $catalog = new WorkspacePermissionCatalog;

        $payrollView = $catalog->normalize(['payroll.view']);
        $this->assertContains('payroll.view', $payrollView);
        $this->assertNotContains('payroll.compensation.view', $payrollView);

        $compensationView = $catalog->normalize(['payroll.compensation.view']);
        $this->assertContains('payroll.view', $compensationView);
        $this->assertContains('payroll.compensation.view', $compensationView);

        $payrollManager = $catalog->normalize(['payroll.manage']);
        $this->assertContains('payroll.view', $payrollManager);
        $this->assertContains('payroll.compensation.view', $payrollManager);
    }

    public function test_unknown_roles_fail_closed(): void
    {
        $permissions = new WorkspacePermission;

        $this->assertSame([], $permissions->permissionsFor('custom'));
        $this->assertFalse($permissions->allows('custom', 'operations.view'));
        $this->assertFalse($permissions->allows(null, 'workspace.view'));
    }
}
