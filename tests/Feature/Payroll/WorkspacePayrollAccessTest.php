<?php

namespace Tests\Feature\Payroll;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Payroll\ActivatePayrollContract;
use App\Services\Payroll\ActivatePayrollRuleSet;
use App\Services\Payroll\CalculatePayrollRun;
use App\Services\Payroll\CreatePayrollContract;
use App\Services\Payroll\CreatePayrollEmployee;
use App\Services\Payroll\CreatePayrollPeriod;
use App\Services\Payroll\CreatePayrollRuleSet;
use App\Services\Payroll\CreatePayrollRun;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WorkspacePayrollAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_payroll_view_hides_compensation_and_compensation_access_remains_branch_scoped(): void
    {
        [
            $owner,
            $tenant,
            $workspace,
            $mainBranch,
            $secondaryBranch,
            $mainSlip,
            $secondarySlip,
            $contractSalary,
            $runGross,
        ] = $this->createPayrollScenario('Payroll compensation access');

        $viewer = $this->addWorkspaceMember(
            $tenant,
            $workspace,
            'payroll-reader',
            ['payroll.view'],
            $mainBranch->getKey(),
        );

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.payroll.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/payroll/index')
                ->where('canViewCompensation', false)
                ->has('employees', 1)
                ->has('contracts', 1)
                ->has('runs', 1)
                ->where('contracts.0.baseSalary', null)
                ->where('runs.0.grossTotal', null)
                ->where('runs.0.netTotal', null));

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.payroll.slips.show', [$workspace, $mainSlip]))
            ->assertForbidden();

        DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('role_key', 'payroll-reader')
            ->update([
                'permissions' => json_encode(
                    ['payroll.view', 'payroll.compensation.view'],
                    JSON_THROW_ON_ERROR,
                ),
                'updated_at' => now(),
            ]);

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.payroll.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/payroll/index')
                ->where('canViewCompensation', true)
                ->where('contracts.0.baseSalary', $contractSalary)
                ->where('runs.0.grossTotal', $runGross));

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.payroll.slips.show', [$workspace, $mainSlip]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/payroll/slips/show')
                ->where('slip.gross', $runGross));

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.payroll.slips.show', [$workspace, $secondarySlip]))
            ->assertForbidden();
    }

    public function test_payroll_manager_without_branch_assignment_cannot_create_employee(): void
    {
        [, $tenant, $workspace, $mainBranch] = $this->createPayrollScenario('Payroll write branch isolation');

        $manager = $this->addWorkspaceMember(
            $tenant,
            $workspace,
            'payroll-manager',
            ['payroll.manage'],
        );

        $this->actingAs($manager)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.payroll.employees.store', $workspace), [
                'employee_code' => 'NO-BRANCH-ACCESS',
                'full_name' => 'پرسنل بدون شعبه مجاز',
                'hired_at' => '2026-03-21',
                'branch_id' => $mainBranch->getKey(),
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('payroll_employees', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'employee_code' => 'NO-BRANCH-ACCESS',
        ]);
    }

    /**
     * @return array{User, Tenant, Workspace, \App\Models\Branch, \App\Models\Branch, int, int, string, string}
     */
    private function createPayrollScenario(string $name): array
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
            ['name' => $name.' organization', 'business_type' => 'retail'],
        );

        $mainBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'Main branch',
            'code' => 'MAIN',
            'is_main' => true,
        ]);
        $secondaryBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'Secondary branch',
            'code' => 'SECONDARY',
            'is_main' => false,
        ]);

        app(CurrentTenant::class)->set($tenant);

        $mainEmployee = $this->createActiveEmployee($workspace, $owner, (int) $mainBranch->getKey(), 'PAY-MAIN');
        $secondaryEmployee = $this->createActiveEmployee($workspace, $owner, (int) $secondaryBranch->getKey(), 'PAY-SECONDARY');
        $this->createActiveRules($workspace, $owner);

        $period = app(CreatePayrollPeriod::class)->execute($workspace, $owner, [
            'period_code' => 'PAY-ACCESS-'.strtoupper(substr(sha1($name), 0, 8)),
            'title' => 'Payroll access period',
            'starts_on' => '2026-03-21',
            'ends_on' => '2026-04-20',
        ]);

        $mainRun = app(CreatePayrollRun::class)->execute($workspace, $owner, [
            'period_id' => $period->getKey(),
            'branch_id' => $mainBranch->getKey(),
            'currency' => 'IRR',
            'idempotency_key' => 'payroll-main-'.sha1($name),
        ]);
        $mainRun = app(CalculatePayrollRun::class)->execute(
            $workspace,
            $owner,
            (int) $mainRun->getKey(),
            [
                'employee_inputs' => [
                    ['employee_id' => $mainEmployee->getKey(), 'earnings' => [], 'deductions' => []],
                ],
            ],
        );

        $secondaryRun = app(CreatePayrollRun::class)->execute($workspace, $owner, [
            'period_id' => $period->getKey(),
            'branch_id' => $secondaryBranch->getKey(),
            'currency' => 'IRR',
            'idempotency_key' => 'payroll-secondary-'.sha1($name),
        ]);
        app(CalculatePayrollRun::class)->execute(
            $workspace,
            $owner,
            (int) $secondaryRun->getKey(),
            [
                'employee_inputs' => [
                    ['employee_id' => $secondaryEmployee->getKey(), 'earnings' => [], 'deductions' => []],
                ],
            ],
        );

        return [
            $owner,
            $tenant,
            $workspace,
            $mainBranch,
            $secondaryBranch,
            (int) $mainRun->slips()->value('id'),
            (int) $secondaryRun->slips()->value('id'),
            (string) $mainEmployee->contracts()->latest('id')->value('base_salary'),
            (string) $mainRun->gross_total,
        ];
    }

    private function createActiveEmployee(Workspace $workspace, User $owner, int $branchId, string $code): \App\Models\PayrollEmployee
    {
        $employee = app(CreatePayrollEmployee::class)->execute($workspace, $owner, [
            'employee_code' => $code,
            'full_name' => $code.' employee',
            'hired_at' => '2026-03-21',
            'branch_id' => $branchId,
        ]);

        $contract = app(CreatePayrollContract::class)->execute($workspace, $owner, [
            'employee_id' => $employee->getKey(),
            'contract_number' => $code.'-CONTRACT',
            'employment_type' => 'permanent',
            'job_title' => 'Test employee',
            'starts_on' => '2026-03-21',
            'pay_frequency' => 'monthly',
            'base_salary' => '10000',
            'currency' => 'IRR',
            'branch_id' => $branchId,
        ]);

        app(ActivatePayrollContract::class)->execute($workspace, $owner, (int) $contract->getKey());

        return $employee;
    }

    private function createActiveRules(Workspace $workspace, User $owner): void
    {
        $taxRule = app(CreatePayrollRuleSet::class)->execute($workspace, $owner, [
            'rule_type' => 'income_tax',
            'version' => 'tax-http-v1',
            'name' => 'Payroll HTTP test tax rules',
            'effective_from' => '2026-03-21',
            'source_authority' => 'Test fixture',
            'source_reference' => 'PAYROLL-HTTP-TAX-1',
            'source_document_date' => '2026-03-21',
            'source_url' => 'https://example.test/tax-rule',
            'rules' => [
                'basis' => 'period',
                'exemption' => '0',
                'base_salary_taxable' => false,
                'brackets' => [['up_to' => null, 'rate' => '0']],
            ],
        ]);
        app(ActivatePayrollRuleSet::class)->execute($workspace, $owner, (int) $taxRule->getKey());

        $insuranceRule = app(CreatePayrollRuleSet::class)->execute($workspace, $owner, [
            'rule_type' => 'social_insurance',
            'version' => 'insurance-http-v1',
            'name' => 'Payroll HTTP test insurance rules',
            'effective_from' => '2026-03-21',
            'source_authority' => 'Test fixture',
            'source_reference' => 'PAYROLL-HTTP-INSURANCE-1',
            'source_document_date' => '2026-03-21',
            'source_url' => 'https://example.test/insurance-rule',
            'rules' => [
                'base_salary_insurable' => false,
                'employee_rate' => '0',
                'employer_rate' => '0',
            ],
        ]);
        app(ActivatePayrollRuleSet::class)->execute($workspace, $owner, (int) $insuranceRule->getKey());
    }

    private function addWorkspaceMember(
        Tenant $tenant,
        Workspace $workspace,
        string $roleKey,
        array $permissions,
        ?int $branchId = null,
    ): User {
        $user = User::factory()->create();
        $tenant->users()->attach($user->getKey(), ['role' => 'member']);

        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $roleKey,
            'name' => $roleKey,
            'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
            'created_by' => $tenant->users()->whereKey($user->getKey())->exists()
                ? $tenant->users()->wherePivot('role', 'owner')->value('users.id')
                : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $workspace->users()->attach($user->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => $roleKey,
            'status' => 'active',
        ]);

        if ($branchId !== null) {
            DB::table('branch_memberships')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branchId,
                'user_id' => $user->getKey(),
                'role' => 'member',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $user;
    }
}
