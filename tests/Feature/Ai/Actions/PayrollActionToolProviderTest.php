<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\PayrollActionToolProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\PayrollComponent;
use App\Models\PayrollContract;
use App\Models\PayrollEmployee;
use App\Models\WorkspaceRole;
use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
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

        $this->assertCount(4, $definitions);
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

    public function test_employee_directory_and_details_separate_basic_compensation_and_personal_permissions(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['currency']);

        $employee = PayrollEmployee::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => null,
            'cost_center_id' => null,
            'employee_code' => 'EMP-READ-001',
            'full_name' => 'کارمند نمونه',
            'national_id' => '1234567890',
            'mobile_phone' => '+989121234567',
            'work_email' => 'employee@example.test',
            'birth_date' => '1990-04-12',
            'hired_at' => '2025-01-15',
            'terminated_at' => null,
            'employment_status' => 'active',
            'created_by' => $owner->getKey(),
        ]);

        PayrollContract::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'employee_id' => $employee->getKey(),
            'branch_id' => null,
            'cost_center_id' => null,
            'contract_number' => 'CTR-READ-001',
            'employment_type' => 'permanent',
            'job_title' => 'حسابدار',
            'department_name' => 'مالی',
            'starts_on' => '2025-01-15',
            'ends_on' => null,
            'pay_frequency' => 'monthly',
            'base_salary' => '85000000.0000',
            'currency' => strtoupper((string) $organization->currency),
            'weekly_working_hours' => '44.0000',
            'status' => 'draft',
            'created_by' => $owner->getKey(),
        ]);

        $provider = app(PayrollActionToolProvider::class);
        $keys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertContains('workspace.payroll.employees.read', $keys);
        $this->assertContains('workspace.payroll.employee.details.read', $keys);

        $directory = app(ToolRegistry::class)->preview('workspace.payroll.employees.read', [], $context);
        $this->assertSame(1, $directory['total']);
        $this->assertSame('EMP-READ-001', $directory['employees'][0]['employee_code']);
        $this->assertSame('کارمند نمونه', $directory['employees'][0]['name']);
        $this->assertSame('active', $directory['employees'][0]['employment_status']);

        $details = app(ToolRegistry::class)->preview('workspace.payroll.employee.details.read', [
            'employee_code' => 'EMP-READ-001',
        ], $context);
        $this->assertSame('کارمند نمونه', $details['employee']['name']);
        $this->assertSame('CTR-READ-001', $details['contracts'][0]['contract_number']);
        $this->assertSame('حسابدار', $details['contracts'][0]['job_title']);
        $this->assertSame('85000000.0000', $details['compensation']['contracts'][0]['base_salary']);
        $this->assertSame('+989121234567', $details['personal']['mobile_phone']);
        $this->assertSame('employee@example.test', $details['personal']['work_email']);
        $this->assertTrue($details['personal']['has_national_id']);

        $encoded = json_encode([$directory, $details], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('1234567890', $encoded);
        $this->assertStringNotContainsString('national_id_fingerprint', $encoded);
        $this->assertStringNotContainsString('created_by', $encoded);
        $this->assertStringNotContainsString('workspace_id', $encoded);
    }

    public function test_employee_reads_are_limited_to_the_payroll_reader_branch_scope(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        $primaryBranch = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('is_main', true)
            ->first(['id']);
        $this->assertNotNull($primaryBranch);

        $secondaryBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم تست حقوق',
            'status' => 'active',
        ]);

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        WorkspaceRole::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => 'payroll-branch-reader-test',
            'name' => 'مشاهده‌گر حقوق شعبه',
            'permissions' => ['payroll.view'],
            'created_by' => $owner->getKey(),
        ]);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'payroll-branch-reader-test',
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $primaryBranch->id,
            'user_id' => $member->getKey(),
            'role' => 'employee',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        PayrollEmployee::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $primaryBranch->id,
            'employee_code' => 'BRANCH-ALLOWED',
            'full_name' => 'کارمند شعبه مجاز',
            'hired_at' => '2025-02-01',
            'employment_status' => 'active',
            'created_by' => $owner->getKey(),
        ]);
        PayrollEmployee::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $secondaryBranch->getKey(),
            'employee_code' => 'BRANCH-DENIED',
            'full_name' => 'کارمند شعبه غیرمجاز',
            'hired_at' => '2025-02-01',
            'employment_status' => 'active',
            'created_by' => $owner->getKey(),
        ]);

        $memberContext = [...$context, 'user' => $member];
        $directory = app(ToolRegistry::class)->preview(
            'workspace.payroll.employees.read',
            [],
            $memberContext,
        );

        $this->assertSame(1, $directory['total']);
        $this->assertSame('BRANCH-ALLOWED', $directory['employees'][0]['employee_code']);
        $this->assertStringNotContainsString('BRANCH-DENIED', json_encode($directory, JSON_THROW_ON_ERROR));

        $details = app(ToolRegistry::class)->preview('workspace.payroll.employee.details.read', [
            'employee_code' => 'BRANCH-ALLOWED',
        ], $memberContext);
        $this->assertArrayNotHasKey('compensation', $details);
        $this->assertArrayNotHasKey('personal', $details);

        try {
            app(ToolRegistry::class)->preview('workspace.payroll.employee.details.read', [
                'employee_code' => 'BRANCH-DENIED',
            ], $memberContext);
            $this->fail('A payroll reader must not read an employee assigned to another branch.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->assertTrue(true);
        }
    }

    public function test_payroll_employee_reads_are_not_available_to_members_without_payroll_view(): void
    {
        [, $tenant, $workspace, $context] = $this->createBusinessContext();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $memberContext = [...$context, 'user' => $member];
        $keys = array_column(app(ToolRegistry::class)->availableTo($memberContext), 'key');
        $this->assertNotContains('workspace.payroll.employees.read', $keys);
        $this->assertNotContains('workspace.payroll.employee.details.read', $keys);

        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(ToolRegistry::class)->preview('workspace.payroll.employees.read', [], $memberContext);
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
