<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\PayrollActionToolProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\PayrollComponent;
use App\Models\PayrollContract;
use App\Models\PayrollEmployee;
use App\Models\PayrollPeriod;
use App\Models\PayrollRun;
use App\Models\PayrollSlip;
use App\Models\Plan;
use App\Models\User;
use App\Models\WorkspaceRole;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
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

        $this->assertCount(6, $definitions);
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

        $contract = PayrollContract::query()->create([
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

        $period = PayrollPeriod::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'period_code' => '2026-01',
            'title' => 'دوره حقوق آزمایشی',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-01-31',
            'pay_frequency' => 'monthly',
            'payable_on' => '2026-02-05',
            'status' => 'draft',
            'created_by' => $owner->getKey(),
        ]);

        $run = PayrollRun::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'period_id' => $period->getKey(),
            'tax_rule_set_id' => null,
            'insurance_rule_set_id' => null,
            'branch_id' => null,
            'run_scope_key' => 'workspace:'.strtoupper((string) $organization->currency),
            'revision' => 1,
            'status' => 'approved',
            'currency' => strtoupper((string) $organization->currency),
            'employee_count' => 1,
            'gross_total' => '85000000.0000',
            'deduction_total' => '5000000.0000',
            'tax_total' => '2000000.0000',
            'employee_insurance_total' => '1000000.0000',
            'employer_insurance_total' => '1000000.0000',
            'net_total' => '77000000.0000',
            'journal_entry_id' => null,
            'calculation_hash' => hash('sha256', 'approved-test-run'),
            'idempotency_key' => 'approved-payroll-test-run',
            'idempotency_hash' => hash('sha256', 'approved-payroll-test-run'),
            'generated_by' => $owner->getKey(),
            'approved_by' => $owner->getKey(),
            'approved_at' => now(),
        ]);

        $slip = PayrollSlip::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'run_id' => $run->getKey(),
            'employee_id' => $employee->getKey(),
            'contract_id' => $contract->getKey(),
            'branch_id' => null,
            'cost_center_id' => null,
            'currency' => strtoupper((string) $organization->currency),
            'gross_amount' => '85000000.0000',
            'deduction_amount' => '5000000.0000',
            'tax_amount' => '2000000.0000',
            'employee_insurance_amount' => '1000000.0000',
            'employer_insurance_amount' => '1000000.0000',
            'net_amount' => '77000000.0000',
            'status' => 'draft',
            'issued_at' => null,
        ]);

        DB::table('payroll_slip_lines')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'slip_id' => $slip->getKey(),
            'component_code' => 'BASE_EARNING',
            'line_type' => 'earning',
            'description' => 'حقوق پایه',
            'quantity' => '1.0000',
            'unit_rate' => '85000000.0000',
            'amount' => '85000000.0000',
            'is_taxable' => true,
            'is_insurable' => true,
            'is_employer_cost' => false,
            'display_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $provider = app(PayrollActionToolProvider::class);
        $keys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertContains('workspace.payroll.employees.read', $keys);
        $this->assertContains('workspace.payroll.employee.details.read', $keys);
        $this->assertContains('workspace.payroll.periods.read', $keys);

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
        $this->assertSame(0, Decimal::compare($details['compensation']['contracts'][0]['base_salary'], '85000000.0000'));
        $this->assertSame('+989121234567', $details['personal']['mobile_phone']);
        $this->assertSame('employee@example.test', $details['personal']['work_email']);
        $this->assertTrue($details['personal']['has_national_id']);

        $slipRead = app(ToolRegistry::class)->preview('workspace.payroll.employee.slips.read', [
            'employee_code' => 'EMP-READ-001',
        ], $context);
        $this->assertSame(1, $slipRead['total']);
        $this->assertSame('2026-01', $slipRead['slips'][0]['period_code']);
        $this->assertSame('approved', $slipRead['slips'][0]['run_status']);
        $this->assertSame('draft', $slipRead['slips'][0]['slip_status']);
        $this->assertSame('77000000.0000', $slipRead['slips'][0]['net_amount']);
        $this->assertSame('77000000.0000', $slipRead['slips'][0]['effective_totals']['net_amount']);
        $this->assertSame(0, Decimal::compare($slipRead['slips'][0]['lines'][0]['amount'], '85000000.0000'));
        $this->assertSame(1, $slipRead['slips'][0]['lines_total']);

        $encoded = json_encode([$directory, $details, $slipRead], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('1234567890', $encoded);
        $this->assertStringNotContainsString('national_id_fingerprint', $encoded);
        $this->assertStringNotContainsString('created_by', $encoded);
        $this->assertStringNotContainsString('workspace_id', $encoded);
        $this->assertStringNotContainsString('journal_entry_id', $encoded);
        $this->assertStringNotContainsString('calculation_hash', $encoded);
        $this->assertStringNotContainsString('snapshot_hash', $encoded);
    }

    public function test_employee_reads_are_limited_to_the_payroll_reader_branch_scope(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        $primaryBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مجاز تست حقوق',
            'status' => 'active',
        ]);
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
        $memberKeys = array_column(app(ToolRegistry::class)->availableTo($memberContext), 'key');
        $this->assertNotContains('workspace.payroll.employee.slips.read', $memberKeys);

        try {
            app(ToolRegistry::class)->preview('workspace.payroll.employee.details.read', [
                'employee_code' => 'BRANCH-DENIED',
            ], $memberContext);
            $this->fail('A payroll reader must not read an employee assigned to another branch.');
        } catch (ModelNotFoundException) {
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
        $this->assertNotContains('workspace.payroll.employee.slips.read', $keys);

        $this->expectException(AuthorizationException::class);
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
