<?php

// CI verification-only marker; no test behavior change.
// This ref validates the final payroll label-binding updates.

namespace Tests\Feature\Payroll;

use App\Models\Plan;
use App\Models\User;
use App\Services\Payroll\CreatePayrollEmployee;
use App\Services\Payroll\CreatePayrollPeriod;
use App\Services\Payroll\PayrollTimeEntryService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PayrollTimeEntryTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_record_and_approve_attendance_leave_absence_and_overtime_inputs(): void
    {
        [$owner, $tenant, $workspace, $branch, $employee, $period] = $this->createPayrollContext();
        $service = app(PayrollTimeEntryService::class);

        $attendanceId = $service->create($workspace, $owner, [
            'period_id' => $period->getKey(),
            'employee_id' => $employee->getKey(),
            'entry_type' => 'attendance',
            'entry_date' => '2026-01-05',
            'minutes' => 480,
            'idempotency_key' => 'pay-time-attendance-0001',
        ]);
        $leaveId = $service->create($workspace, $owner, [
            'period_id' => $period->getKey(),
            'employee_id' => $employee->getKey(),
            'entry_type' => 'leave',
            'entry_date' => '2026-01-06',
            'minutes' => 240,
            'leave_type' => 'annual',
            'is_paid' => true,
            'idempotency_key' => 'pay-time-leave-00001',
        ]);
        $absenceId = $service->create($workspace, $owner, [
            'period_id' => $period->getKey(),
            'employee_id' => $employee->getKey(),
            'entry_type' => 'absence',
            'entry_date' => '2026-01-08',
            'minutes' => 120,
            'note' => 'ثبت غیبت',
            'idempotency_key' => 'pay-time-absence-0001',
        ]);
        $overtimeId = $service->create($workspace, $owner, [
            'period_id' => $period->getKey(),
            'employee_id' => $employee->getKey(),
            'entry_type' => 'overtime',
            'entry_date' => '2026-01-07',
            'minutes' => 90,
            'idempotency_key' => 'pay-time-overtime-001',
        ]);

        $this->assertDatabaseHas('payroll_time_entries', [
            'id' => $attendanceId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'entry_type' => 'attendance',
            'minutes' => 480,
            'status' => 'submitted',
        ]);
        $this->assertDatabaseHas('payroll_time_entries', [
            'id' => $leaveId,
            'entry_type' => 'leave',
            'leave_type' => 'annual',
            'is_paid' => true,
            'minutes' => 240,
        ]);
        $this->assertDatabaseHas('payroll_time_entries', [
            'id' => $absenceId,
            'entry_type' => 'absence',
            'minutes' => 120,
            'leave_type' => null,
            'is_paid' => null,
        ]);
        $this->assertDatabaseHas('payroll_time_entries', [
            'id' => $overtimeId,
            'entry_type' => 'overtime',
            'minutes' => 90,
        ]);

        $service->approve($workspace, $owner, $attendanceId);
        $service->approve($workspace, $owner, $absenceId);
        $this->assertDatabaseHas('payroll_time_entries', [
            'id' => $attendanceId,
            'status' => 'approved',
            'reviewed_by' => $owner->getKey(),
        ]);
        $this->assertDatabaseHas('audit_events', [
            'event_key' => 'payroll.time_entry.created',
            'subject_type' => 'payroll_time_entry',
            'subject_id' => $leaveId,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'event_key' => 'payroll.time_entry.approved',
            'subject_type' => 'payroll_time_entry',
            'subject_id' => $attendanceId,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'event_key' => 'payroll.time_entry.approved',
            'subject_type' => 'payroll_time_entry',
            'subject_id' => $absenceId,
        ]);

        $pageData = $service->pageData($workspace, $owner);
        $this->assertCount(4, $pageData['entries']);
        $this->assertSame('کارمند آزمون', $pageData['entries'][0]['employeeName']);
        $this->assertSame('کارمند آزمون', $pageData['employees'][0]['name']);
        $storedEmployeeName = (string) DB::table('payroll_employees')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $employee->getKey())
            ->value('full_name');
        $this->assertNotSame($storedEmployeeName, $pageData['entries'][0]['employeeName']);
        $this->assertTrue($pageData['canManage']);

        $this->actingAs($owner)
            ->get(route('workspaces.payroll.time-entries.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/payroll/time-entries/index')
                ->where('canManage', true)
                ->has('entries', 4)
                ->has('employees', 1)
            );
    }

    public function test_time_entry_creation_is_idempotent_and_duplicate_daily_attendance_is_rejected(): void
    {
        [$owner, , $workspace, , $employee, $period] = $this->createPayrollContext();
        $service = app(PayrollTimeEntryService::class);
        $input = [
            'period_id' => $period->getKey(),
            'employee_id' => $employee->getKey(),
            'entry_type' => 'attendance',
            'entry_date' => '2026-01-08',
            'minutes' => 480,
            'idempotency_key' => 'pay-time-idempotent-001',
        ];

        $first = $service->create($workspace, $owner, $input);
        $replay = $service->create($workspace, $owner, $input);
        $this->assertSame($first, $replay);

        try {
            $service->create($workspace, $owner, [
                ...$input,
                'minutes' => 420,
                'idempotency_key' => 'pay-time-idempotent-002',
            ]);
            $this->fail('A second attendance record for the same employee/date must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entry_date', $exception->errors());
        }

        $this->assertDatabaseCount('payroll_time_entries', 1);
    }

    public function test_rejected_time_entry_can_be_replaced_without_losing_its_audit_history(): void
    {
        [$owner, $tenant, $workspace, , $employee, $period] = $this->createPayrollContext('Payroll rejected entry replacement');
        $service = app(PayrollTimeEntryService::class);

        $firstId = $service->create($workspace, $owner, [
            'period_id' => $period->getKey(),
            'employee_id' => $employee->getKey(),
            'entry_type' => 'attendance',
            'entry_date' => '2026-01-08',
            'minutes' => 480,
            'idempotency_key' => 'pay-time-rejected-first-001',
        ]);

        $service->reject($workspace, $owner, $firstId, 'مقدار حضور ثبت‌شده نیازمند اصلاح است.');

        $replacementId = $service->create($workspace, $owner, [
            'period_id' => $period->getKey(),
            'employee_id' => $employee->getKey(),
            'entry_type' => 'attendance',
            'entry_date' => '2026-01-08',
            'minutes' => 420,
            'idempotency_key' => 'pay-time-replacement-001',
        ]);

        $this->assertNotSame($firstId, $replacementId);
        $this->assertDatabaseCount('payroll_time_entries', 2);
        $this->assertDatabaseHas('payroll_time_entries', [
            'id' => $firstId,
            'status' => 'rejected',
            'minutes' => 480,
            'reviewed_by' => $owner->getKey(),
            'review_note' => 'مقدار حضور ثبت‌شده نیازمند اصلاح است.',
        ]);
        $this->assertDatabaseHas('payroll_time_entries', [
            'id' => $replacementId,
            'status' => 'submitted',
            'minutes' => 420,
            'reviewed_by' => null,
            'reviewed_at' => null,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'payroll.time_entry.rejected',
            'subject_type' => 'payroll_time_entry',
            'subject_id' => $firstId,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'payroll.time_entry.created',
            'subject_type' => 'payroll_time_entry',
            'subject_id' => $replacementId,
        ]);
    }

    public function test_database_rejects_duplicate_active_time_entries_without_using_the_service(): void
    {
        [$owner, $tenant, $workspace, , $employee, $period] = $this->createPayrollContext('Payroll active time entry database guard');
        $service = app(PayrollTimeEntryService::class);

        $entryId = $service->create($workspace, $owner, [
            'period_id' => $period->getKey(),
            'employee_id' => $employee->getKey(),
            'entry_type' => 'attendance',
            'entry_date' => '2026-01-08',
            'minutes' => 480,
            'idempotency_key' => 'pay-time-database-active-001',
        ]);

        $existing = get_object_vars(DB::table('payroll_time_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $entryId)
            ->firstOrFail());
        unset($existing['id'], $existing['active_duplicate_key']);
        $existing['idempotency_key'] = 'pay-time-database-active-002';
        $existing['payload_hash'] = hash('sha256', 'direct-database-duplicate');
        $existing['created_at'] = now();
        $existing['updated_at'] = now();

        try {
            DB::table('payroll_time_entries')->insert($existing);
            $this->fail('The database must reject a duplicate active employee/date/type entry even when the service is bypassed.');
        } catch (QueryException) {
            $this->assertDatabaseCount('payroll_time_entries', 1);
        }
    }

    public function test_zero_minute_attendance_is_rejected_and_does_not_count_as_a_working_day(): void
    {
        [$owner, , $workspace, , $employee, $period] = $this->createPayrollContext();
        $service = app(PayrollTimeEntryService::class);

        try {
            $service->create($workspace, $owner, [
                'period_id' => $period->getKey(),
                'employee_id' => $employee->getKey(),
                'entry_type' => 'attendance',
                'entry_date' => '2026-01-11',
                'minutes' => 0,
                'idempotency_key' => 'pay-time-zero-attendance',
            ]);
            $this->fail('Zero-minute attendance must be rejected; absence has its own entry type.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('minutes', $exception->errors());
        }

        $this->assertDatabaseCount('payroll_time_entries', 0);
    }

    public function test_time_entry_before_employee_hire_date_is_rejected(): void
    {
        [$owner, $tenant, $workspace, $branch, , $period] = $this->createPayrollContext('Payroll pre-hire time guard');
        $employee = app(CreatePayrollEmployee::class)->execute($workspace, $owner, [
            'employee_code' => 'PAY-PRE-HIRE',
            'full_name' => 'پرسنل تاریخ استخدام',
            'hired_at' => '2026-01-08',
            'branch_id' => $branch->getKey(),
        ]);

        try {
            app(PayrollTimeEntryService::class)->create($workspace, $owner, [
                'period_id' => $period->getKey(),
                'employee_id' => $employee->getKey(),
                'entry_type' => 'attendance',
                'entry_date' => '2026-01-07',
                'minutes' => 480,
                'idempotency_key' => 'pay-time-before-hire-001',
            ]);

            $this->fail('Attendance before the employee hire date must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entry_date', $exception->errors());
        }

        $this->assertDatabaseCount('payroll_time_entries', 0);
        $this->assertSame(
            (int) $employee->getKey(),
            (int) DB::table('payroll_employees')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('employee_code', 'PAY-PRE-HIRE')
                ->value('id'),
        );
    }

    public function test_unpaid_leave_cannot_be_submitted_with_paid_flag(): void
    {
        [$owner, , $workspace, , $employee, $period] = $this->createPayrollContext('Payroll unpaid leave consistency');

        try {
            app(PayrollTimeEntryService::class)->create($workspace, $owner, [
                'period_id' => $period->getKey(),
                'employee_id' => $employee->getKey(),
                'entry_type' => 'leave',
                'entry_date' => '2026-01-09',
                'minutes' => 240,
                'leave_type' => 'unpaid',
                'is_paid' => true,
                'idempotency_key' => 'pay-time-unpaid-paid-0001',
            ]);

            $this->fail('Unpaid leave must not be stored with a paid classification.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('is_paid', $exception->errors());
        }

        $this->assertDatabaseCount('payroll_time_entries', 0);
    }

    public function test_time_entry_must_belong_to_period_and_branch_access_scope(): void
    {
        [$owner, $tenant, $workspace, $branchA, $employeeA, $period] = $this->createPayrollContext('Payroll time branch scope');
        $branchB = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'Second payroll branch',
            'code' => 'PAY2',
            'is_main' => false,
        ]);
        $employeeB = app(CreatePayrollEmployee::class)->execute($workspace, $owner, [
            'employee_code' => 'PAY-EMP-B',
            'full_name' => 'پرسنل شعبه دوم',
            'hired_at' => '2025-01-01',
            'branch_id' => $branchB->getKey(),
        ]);

        $payrollRole = 'payroll_branch_manager_'.$workspace->getKey();
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $payrollRole,
            'name' => 'مدیر حقوق شعبه',
            'permissions' => json_encode(['payroll.view', 'payroll.manage'], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $manager = User::factory()->create();
        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $manager->getKey(),
            'role' => 'member',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $manager->getKey(),
            'role' => $payrollRole,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branchA->getKey(),
            'user_id' => $manager->getKey(),
            'role' => 'branch_manager',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(CurrentTenant::class)->set($tenant);
        $service = app(PayrollTimeEntryService::class);

        try {
            $service->create($workspace, $manager, [
                'period_id' => $period->getKey(),
                'employee_id' => $employeeB->getKey(),
                'entry_type' => 'attendance',
                'entry_date' => '2026-01-09',
                'minutes' => 480,
                'idempotency_key' => 'pay-time-foreign-branch',
            ]);
            $this->fail('A branch manager must not record time for another branch.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('payroll_time_entries', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'employee_id' => $employeeB->getKey(),
            ]);
        }

        $this->assertSame([], $service->pageData($workspace, $manager)['entries']);

        $unassigned = User::factory()->create();
        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $unassigned->getKey(),
            'role' => 'member',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $unassigned->getKey(),
            'role' => $payrollRole,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $unassignedPage = $service->pageData($workspace, $unassigned);
        $this->assertFalse($unassignedPage['canManage']);
        $this->assertSame([], $unassignedPage['entries']);
        $this->assertSame([], $unassignedPage['employees']);
    }

    public function test_time_entry_mutations_authorize_workspace_before_looking_up_record_ids(): void
    {
        [$owner, $tenant, $workspace, $branch, $employee, $period] = $this->createPayrollContext('Payroll time authorization order');
        $role = 'payroll_view_only_'.$workspace->getKey();

        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $role,
            'name' => 'فقط مشاهده حقوق',
            'permissions' => json_encode(['payroll.view'], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $viewer = User::factory()->create();
        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $viewer->getKey(),
            'role' => 'member',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $viewer->getKey(),
            'role' => $role,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $viewer->getKey(),
            'role' => 'branch_viewer',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(CurrentTenant::class)->set($tenant);
        $service = app(PayrollTimeEntryService::class);

        try {
            $service->create($workspace, $viewer, [
                'period_id' => 999999,
                'employee_id' => $employee->getKey(),
                'entry_type' => 'attendance',
                'entry_date' => '2026-01-12',
                'minutes' => 480,
                'idempotency_key' => 'pay-time-viewer-create-01',
            ]);
            $this->fail('A view-only member must be rejected before period lookup.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('payroll_time_entries', 0);
        }

        try {
            $service->approve($workspace, $viewer, 999999);
            $this->fail('A view-only member must be rejected before entry lookup.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('payroll_time_entries', 0);
        }
    }

    public function test_time_entries_cannot_be_added_to_a_locked_period_or_outside_its_dates(): void
    {
        [$owner, $tenant, $workspace, , $employee, $period] = $this->createPayrollContext();
        $service = app(PayrollTimeEntryService::class);

        try {
            $service->create($workspace, $owner, [
                'period_id' => $period->getKey(),
                'employee_id' => $employee->getKey(),
                'entry_type' => 'attendance',
                'entry_date' => '2026-02-01',
                'minutes' => 480,
                'idempotency_key' => 'pay-time-outside-period',
            ]);
            $this->fail('An entry outside the period must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entry_date', $exception->errors());
        }

        DB::table('payroll_periods')->where('id', $period->getKey())->update(['status' => 'locked']);

        try {
            $service->create($workspace, $owner, [
                'period_id' => $period->getKey(),
                'employee_id' => $employee->getKey(),
                'entry_type' => 'attendance',
                'entry_date' => '2026-01-10',
                'minutes' => 480,
                'idempotency_key' => 'pay-time-locked-period',
            ]);
            $this->fail('A locked period must not accept time entries.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('period_id', $exception->errors());
        }
    }

    private function createPayrollContext(string $name = 'Payroll time entries'): array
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
            'name' => 'Main payroll branch',
            'code' => 'PAYMAIN',
            'is_main' => true,
        ]);
        app(CurrentTenant::class)->set($tenant);
        $employee = app(CreatePayrollEmployee::class)->execute($workspace, $owner, [
            'employee_code' => 'PAY-EMP-001',
            'full_name' => 'کارمند آزمون',
            'hired_at' => '2025-01-01',
            'branch_id' => $branch->getKey(),
        ]);
        $period = app(CreatePayrollPeriod::class)->execute($workspace, $owner, [
            'period_code' => '2026-01',
            'title' => 'ژانویه ۲۰۲۶',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-01-31',
        ]);

        return [$owner, $tenant, $workspace, $branch, $employee, $period];
    }
}
