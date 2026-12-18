<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\PayrollActionToolProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\PayrollComponent;
use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PayrollActionToolProviderTest extends TestCase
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

    public function test_payroll_time_entry_action_is_approved_and_preview_does_not_create_records(): void
    {
        [, $tenant, $workspace, $context] = $this->createBusinessContext();
        $provider = app(PayrollActionToolProvider::class);
        $definitions = $provider->definitions($context);

        $this->assertCount(2, $definitions);
        $this->assertSame('payroll.time_entry.create', $definitions[0]['key']);
        $registryKeys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertContains('payroll.time_entry.create', $registryKeys);
        $this->assertSame(['payroll.manage'], $definitions[0]['permissions']);
        $this->assertSame('payroll_sensitive', $definitions[0]['sensitivity']);
        $this->assertTrue($definitions[0]['requires_approval']);

        $preview = app(ToolRegistry::class)->preview('payroll.time_entry.create', [
            'period_id' => 1,
            'employee_id' => 1,
            'entry_type' => 'attendance',
            'entry_date' => '2027-01-02',
            'minutes' => 480,
        ], $context);

        $this->assertSame('payroll.time_entry.create', $preview['operation']);
        $this->assertSame($workspace->name, $preview['workspace_name']);
        $this->assertStringNotContainsString('guest_name', json_encode($preview, JSON_THROW_ON_ERROR));

        $this->assertSame(0, DB::table('payroll_time_entries')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count());
        $this->assertSame(0, DB::table('ai_action_runs')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count());
    }


    public function test_payroll_component_directory_omits_default_amount_and_sensitive_calculation_fields(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();

        PayrollComponent::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => null,
            'code' => 'BASE_EARNING',
            'name' => 'حقوق پایه',
            'line_type' => 'earning',
            'default_amount' => '250000.0000',
            'is_taxable' => true,
            'is_insurable' => true,
            'is_active' => true,
            'display_order' => 1,
            'created_by' => $owner->getKey(),
        ]);

        $keys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertContains('workspace.payroll.components.read', $keys);

        $result = app(ToolRegistry::class)->preview(
            'workspace.payroll.components.read',
            [],
            $context,
        );

        $this->assertSame(1, $result['total']);
        $this->assertFalse($result['truncated']);
        $this->assertCount(1, $result['components']);
        $this->assertSame('BASE_EARNING', $result['components'][0]['code']);
        $this->assertSame('حقوق پایه', $result['components'][0]['name']);
        $this->assertSame('earning', $result['components'][0]['line_type']);
        $this->assertSame('همه شعب', $result['components'][0]['branch_name']);

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach (['250000.0000', 'default_amount', 'is_taxable', 'is_insurable', 'employee_id'] as $sensitiveField) {
            $this->assertStringNotContainsString($sensitiveField, $encoded);
        }
    }

    public function test_payroll_write_tool_is_filtered_for_members_without_payroll_manage(): void
    {
        [, $tenant, $workspace, $context] = $this->createBusinessContext();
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

        $this->assertNotContains('payroll.time_entry.create', $keys);
    }

    /** @return array{0: User, 1: object, 2: object, 3: array<string, mixed>} */
    private function createBusinessContext(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری حقوق', 'workspace_profile' => 'commercial.retail'],
            ['name' => 'سازمان حقوق', 'business_type' => 'retail'],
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
