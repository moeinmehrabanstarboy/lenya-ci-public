<?php

namespace Tests\Feature\Payroll;

use App\Models\AuditEvent;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\PayrollPeriod;
use App\Models\PayrollRun;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Payroll\CreatePayrollPeriod;
use App\Services\Payroll\CreatePayrollRun;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PayrollPeriodAndRunCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_a_workspace_period_and_audit_its_creation(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('Payroll period');

        app(CurrentTenant::class)->set($tenant);

        $period = app(CreatePayrollPeriod::class)->execute($workspace, $owner, [
            'period_code' => '1405-09',
            'title' => 'آذر ۱۴۰۵',
            'starts_on' => '2026-11-22',
            'ends_on' => '2026-12-21',
            'payable_on' => '2026-12-25',
        ]);

        $this->assertSame('1405-09', $period->period_code);
        $this->assertSame('draft', $period->status);
        $this->assertDatabaseHas('payroll_periods', [
            'id' => $period->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'period_code' => '1405-09',
        ]);

        $event = AuditEvent::query()
            ->where('event_key', 'payroll.period.created')
            ->where('subject_id', $period->getKey())
            ->firstOrFail();

        $this->assertSame('payroll_period', $event->subject_type);
        $this->assertSame('1405-09', $event->metadata['period_code']);
        $this->assertSame('2026-11-22', $event->metadata['starts_on']);
        $this->assertSame('2026-12-21', $event->metadata['ends_on']);
        $this->assertTrue($event->metadata['has_payable_date']);
    }

    public function test_period_creation_rejects_overlapping_ranges_including_shared_boundary_days(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('Payroll period overlap');

        app(CurrentTenant::class)->set($tenant);
        $creator = app(CreatePayrollPeriod::class);

        $creator->execute($workspace, $owner, [
            'period_code' => '2026-01',
            'title' => 'January',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-01-31',
        ]);

        try {
            $creator->execute($workspace, $owner, [
                'period_code' => '2026-02',
                'title' => 'February overlap',
                'starts_on' => '2026-01-31',
                'ends_on' => '2026-02-28',
            ]);

            $this->fail('A shared boundary day is an overlapping calendar period.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('starts_on', $exception->errors());
        }

        $this->assertDatabaseCount('payroll_periods', 1);
    }

    public function test_run_creation_is_idempotent_and_records_only_safe_audit_metadata(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('Payroll run idempotency');

        app(CurrentTenant::class)->set($tenant);
        $period = app(CreatePayrollPeriod::class)->execute($workspace, $owner, [
            'period_code' => '2026-03',
            'title' => 'March',
            'starts_on' => '2026-03-01',
            'ends_on' => '2026-03-31',
        ]);

        $input = [
            'period_id' => $period->getKey(),
            'branch_id' => $branch->getKey(),
            'currency' => 'IRR',
            'idempotency_key' => 'payroll-run-march-main',
        ];

        $creator = app(CreatePayrollRun::class);
        $first = $creator->execute($workspace, $owner, $input);
        $replayed = $creator->execute($workspace, $owner, $input);

        $this->assertSame($first->getKey(), $replayed->getKey());
        $this->assertSame('branch:'.$branch->getKey().':IRR', $first->run_scope_key);
        $this->assertSame(1, (int) $first->revision);
        $this->assertSame('draft', $first->status);
        $this->assertArrayNotHasKey('idempotency_key', $first->toArray());

        $event = AuditEvent::query()
            ->where('event_key', 'payroll.run.created')
            ->where('subject_id', $first->getKey())
            ->firstOrFail();

        $this->assertSame('payroll_run', $event->subject_type);
        $this->assertSame($period->getKey(), $event->metadata['period_id']);
        $this->assertSame($branch->getKey(), $event->metadata['branch_id']);
        $this->assertSame('IRR', $event->metadata['currency']);
        $this->assertDatabaseCount('payroll_runs', 1);
    }

    public function test_payroll_disbursement_audit_normalizes_counts_without_requiring_role_metadata(): void
    {
        [$owner, $tenant, $workspace, , $period, $run] = $this->createPayrollRunForAudit();

        app(RecordAuditEvent::class)->execute(
            $tenant,
            $workspace,
            $owner,
            'payroll.disbursement.payables_created',
            (int) $run->getKey(),
            [
                'period_id' => (int) $period->getKey(),
                'journal_entry_id' => 987,
                'employee_count' => 3,
                'payable_count' => 3,
                'currency' => 'IRR',
            ],
        );

        $event = AuditEvent::query()
            ->where('event_key', 'payroll.disbursement.payables_created')
            ->where('subject_id', $run->getKey())
            ->firstOrFail();

        $this->assertSame('payroll_run', $event->subject_type);
        $this->assertSame(3, $event->metadata['employee_count']);
        $this->assertSame(3, $event->metadata['payable_count']);
        $this->assertSame((int) $period->getKey(), $event->metadata['period_id']);
        $this->assertSame(987, $event->metadata['journal_entry_id']);
        $this->assertSame('IRR', $event->metadata['currency']);
        $this->assertArrayNotHasKey('role', $event->metadata);
    }

    public function test_payroll_disbursement_audit_rejects_mismatched_employee_and_payable_counts(): void
    {
        [$owner, $tenant, $workspace, , $period, $run] = $this->createPayrollRunForAudit();

        try {
            app(RecordAuditEvent::class)->execute(
                $tenant,
                $workspace,
                $owner,
                'payroll.disbursement.payables_created',
                (int) $run->getKey(),
                [
                    'period_id' => (int) $period->getKey(),
                    'journal_entry_id' => 987,
                    'employee_count' => 3,
                    'payable_count' => 2,
                    'currency' => 'IRR',
                ],
            );

            $this->fail('Payroll payable audit counts must match the payslip count.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame(
                'Payroll payable audit counts must match the payslip count.',
                $exception->getMessage(),
            );
        }

        $this->assertDatabaseMissing('audit_events', [
            'event_key' => 'payroll.disbursement.payables_created',
            'subject_id' => $run->getKey(),
        ]);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: Branch, 4: PayrollPeriod, 5: PayrollRun}
     */
    private function createPayrollRunForAudit(): array
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('Payroll disbursement audit');
        app(CurrentTenant::class)->set($tenant);

        $period = app(CreatePayrollPeriod::class)->execute($workspace, $owner, [
            'period_code' => 'PAYROLL-AUDIT-'.strtoupper(substr((string) $owner->getKey(), -6)),
            'title' => 'دوره آزمایشی حسابرسی حقوق',
            'starts_on' => '2026-03-01',
            'ends_on' => '2026-03-31',
        ]);
        $run = app(CreatePayrollRun::class)->execute($workspace, $owner, [
            'period_id' => $period->getKey(),
            'branch_id' => $branch->getKey(),
            'currency' => 'IRR',
            'idempotency_key' => 'payroll-audit-'.$owner->getKey(),
        ]);

        return [$owner, $tenant, $workspace, $branch, $period, $run];
    }

    public function test_separate_branch_runs_can_share_a_period_and_revision_without_colliding(): void
    {
        [$owner, $tenant, $workspace, $firstBranch] = $this->createBusinessWorkspace('Payroll branch scoped runs');

        app(CurrentTenant::class)->set($tenant);

        $secondBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'Second branch',
            'code' => 'SECOND',
            'is_main' => false,
        ]);

        $period = app(CreatePayrollPeriod::class)->execute($workspace, $owner, [
            'period_code' => '2026-04',
            'title' => 'April',
            'starts_on' => '2026-04-01',
            'ends_on' => '2026-04-30',
        ]);

        $creator = app(CreatePayrollRun::class);
        $firstRun = $creator->execute($workspace, $owner, [
            'period_id' => $period->getKey(),
            'branch_id' => $firstBranch->getKey(),
            'currency' => 'IRR',
            'idempotency_key' => 'payroll-april-main',
        ]);
        $secondRun = $creator->execute($workspace, $owner, [
            'period_id' => $period->getKey(),
            'branch_id' => $secondBranch->getKey(),
            'currency' => 'IRR',
            'idempotency_key' => 'payroll-april-second',
        ]);

        $this->assertSame(1, (int) $firstRun->revision);
        $this->assertSame(1, (int) $secondRun->revision);
        $this->assertNotSame($firstRun->run_scope_key, $secondRun->run_scope_key);
        $this->assertSame('branch:'.$firstBranch->getKey().':IRR', $firstRun->run_scope_key);
        $this->assertSame('branch:'.$secondBranch->getKey().':IRR', $secondRun->run_scope_key);
        $this->assertDatabaseCount('payroll_runs', 2);
    }

    public function test_reusing_an_idempotency_key_for_a_different_branch_is_rejected(): void
    {
        [$owner, $tenant, $workspace, $firstBranch] = $this->createBusinessWorkspace('Payroll idempotency conflict');

        app(CurrentTenant::class)->set($tenant);

        $secondBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'Conflict branch',
            'code' => 'CONFLICT',
            'is_main' => false,
        ]);

        $period = app(CreatePayrollPeriod::class)->execute($workspace, $owner, [
            'period_code' => '2026-05',
            'title' => 'May',
            'starts_on' => '2026-05-01',
            'ends_on' => '2026-05-31',
        ]);

        $creator = app(CreatePayrollRun::class);
        $creator->execute($workspace, $owner, [
            'period_id' => $period->getKey(),
            'branch_id' => $firstBranch->getKey(),
            'currency' => 'IRR',
            'idempotency_key' => 'payroll-same-key',
        ]);

        try {
            $creator->execute($workspace, $owner, [
                'period_id' => $period->getKey(),
                'branch_id' => $secondBranch->getKey(),
                'currency' => 'IRR',
                'idempotency_key' => 'payroll-same-key',
            ]);

            $this->fail('The same idempotency key cannot be reused for a different scope.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $this->assertDatabaseCount('payroll_runs', 1);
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
