<?php

namespace Tests\Feature\Payroll;

use App\Models\AuditEvent;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Payroll\ActivatePayrollContract;
use App\Services\Payroll\CreatePayrollContract;
use App\Services\Payroll\CreatePayrollEmployee;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ActivatePayrollContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_draft_contract_can_be_activated_and_the_transition_is_audited(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('Payroll activate contract');

        app(CurrentTenant::class)->set($tenant);

        $employee = app(CreatePayrollEmployee::class)->execute($workspace, $owner, [
            'employee_code' => 'EMP-ACT-001',
            'full_name' => 'پرسنل فعال‌سازی',
            'hired_at' => '2025-01-01',
            'branch_id' => $branch->getKey(),
        ]);

        $contract = app(CreatePayrollContract::class)->execute($workspace, $owner, [
            'employee_id' => $employee->getKey(),
            'contract_number' => 'ACT-2025-001',
            'employment_type' => 'fixed_term',
            'job_title' => 'کارشناس',
            'starts_on' => '2025-01-01',
            'ends_on' => '2025-12-31',
            'pay_frequency' => 'monthly',
            'base_salary' => '125000000',
            'currency' => 'IRR',
        ]);

        $active = app(ActivatePayrollContract::class)->execute($workspace, $owner, (int) $contract->getKey());

        $this->assertSame('active', $active->status);
        $this->assertDatabaseHas('payroll_contracts', [
            'id' => $contract->getKey(),
            'status' => 'active',
        ]);

        $audit = AuditEvent::query()
            ->where('event_key', 'payroll.contract.activated')
            ->where('subject_id', $contract->getKey())
            ->firstOrFail();

        $this->assertSame('payroll_contract', $audit->subject_type);
        $this->assertSame('ACT-2025-001', $audit->metadata['contract_number']);
        $this->assertSame('2025-01-01', $audit->metadata['effective_on']);
    }

    public function test_an_employee_cannot_have_overlapping_active_contracts(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('Payroll overlapping contracts');

        app(CurrentTenant::class)->set($tenant);

        $employee = app(CreatePayrollEmployee::class)->execute($workspace, $owner, [
            'employee_code' => 'EMP-OVERLAP',
            'full_name' => 'پرسنل قرارداد هم‌پوشان',
            'hired_at' => '2025-01-01',
        ]);

        $creator = app(CreatePayrollContract::class);
        $first = $creator->execute($workspace, $owner, [
            'employee_id' => $employee->getKey(),
            'contract_number' => 'OVERLAP-001',
            'employment_type' => 'fixed_term',
            'job_title' => 'کارشناس',
            'starts_on' => '2025-01-01',
            'ends_on' => '2025-01-31',
            'pay_frequency' => 'monthly',
            'base_salary' => '100000',
            'currency' => 'IRR',
        ]);

        $second = $creator->execute($workspace, $owner, [
            'employee_id' => $employee->getKey(),
            'contract_number' => 'OVERLAP-002',
            'employment_type' => 'fixed_term',
            'job_title' => 'کارشناس ارشد',
            'starts_on' => '2025-01-31',
            'ends_on' => '2025-02-28',
            'pay_frequency' => 'monthly',
            'base_salary' => '110000',
            'currency' => 'IRR',
        ]);

        app(ActivatePayrollContract::class)->execute($workspace, $owner, (int) $first->getKey());

        try {
            app(ActivatePayrollContract::class)->execute($workspace, $owner, (int) $second->getKey());
            $this->fail('Overlapping active contracts must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('starts_on', $exception->errors());
        }

        $this->assertDatabaseHas('payroll_contracts', ['id' => $first->getKey(), 'status' => 'active']);
        $this->assertDatabaseHas('payroll_contracts', ['id' => $second->getKey(), 'status' => 'draft']);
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
