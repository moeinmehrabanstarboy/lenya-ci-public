<?php

namespace Tests\Feature\Procurement;

use App\Models\Plan;
use App\Models\User;
use App\Services\Procurement\WorkspaceProcurementService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProcurementPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_procurement_schema_and_named_routes_are_registered(): void
    {
        foreach ([
            'procurement_approval_policies',
            'procurement_requests',
            'procurement_request_items',
            'procurement_approval_steps',
            'procurement_events',
            'procurement_supplier_quotes',
            'procurement_supplier_quote_items',
            'procurement_budget_commitments',
        ] as $table) {
            $this->assertTrue(
                DB::getSchemaBuilder()->hasTable($table),
                "Expected {$table} to be migrated.",
            );
        }

        foreach ([
            'workspaces.procurement.index',
            'workspaces.procurement.policy.update',
            'workspaces.procurement.requests.store',
            'workspaces.procurement.requests.update',
            'workspaces.procurement.requests.submit',
            'workspaces.procurement.requests.decide',
            'workspaces.procurement.requests.cancel',
            'workspaces.procurement.quotes.store',
            'workspaces.procurement.quotes.award',
            'workspaces.procurement.requests.convert',
        ] as $routeName) {
            $this->assertTrue(Route::has($routeName), "Expected route {$routeName} to exist.");
        }
    }

    public function test_workspace_policy_versions_are_immutable_and_only_one_is_active(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace();

        $service = app(WorkspaceProcurementService::class);
        $firstVersion = $service->configurePolicy($workspace, $owner, [
            'approval_steps' => [['role' => 'manager']],
            'require_budget' => true,
        ]);
        $secondVersion = $service->configurePolicy($workspace, $owner, [
            'approval_steps' => [['role' => 'admin'], ['role' => 'manager']],
            'require_budget' => false,
        ]);

        $this->assertSame(1, $firstVersion);
        $this->assertSame(2, $secondVersion);
        $this->assertDatabaseHas('procurement_approval_policies', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'version' => 1,
            'is_active' => false,
            'require_budget' => true,
        ]);
        $this->assertDatabaseHas('procurement_approval_policies', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'version' => 2,
            'is_active' => true,
            'require_budget' => false,
        ]);
        $this->assertSame(
            1,
            DB::table('procurement_approval_policies')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->count(),
        );
    }

    public function test_procurement_read_model_loads_for_an_authorized_empty_workspace(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace();

        $payload = app(WorkspaceProcurementService::class)->pageData($workspace, $owner);

        $this->assertSame((int) $workspace->getKey(), $payload['workspace']['id']);
        $this->assertCount(0, $payload['requests']);
        $this->assertTrue($payload['permissions']['canRequest']);
        $this->assertTrue($payload['permissions']['canApprove']);
        $this->assertTrue($payload['permissions']['canManage']);
        $this->assertContains(
            'manager',
            array_column($payload['approvalRoles']->all(), 'role'),
        );
        $this->assertSame((int) $tenant->getKey(), app(CurrentTenant::class)->id());
    }

    public function test_request_creation_rejects_a_warehouse_outside_the_workspace(): void
    {
        [$owner, , $workspace] = $this->businessWorkspace();

        try {
            app(WorkspaceProcurementService::class)->createDraft($workspace, $owner, [
                'warehouse_id' => 999999,
                'required_by' => now()->addWeek()->toDateString(),
                'purpose' => 'درخواست آزمایشی',
                'justification' => 'انبار خارج از فضای کاری نباید پذیرفته شود.',
                'items' => [[
                    'product_id' => 1,
                    'unit_id' => 1,
                    'quantity' => '1.0000',
                    'estimated_unit_price' => '10.0000',
                ]],
            ]);
            $this->fail('A warehouse outside the Workspace must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('warehouse_id', $exception->errors());
        }

        $this->assertDatabaseCount('procurement_requests', 0);
    }

    public function test_a_foreign_tenant_cannot_read_or_configure_another_workspace(): void
    {
        [$owner, , $workspace] = $this->businessWorkspace();
        [$foreignOwner, $foreignTenant] = $this->businessWorkspace();

        app(CurrentTenant::class)->set($foreignTenant);

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        app(WorkspaceProcurementService::class)->configurePolicy($workspace, $foreignOwner, [
            'approval_steps' => [['role' => 'manager']],
            'require_budget' => false,
        ]);
    }

    /**
     * @return array{0: User, 1: \App\Models\Tenant, 2: \App\Models\Workspace}
     */
    private function businessWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری تدارکات'],
            [
                'name' => 'سازمان تدارکات',
                'business_type' => 'retail',
            ],
        );

        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }
}
