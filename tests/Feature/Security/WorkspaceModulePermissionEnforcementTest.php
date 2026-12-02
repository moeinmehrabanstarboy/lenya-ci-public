<?php

namespace Tests\Feature\Security;

use App\Models\Plan;
use App\Models\User;
use App\Services\Hospitality\HospitalityService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageWorkspaceMembers;
use App\Services\Workspaces\ManageWorkspaceRoles;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkspaceModulePermissionEnforcementTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_view_permission_does_not_grant_store_mutations(): void
    {
        [$owner, $tenant, $workspace] = $this->workspace('retail');
        app(CurrentTenant::class)->set($tenant);

        $role = $this->createRole($owner, $tenant, $workspace, 'فروشنده مشاهده‌گر', ['store.view']);
        $member = $this->assignRole($owner, $tenant, $workspace, 'store-viewer', $role);

        $page = app(SharedOperationsService::class)->pageData(
            $workspace->getKey(),
            $member,
            'inventory',
        );

        $this->assertFalse($page['canManage']);
        $this->assertFalse($page['canManageInventory']);

        try {
            app(SharedOperationsService::class)->storeParty($workspace->getKey(), $member, [
                'name' => 'ثبت غیرمجاز',
                'type' => 'customer',
            ]);

            $this->fail('store.view must not authorize store writes.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('operations_parties', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'name' => 'ثبت غیرمجاز',
            ]);
        }
    }

    public function test_store_manage_permission_authorizes_store_mutations_without_finance_access(): void
    {
        [$owner, $tenant, $workspace] = $this->workspace('retail');
        app(CurrentTenant::class)->set($tenant);

        $role = $this->createRole($owner, $tenant, $workspace, 'مدیر فروشگاه', ['store.manage']);
        $member = $this->assignRole($owner, $tenant, $workspace, 'store-manager', $role);

        app(SharedOperationsService::class)->storeParty($workspace->getKey(), $member, [
            'name' => 'مشتری مجاز',
            'type' => 'customer',
        ]);

        $this->assertDatabaseHas('operations_parties', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'مشتری مجاز',
        ]);

        $this->assertFalse(app(\App\Support\Workspaces\WorkspacePermission::class)->allows(
            $role,
            'finance.manage',
        ));
    }

    public function test_hospitality_view_and_manage_permissions_are_separate(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->workspace('hospitality');
        app(CurrentTenant::class)->set($tenant);

        $viewRole = $this->createRole($owner, $tenant, $workspace, 'پذیرش‌گر مشاهده‌گر', ['hospitality.view']);
        $viewer = $this->assignRole($owner, $tenant, $workspace, 'hospitality-viewer', $viewRole);

        $page = app(HospitalityService::class)->pageData(
            $workspace->getKey(),
            $branch->getKey(),
            $viewer,
        );

        $this->assertFalse($page['canManage']);

        try {
            app(HospitalityService::class)->createRoomType(
                $workspace->getKey(),
                $branch->getKey(),
                $viewer,
                [
                    'code' => 'VIEW-ONLY',
                    'name' => 'نباید ایجاد شود',
                    'capacity' => 2,
                ],
            );

            $this->fail('hospitality.view must not authorize room-type creation.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('hospitality_room_types', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'code' => 'VIEW-ONLY',
            ]);
        }

        $manageRole = $this->createRole($owner, $tenant, $workspace, 'مدیر اقامتگاه', ['hospitality.manage']);
        $manager = $this->assignRole($owner, $tenant, $workspace, 'hospitality-manager', $manageRole);

        app(HospitalityService::class)->createRoomType(
            $workspace->getKey(),
            $branch->getKey(),
            $manager,
            [
                'code' => 'MANAGED-ROOM',
                'name' => 'اتاق مدیریتی',
                'capacity' => 2,
            ],
        );

        $this->assertDatabaseHas('hospitality_room_types', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'MANAGED-ROOM',
        ]);
    }

    private function workspace(string $businessType): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);
        app(CurrentTenant::class)->set($tenant);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای دسترسی ماژول'],
            ['name' => 'سازمان دسترسی ماژول', 'business_type' => $businessType],
        );

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی',
            'code' => 'MODULE-MAIN',
            'status' => 'active',
        ]);

        return [$owner, $tenant, $workspace, $branch];
    }

    private function createRole($owner, $tenant, $workspace, string $name, array $permissions): string
    {
        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            $name,
            $permissions,
        );

        return (string) \Illuminate\Support\Facades\DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', $name)
            ->value('role_key');
    }

    private function assignRole($owner, $tenant, $workspace, string $suffix, string $role): User
    {
        $member = User::factory()->create([
            'email' => $suffix.'@example.test',
        ]);

        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        app(ManageWorkspaceMembers::class)->update(
            $workspace,
            $tenant,
            $owner,
            $member,
            $role,
            'active',
        );

        return $member;
    }
}
