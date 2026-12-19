<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\ManufacturingActionToolProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ManufacturingActionToolProviderTest extends TestCase
{
    use RefreshDatabase;

    private CurrentWorkspace $workspaceContext;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(CurrentTenant::class, new CurrentTenant);
        $this->workspaceContext = new CurrentWorkspace;
        app()->instance(CurrentWorkspace::class, $this->workspaceContext);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_manufacturing_setup_and_draft_actions_are_profile_scoped_and_preview_only(): void
    {
        [, $tenant, $workspace, $context] = $this->createFactoryContext();
        $provider = app(ManufacturingActionToolProvider::class);
        $definitions = $provider->definitions($context);
        $keys = array_column($definitions, 'key');

        $this->assertSame([
            'manufacturing.work_center.create',
            'manufacturing.work_station.create',
            'manufacturing.bom.draft.create',
            'manufacturing.production_order.draft.create',
            'manufacturing.production_order.schedule',
            'manufacturing.production_order.materials.reserve',
            'manufacturing.production_order.transition',
            'manufacturing.production_order.complete',
            'manufacturing.production_order.material.consume',
            'manufacturing.production_order.output.record',
            'manufacturing.production_order.operation.transition',
            'manufacturing.bom.operation.draft.create',
        ], $keys);
        $this->assertSame(
            ['manufacturing.view', 'manufacturing.manage'],
            $definitions[4]['permissions'],
        );
        $this->assertSame(
            ['manufacturing.view', 'manufacturing.manage'],
            $definitions[11]['permissions'],
        );
        $this->assertSame(
            ['manufacturing.view', 'manufacturing.manage', 'finance.manage'],
            $definitions[7]['permissions'],
        );
        $registryKeys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertContains('manufacturing.work_center.create', $registryKeys);
        $this->assertContains('manufacturing.production_order.draft.create', $registryKeys);

        $cases = [
            ['manufacturing.work_center.create', ['name' => 'خط تولید A']],
            ['manufacturing.work_station.create', ['center_id' => 1, 'name' => 'ایستگاه برش']],
            ['manufacturing.bom.draft.create', ['product_id' => 1, 'items' => [['product_id' => 2, 'quantity' => '1']]]],
            ['manufacturing.production_order.draft.create', ['product_id' => 1, 'bom_id' => 1, 'warehouse_id' => 1, 'planned_quantity' => '10']],
        ];

        foreach ($cases as [$key, $arguments]) {
            $preview = app(ToolRegistry::class)->preview($key, $arguments, $context);
            $this->assertSame($key, $preview['operation']);
            $this->assertSame($workspace->name, $preview['workspace_name']);
            $this->assertNotSame('', $preview['subject_name']);
        }

        $this->assertSame(0, DB::table('manufacturing_work_centers')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count());
        $this->assertSame(0, DB::table('manufacturing_boms')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count());
        $this->assertSame(0, DB::table('manufacturing_production_orders')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count());
        $this->assertSame(0, DB::table('ai_action_runs')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count());
    }

    public function test_manufacturing_write_tools_are_filtered_for_members_without_manage_permission(): void
    {
        [, $tenant, $workspace, $context] = $this->createFactoryContext();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $keys = array_column(app(ToolRegistry::class)->availableTo([
            ...$context,
            'user' => $member,
        ]), 'key');

        $this->assertNotContains('manufacturing.work_center.create', $keys);
        $this->assertNotContains('manufacturing.bom.draft.create', $keys);
        $this->assertNotContains('manufacturing.production_order.draft.create', $keys);
        foreach ([
            'manufacturing.production_order.schedule',
            'manufacturing.production_order.materials.reserve',
            'manufacturing.production_order.transition',
            'manufacturing.production_order.complete',
            'manufacturing.production_order.material.consume',
            'manufacturing.production_order.output.record',
            'manufacturing.production_order.operation.transition',
        ] as $toolKey) {
            $this->assertNotContains($toolKey, $keys);
        }
    }

    /** @return array{0: User, 1: object, 2: object, 3: array<string, mixed>} */
    private function createFactoryContext(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری تولید', 'workspace_profile' => 'industrial.factory'],
            ['name' => 'سازمان تولید', 'industry_type' => 'factory'],
        );
        $this->workspaceContext->set($workspace);

        return [
            $owner,
            $tenant,
            $workspace,
            [
                'user' => $owner,
                'tenant' => $tenant,
                'workspace' => $workspace,
                'tenant_id' => (int) $tenant->getKey(),
                'workspace_id' => (int) $workspace->getKey(),
                'conversation_scope' => 'workspace',
            ],
        ];
    }
}
