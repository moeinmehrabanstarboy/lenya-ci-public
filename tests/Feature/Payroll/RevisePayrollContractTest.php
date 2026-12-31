<?php

namespace Tests\Feature\Payroll;

use App\Models\Branch;
use App\Models\PayrollContract;
use App\Models\PayrollContractRevision;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\CreateCostCenter;
use App\Services\Payroll\ActivatePayrollContract;
use App\Services\Payroll\CreatePayrollContract;
use App\Services\Payroll\CreatePayrollEmployee;
use App\Services\Payroll\RevisePayrollContract;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RevisePayrollContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_contract_revision_can_change_cost_center_without_rewriting_previous_version(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('Payroll cost center revision');
        app(CurrentTenant::class)->set($tenant);
        $effectiveOn = now('UTC')->addDays(2)->toDateString();
        $previousEndsOn = \\Carbon\\CarbonImmutable::parse($effectiveOn, 'UTC')->subDay()->toDateString();

        $employee = app(CreatePayrollEmployee::class)->execute($workspace, $owner, [
            'employee_code' => 'EMP-COST-REV-001',
            'full_name' => 'پرسنل اصلاح مرکز هزینه',
            'hired_at' => '2025-01-01',
            'branch_id' => $branch->getKey(),
        ]);

        $previousCenter = app(CreateCostCenter::class)->execute(
            $workspace,
            $owner,
            'HR-OLD',
            'مرکز هزینه قبلی',
            (int) $branch->getKey(),
        );
        // A workspace-wide cost center may be assigned to a branch-scoped contract.
        $replacementCenter = app(CreateCostCenter::class)->execute(
            $workspace,
            $owner,
            'HR-NEW',
            'مرکز هزینه عمومی جدید',
        );

        $previous = app(CreatePayrollContract::class)->execute($workspace, $owner, [
            'employee_id' => $employee->getKey(),
            'contract_number' => 'PAY-COST-REV-OLD',
            'employment_type' => 'permanent',
            'job_title' => 'کارشناس',
            'department_name' => 'مالی',
            'starts_on' => '2026-01-01',
            'pay_frequency' => 'monthly',
            'base_salary' => '100000',
            'currency' => 'IRR',
            'weekly_working_hours' => '40',
            'branch_id' => $branch->getKey(),
            'cost_center_id' => $previousCenter->getKey(),
        ]);
        app(ActivatePayrollContract::class)->execute($workspace, $owner, (int) $previous->getKey());

        $revision = app(RevisePayrollContract::class)->execute(
            $workspace,
            $owner,
            (int) $previous->getKey(),
            [
                'effective_on' => $effectiveOn,
                'reason' => 'انتقال هزینه پرسنل به مرکز هزینه جدید',
                'contract_number' => 'PAY-COST-REV-NEW',
                'employment_type' => 'permanent',
                'job_title' => 'کارشناس ارشد',
                'department_name' => 'عملیات مالی',
                'starts_on' => $effectiveOn,
                'ends_on' => null,
                'pay_frequency' => 'monthly',
                'base_salary' => '120000',
                'currency' => 'IRR',
                'weekly_working_hours' => '42',
                'cost_center_id' => $replacementCenter->getKey(),
            ],
        );

        $previous->refresh();
        $replacement = PayrollContract::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('contract_number', 'PAY-COST-REV-NEW')
            ->firstOrFail();

        $this->assertSame($previousEndsOn, $previous->ends_on?->toDateString());
        $this->assertSame((int) $previousCenter->getKey(), (int) $previous->cost_center_id);
        $this->assertSame('active', $replacement->status);
        $this->assertSame($effectiveOn, $replacement->starts_on->toDateString());
        $this->assertSame((int) $replacementCenter->getKey(), (int) $replacement->cost_center_id);
        $this->assertSame('عملیات مالی', $replacement->department_name);
        $this->assertSame('42.0000', $replacement->weekly_working_hours);
        $this->assertInstanceOf(PayrollContractRevision::class, $revision);
        $this->assertSame((int) $previousCenter->getKey(), (int) $revision->before_snapshot['cost_center_id']);
        $this->assertSame((int) $replacementCenter->getKey(), (int) $revision->after_snapshot['cost_center_id']);
    }

    public function test_contract_revision_rejects_a_cost_center_from_another_branch_without_partial_changes(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('Payroll cross-branch cost center revision');
        app(CurrentTenant::class)->set($tenant);
        $effectiveOn = now('UTC')->addDays(2)->toDateString();

        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم',
            'code' => 'SECOND',
            'is_main' => false,
        ]);

        $employee = app(CreatePayrollEmployee::class)->execute($workspace, $owner, [
            'employee_code' => 'EMP-COST-REV-002',
            'full_name' => 'پرسنل شعبه اصلی',
            'hired_at' => '2025-01-01',
            'branch_id' => $branch->getKey(),
        ]);

        $currentCenter = app(CreateCostCenter::class)->execute(
            $workspace,
            $owner,
            'MAIN-CENTER',
            'مرکز هزینه اصلی',
            (int) $branch->getKey(),
        );
        $foreignCenter = app(CreateCostCenter::class)->execute(
            $workspace,
            $owner,
            'SECOND-CENTER',
            'مرکز هزینه شعبه دوم',
            (int) $otherBranch->getKey(),
        );

        $previous = app(CreatePayrollContract::class)->execute($workspace, $owner, [
            'employee_id' => $employee->getKey(),
            'contract_number' => 'PAY-COST-REV-BLOCKED',
            'employment_type' => 'permanent',
            'job_title' => 'کارشناس',
            'starts_on' => '2026-01-01',
            'pay_frequency' => 'monthly',
            'base_salary' => '100000',
            'currency' => 'IRR',
            'branch_id' => $branch->getKey(),
            'cost_center_id' => $currentCenter->getKey(),
        ]);
        app(ActivatePayrollContract::class)->execute($workspace, $owner, (int) $previous->getKey());

        try {
            app(RevisePayrollContract::class)->execute(
                $workspace,
                $owner,
                (int) $previous->getKey(),
                [
                    'effective_on' => $effectiveOn,
                    'reason' => 'تلاش برای انتقال به مرکز هزینه شعبه دیگر',
                    'contract_number' => 'PAY-COST-REV-FOREIGN',
                    'employment_type' => 'permanent',
                    'job_title' => 'کارشناس',
                    'department_name' => 'مالی',
                    'ends_on' => null,
                    'pay_frequency' => 'monthly',
                    'base_salary' => '110000',
                    'currency' => 'IRR',
                    'cost_center_id' => $foreignCenter->getKey(),
                ],
            );

            $this->fail('A payroll contract revision must not change its branch through a foreign cost center.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cost_center_id', $exception->errors());
        }

        $this->assertSame('active', $previous->fresh()->status);
        $this->assertNull($previous->fresh()->ends_on);
        $this->assertSame((int) $currentCenter->getKey(), (int) $previous->fresh()->cost_center_id);
        $this->assertDatabaseMissing('payroll_contracts', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'contract_number' => 'PAY-COST-REV-FOREIGN',
        ]);
        $this->assertDatabaseCount('payroll_contract_revisions', 0);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: Branch}
     */
    private function createBusinessWorkspace(string $name): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name],
            ['name' => $name.' organization', 'business_type' => 'retail'],
        );
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی',
            'code' => 'MAIN',
            'is_main' => true,
        ]);

        return [$owner, $tenant, $workspace, $branch];
    }
}
