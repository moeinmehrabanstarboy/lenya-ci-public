<?php

namespace Tests\Feature\Payroll;

use App\Models\AuditEvent;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Payroll\CreatePayrollContract;
use App\Services\Payroll\CreatePayrollEmployee;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CreatePayrollContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_a_draft_contract_with_exact_money_and_privacy_safe_audit(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('Payroll contract creation');

        app(CurrentTenant::class)->set($tenant);

        $employee = app(CreatePayrollEmployee::class)->execute($workspace, $owner, [
            'employee_code' => 'EMP-C-001',
            'full_name' => 'پرسنل قرارداد',
            'hired_at' => '2025-01-01',
            'branch_id' => $branch->getKey(),
        ]);

        $contract = app(CreatePayrollContract::class)->execute($workspace, $owner, [
            'employee_id' => $employee->getKey(),
            'contract_number' => 'contract-2025-001',
            'employment_type' => 'fixed_term',
            'job_title' => 'کارشناس مالی',
            'starts_on' => '2025-01-01',
            'ends_on' => '2025-12-29',
            'pay_frequency' => 'monthly',
            'base_salary' => '125000000.0000',
            'currency' => 'IRR',
            'weekly_working_hours' => '44',
        ]);

        $this->assertSame('CONTRACT-2025-001', $contract->contract_number);
        $this->assertSame('125000000.0000', $contract->base_salary);
        $this->assertSame('draft', $contract->status);
        $this->assertSame($branch->getKey(), (int) $contract->branch_id);
        $this->assertArrayNotHasKey('base_salary', $contract->toArray());

        $this->assertDatabaseHas('payroll_contracts', [
            'id' => $contract->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'employee_id' => $employee->getKey(),
            'status' => 'draft',
            'currency' => 'IRR',
            'base_salary' => '125000000.0000',
        ]);

        $audit = AuditEvent::query()
            ->where('event_key', 'payroll.contract.created')
            ->where('subject_id', $contract->getKey())
            ->firstOrFail();

        $this->assertSame('payroll_contract', $audit->subject_type);
        $encodedAudit = json_encode($audit->metadata, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('125000000', $encodedAudit);
        $this->assertStringNotContainsString('کارشناس مالی', $encodedAudit);
    }

    public function test_minimal_contract_setup_defaults_number_title_date_and_workspace_currency(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('Payroll minimal contract');
        app(CurrentTenant::class)->set($tenant);
        $employee = app(CreatePayrollEmployee::class)->execute($workspace, $owner, [
            'full_name' => 'پرسنل پاره‌وقت',
        ]);
        $workspaceCurrency = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency');

        $contract = app(CreatePayrollContract::class)->execute($workspace, $owner, [
            'employee_id' => $employee->getKey(),
            'employment_type' => 'part_time',
            'pay_frequency' => 'hourly',
            'base_salary' => '150000',
        ]);

        $this->assertMatchesRegularExpression('/^CTR-[A-Z0-9]{10}$/', $contract->contract_number);
        $this->assertSame('part_time', $contract->employment_type);
        $this->assertSame('همکار', $contract->job_title);
        $this->assertSame(now()->toDateString(), $contract->starts_on->toDateString());
        $this->assertSame('hourly', $contract->pay_frequency);
        $this->assertSame($workspaceCurrency, $contract->currency);
        $this->assertSame('150000.0000', $contract->base_salary);
    }

    public function test_contract_accepts_trailing_zero_fraction_at_currency_precision(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('Payroll zero fraction');

        app(CurrentTenant::class)->set($tenant);
        $employee = app(CreatePayrollEmployee::class)->execute($workspace, $owner, [
            'employee_code' => 'EMP-ZERO-FRACTION',
            'full_name' => 'پرسنل اعشار صفر',
            'hired_at' => '2025-01-01',
        ]);

        $contract = app(CreatePayrollContract::class)->execute($workspace, $owner, [
            'employee_id' => $employee->getKey(),
            'contract_number' => 'IRR-ZERO-FRACTION',
            'employment_type' => 'permanent',
            'job_title' => 'کارمند',
            'starts_on' => '2025-01-01',
            'pay_frequency' => 'monthly',
            'base_salary' => '1000.0000',
            'currency' => 'IRR',
        ]);

        $this->assertSame('1000.0000', $contract->base_salary);
        $this->assertSame('draft', $contract->status);
    }

    public function test_contract_currency_precision_is_respected_for_irr(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('Payroll IRR precision');

        app(CurrentTenant::class)->set($tenant);
        $employee = app(CreatePayrollEmployee::class)->execute($workspace, $owner, [
            'employee_code' => 'EMP-IRR',
            'full_name' => 'پرسنل ریالی',
            'hired_at' => '2025-01-01',
        ]);

        try {
            app(CreatePayrollContract::class)->execute($workspace, $owner, [
                'employee_id' => $employee->getKey(),
                'contract_number' => 'IRR-FRACTION',
                'employment_type' => 'permanent',
                'job_title' => 'کارمند',
                'starts_on' => '2025-01-01',
                'pay_frequency' => 'monthly',
                'base_salary' => '1000.50',
                'currency' => 'IRR',
            ]);

            $this->fail('IRR salary must follow zero-decimal precision.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('base_salary', $exception->errors());
        }

        $this->assertDatabaseCount('payroll_contracts', 0);
    }

    public function test_contract_cannot_reference_an_employee_outside_the_workspace(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('Payroll contract scope A');
        [, , $otherWorkspace] = $this->createBusinessWorkspace('Payroll contract scope B');

        app(CurrentTenant::class)->set($tenant);

        try {
            app(CreatePayrollContract::class)->execute($workspace, $owner, [
                'employee_id' => 999999,
                'contract_number' => 'FOREIGN-EMPLOYEE',
                'employment_type' => 'permanent',
                'job_title' => 'نباید ثبت شود',
                'starts_on' => '2025-01-01',
                'pay_frequency' => 'monthly',
                'base_salary' => '1000',
                'currency' => 'IRR',
            ]);

            $this->fail('A foreign Workspace employee must not be referenced.');
        } catch (ModelNotFoundException) {
            $this->assertSame(0, DB::table('payroll_contracts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count());
            $this->assertNotSame($workspace->getKey(), $otherWorkspace->getKey());
        }
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: Branch}
     */
    private function createBusinessWorkspace(string $name): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name],
            [
                'name' => $name.' organization',
                'business_type' => 'retail',
            ],
        );

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'Main branch',
            'code' => 'MAIN',
            'is_main' => true,
        ]);

        return [$owner, $tenant, $workspace, $branch];
    }
}
