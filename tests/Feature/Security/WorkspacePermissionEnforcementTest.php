<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Gaming\GamingCenterService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Restaurant\RestaurantService;
use App\Services\Tenancy\ManageTenantMembers;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WorkspacePermissionEnforcementTest extends TestCase
{
    use RefreshDatabase;

    public function test_inactive_tenant_membership_cannot_manage_workspace_with_stale_active_workspace_membership(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('retail');
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'admin',
            'status' => 'active',
        ]);

        app(CurrentTenant::class)->set($tenant);
        app(ManageTenantMembers::class)->updateStatus($owner, $member, 'inactive');

        $this->expectException(AuthorizationException::class);

        app(WorkspaceAuthorization::class)->assertCanManage(
            $workspace,
            $tenant,
            $member,
        );
    }

    public function test_custom_workspace_role_permissions_are_scoped_to_their_workspace(): void
    {
        [$owner, $tenant, $workspaceA] = $this->createBusinessWorkspace('gaming_center');

        $workspaceB = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای دوم مجوزسنجی'],
            [
                'name' => 'سازمان دوم مجوزسنجی',
                'business_type' => 'gaming_center',
            ],
        );

        $roleKey = 'workspace-a-finance-viewer';
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceA->getKey(),
            'role_key' => $roleKey,
            'name' => 'مشاهده‌گر مالی فضای اول',
            'permissions' => json_encode(['finance.view', 'gaming.view'], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $permissions = app(WorkspacePermission::class);

        $this->assertTrue($permissions->allows($roleKey, 'finance.view', (int) $workspaceA->getKey()));
        $this->assertTrue($permissions->allows($roleKey, 'gaming.view', (int) $workspaceA->getKey()));
        $this->assertFalse($permissions->allows($roleKey, 'finance.view', (int) $workspaceB->getKey()));
        $this->assertFalse($permissions->allows($roleKey, 'gaming.view', (int) $workspaceB->getKey()));
        $this->assertSame([], $permissions->permissionsFor($roleKey, (int) $workspaceB->getKey()));

        try {
            $permissions->assert($roleKey, 'finance.view', (int) $workspaceB->getKey());
            $this->fail('A custom role from another Workspace must not grant financial access.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }
    }

    public function test_unknown_active_workspace_role_cannot_read_shared_operations(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('retail');
        $unknownRoleUser = $this->attachUnknownWorkspaceRole($tenant, $workspace);

        app(CurrentTenant::class)->set($tenant);

        $this->expectException(AuthorizationException::class);

        app(SharedOperationsService::class)->pageData(
            $workspace->getKey(),
            $unknownRoleUser,
            'parties',
        );
    }

    public function test_unknown_active_workspace_role_cannot_read_restaurant_data(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('restaurant');
        $branch = app(CreateBranch::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'شعبه اصلی',
                'code' => 'MAIN',
                'status' => 'active',
            ],
        );
        $unknownRoleUser = $this->attachUnknownWorkspaceRole($tenant, $workspace);

        app(CurrentTenant::class)->set($tenant);

        $this->expectException(AuthorizationException::class);

        app(RestaurantService::class)->pageData(
            $workspace->getKey(),
            $branch->getKey(),
            $unknownRoleUser,
        );
    }

    public function test_unknown_active_workspace_role_cannot_read_gaming_data(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('gaming_center');
        $branch = app(CreateBranch::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'شعبه اصلی',
                'code' => 'MAIN',
                'status' => 'active',
            ],
        );
        $unknownRoleUser = $this->attachUnknownWorkspaceRole($tenant, $workspace);

        app(CurrentTenant::class)->set($tenant);

        $this->expectException(AuthorizationException::class);

        app(GamingCenterService::class)->pageData(
            $workspace->getKey(),
            $branch->getKey(),
            $unknownRoleUser,
        );
    }

    public function test_workspace_member_can_read_gaming_data_but_cannot_manage_stations_or_sessions(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('gaming_center');
        $branch = app(CreateBranch::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'شعبه اصلی',
                'code' => 'MAIN',
                'status' => 'active',
            ],
        );

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.gaming.stations.store', [
                $workspace->getKey(),
                $branch->getKey(),
            ]), [
                'idempotency_key' => 'gaming-permission-station-0001',
                'code' => 'PC-01',
                'name' => 'ایستگاه اول',
                'device_type' => 'pc',
                'capacity' => 1,
            ])->assertRedirect()->assertSessionHasNoErrors();

        $station = DB::table('gaming_stations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->firstOrFail();

        app(CurrentTenant::class)->set($tenant);
        $currency = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency');
        $tariffId = app(GamingCenterService::class)->createTariff(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            [
                'code' => 'PC-HOURLY',
                'name' => 'تعرفه ساعتی رایانه',
                'device_type' => 'pc',
                'rate_amount' => '10.0000',
                'currency' => $currency,
                'billing_unit_minutes' => 60,
                'minimum_units' => 1,
                'idempotency_key' => 'gaming-permission-tariff-0001',
            ],
        );

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.gaming.data', [
                $workspace->getKey(),
                $branch->getKey(),
            ]))
            ->assertOk()
            ->assertJsonPath('workspace.id', $workspace->getKey())
            ->assertJsonPath('branch.id', $branch->getKey());

        $this->post(route('workspaces.gaming.stations.store', [
            $workspace->getKey(),
            $branch->getKey(),
        ]), [
            'idempotency_key' => 'gaming-permission-denied-0001',
            'code' => 'PC-02',
            'name' => 'ایستگاه غیرمجاز',
            'device_type' => 'pc',
            'capacity' => 1,
        ])->assertForbidden();

        $this->post(route('workspaces.gaming.sessions.start', [
            $workspace->getKey(),
            $branch->getKey(),
            $station->id,
        ]), [
            'tariff_id' => $tariffId,
            'idempotency_key' => 'gaming-member-start-session-0001',
        ])->assertForbidden();

        $this->assertDatabaseCount('gaming_stations', 1);
        $this->assertDatabaseCount('gaming_sessions', 0);
    }

    public function test_workspace_wide_integration_navigation_is_hidden_from_branch_assigned_members(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('retail');
        $branch = app(CreateBranch::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'شعبه اعضای محدود',
                'code' => 'BRANCH-01',
                'status' => 'active',
            ],
        );

        $member = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($member);
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'employee',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(CurrentTenant::class)->set($tenant);

        $ownerRequest = Request::create('/dashboard');
        $ownerRequest->setUserResolver(fn () => $owner);
        $ownerRequest->setLaravelSession(app('session')->driver());
        $ownerShared = app(HandleInertiaRequests::class)->share($ownerRequest);
        $ownerWorkspace = collect($ownerShared['tenancy']['workspaces'])
            ->firstWhere('id', $workspace->getKey());

        $memberRequest = Request::create('/dashboard');
        $memberRequest->setUserResolver(fn () => $member);
        $memberRequest->setLaravelSession(app('session')->driver());
        $memberShared = app(HandleInertiaRequests::class)->share($memberRequest);
        $memberWorkspace = collect($memberShared['tenancy']['workspaces'])
            ->firstWhere('id', $workspace->getKey());

        $this->assertIsArray($ownerWorkspace);
        $this->assertIsArray($memberWorkspace);
        $this->assertTrue($ownerWorkspace['canUseWorkspaceWideOperations']);
        $this->assertTrue($memberWorkspace['canReadOperations']);
        $this->assertFalse($memberWorkspace['canUseWorkspaceWideOperations']);
    }

    public function test_unknown_active_workspace_role_is_not_shared_as_a_module_read_capability(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('retail');
        $unknownRoleUser = $this->attachUnknownWorkspaceRole($tenant, $workspace);

        app(CurrentTenant::class)->set($tenant);

        $request = Request::create('/dashboard');
        $request->setUserResolver(fn () => $unknownRoleUser);
        $request->setLaravelSession(app('session')->driver());

        $shared = app(HandleInertiaRequests::class)->share($request);
        $workspaceData = collect($shared['tenancy']['workspaces'])
            ->firstWhere('id', $workspace->getKey());

        $this->assertIsArray($workspaceData);
        $this->assertFalse($workspaceData['canReadOperations']);
        $this->assertFalse($workspaceData['canUseWorkspaceWideOperations']);
        $this->assertFalse($workspaceData['canReadStore']);
        $this->assertFalse($workspaceData['canViewFinancialAccounts']);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function createBusinessWorkspace(string $businessType): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای مجوزسنجی'],
            [
                'name' => 'سازمان مجوزسنجی',
                'business_type' => $businessType,
            ],
        );

        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    private function attachUnknownWorkspaceRole(
        Tenant $tenant,
        Workspace $workspace,
    ): User {
        $user = User::factory()->create();

        $tenant->users()->attach($user->getKey(), [
            'role' => 'member',
        ]);

        $roleKey = 'legacy-empty-'.$user->getKey();
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $roleKey,
            'name' => 'Legacy role '.$user->getKey(),
            'permissions' => json_encode([], JSON_THROW_ON_ERROR),
            'created_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $workspace->users()->attach($user->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => $roleKey,
            'status' => 'active',
        ]);

        return $user;
    }
}
