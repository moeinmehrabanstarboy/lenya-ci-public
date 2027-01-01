<?php

namespace Tests\Feature\Payroll;

use App\Models\AuditEvent;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Payroll\CreatePayrollEmployee;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CreatePayrollEmployeeTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_employee_and_sensitive_fields_are_encrypted_and_audited_without_pii(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('Payroll employee creation');

        app(CurrentTenant::class)->set($tenant);

        $employee = app(CreatePayrollEmployee::class)->execute($workspace, $owner, [
            'employee_code' => 'EMP-001',
            'full_name' => 'کارمند محرمانه',
            'national_id' => '0012 345678',
            'mobile_phone' => '09120000000',
            'work_email' => 'EMPLOYEE@EXAMPLE.TEST',
            'birth_date' => '1990-01-02',
            'hired_at' => '2025-01-01',
            'branch_id' => $branch->getKey(),
        ]);

        $this->assertSame($tenant->getKey(), (int) $employee->tenant_id);
        $this->assertSame($workspace->getKey(), (int) $employee->workspace_id);
        $this->assertSame($branch->getKey(), (int) $employee->branch_id);
        $this->assertSame('کارمند محرمانه', $employee->full_name);
        $this->assertSame('0012 345678', $employee->national_id);
        $this->assertSame('09120000000', $employee->mobile_phone);
        $this->assertSame('employee@example.test', $employee->work_email);

        $stored = DB::table('payroll_employees')->where('id', $employee->getKey())->first();
        $this->assertNotSame('کارمند محرمانه', $stored->full_name);
        $this->assertNotSame('0012 345678', $stored->national_id);
        $this->assertNotSame('09120000000', $stored->mobile_phone);
        $this->assertNotSame('employee@example.test', $stored->work_email);

        $audit = AuditEvent::query()
            ->where('event_key', 'payroll.employee.created')
            ->where('subject_id', $employee->getKey())
            ->firstOrFail();

        $this->assertSame('payroll_employee', $audit->subject_type);
        $this->assertSame('EMP-001', $audit->metadata['employee_code']);
        $this->assertSame($branch->getKey(), $audit->metadata['branch_id']);
        $this->assertTrue($audit->metadata['has_national_id']);

        $encodedAudit = json_encode($audit->metadata, JSON_THROW_ON_ERROR);
        foreach (['کارمند محرمانه', '0012 345678', '09120000000', 'employee@example.test'] as $sensitiveValue) {
            $this->assertStringNotContainsString($sensitiveValue, $encodedAudit);
        }
    }

    public function test_employee_code_is_generated_when_not_provided_and_stays_unique_within_workspace(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('Payroll automatic employee code');
        app(CurrentTenant::class)->set($tenant);

        $service = app(CreatePayrollEmployee::class);
        $first = $service->execute($workspace, $owner, [
            'full_name' => 'پرسنل اول',
            'hired_at' => '2026-12-01',
        ]);
        $second = $service->execute($workspace, $owner, [
            'full_name' => 'پرسنل دوم',
            'hired_at' => '2026-12-02',
        ]);

        $this->assertMatchesRegularExpression('/^EMP-\\d{6,}$/', $first->employee_code);
        $this->assertMatchesRegularExpression('/^EMP-\\d{6,}$/', $second->employee_code);
        $this->assertNotSame($first->employee_code, $second->employee_code);
        $this->assertDatabaseHas('payroll_employees', ['id' => $first->getKey(), 'employee_code' => $first->employee_code]);
        $this->assertSame($first->employee_code, AuditEvent::query()
            ->where('event_key', 'payroll.employee.created')
            ->where('subject_id', $first->getKey())
            ->firstOrFail()->metadata['employee_code']);
    }

    public function test_duplicate_national_identity_is_rejected_within_the_same_workspace(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('Payroll duplicate identity');

        app(CurrentTenant::class)->set($tenant);

        $service = app(CreatePayrollEmployee::class);
        $service->execute($workspace, $owner, [
            'employee_code' => 'EMP-010',
            'full_name' => 'کارمند یک',
            'national_id' => '0012345678',
            'hired_at' => '2025-01-01',
        ]);

        try {
            $service->execute($workspace, $owner, [
                'employee_code' => 'EMP-011',
                'full_name' => 'کارمند دو',
                'national_id' => '0012 345678',
                'hired_at' => '2025-01-01',
            ]);

            $this->fail('A duplicate national identity must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('national_id', $exception->errors());
        }

        $this->assertDatabaseCount('payroll_employees', 1);
        $this->assertSame(1, AuditEvent::query()->where('event_key', 'payroll.employee.created')->count());
    }

    public function test_employee_creation_rejects_a_foreign_workspace_branch(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('Payroll branch scope A');
        [, , , $foreignBranch] = $this->createBusinessWorkspace('Payroll branch scope B');

        app(CurrentTenant::class)->set($tenant);

        try {
            app(CreatePayrollEmployee::class)->execute($workspace, $owner, [
                'employee_code' => 'EMP-FOREIGN',
                'full_name' => 'کارمند نامعتبر',
                'hired_at' => '2025-01-01',
                'branch_id' => $foreignBranch->getKey(),
            ]);

            $this->fail('An employee must not reference another Workspace branch.');
        } catch (ValidationException) {
            $this->assertDatabaseMissing('payroll_employees', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'employee_code' => 'EMP-FOREIGN',
            ]);
        }
    }

    public function test_custom_payroll_role_without_branch_membership_fails_closed(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('Payroll default deny');
        $manager = User::factory()->create();

        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);

        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => 'payroll-branch-operator',
            'name' => 'Payroll branch operator',
            'permissions' => json_encode(['payroll.view', 'payroll.manage'], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'payroll-branch-operator',
            'status' => 'active',
        ]);

        app(CurrentTenant::class)->set($tenant);

        try {
            app(CreatePayrollEmployee::class)->execute($workspace, $manager, [
                'employee_code' => 'EMP-NO-BRANCH',
                'full_name' => 'پرسنل بدون محدوده شعبه',
                'hired_at' => '2025-01-01',
                'branch_id' => $branch->getKey(),
            ]);

            $this->fail('A custom Payroll operator without active branch assignment must not access branch data.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('payroll_employees', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'employee_code' => 'EMP-NO-BRANCH',
            ]);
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
