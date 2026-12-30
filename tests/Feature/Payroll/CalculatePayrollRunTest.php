<?php

namespace Tests\Feature\Payroll;

use App\Models\LedgerEntry;
use App\Models\AuditEvent;
use App\Models\Branch;
use App\Models\LedgerEntry;
use App\Models\PayrollComponent;
use App\Models\PayrollEmployee;
use App\Models\PayrollRuleSet;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\ChartOfAccounts;
use App\Services\Financial\ChequeManagementService;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\ReverseFinancialTransaction;
use App\Services\Payroll\ActivatePayrollContract;
use App\Services\Payroll\ActivatePayrollRuleSet;
use App\Services\Payroll\ApprovePayrollRun;
use App\Services\Payroll\CalculatePayrollRun;
use App\Services\Payroll\CreatePayrollContract;
use App\Services\Payroll\CreatePayrollEmployee;
use App\Services\Payroll\CreatePayrollPeriod;
use App\Services\Payroll\CreatePayrollRuleSet;
use App\Services\Payroll\CreatePayrollRun as CreateRun;
use App\Services\Payroll\LockPayrollPeriod;
use App\Services\Payroll\PayrollRunCorrectionService;
use App\Services\Payroll\PayrollTimeEntryService;
use App\Services\Payroll\PostPayrollRunToLedger;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CalculatePayrollRunTest extends TestCase
{
    use RefreshDatabase;

    private ?User $ruleReviewer = null;

    public function test_workspace_and_branch_scoped_runs_cannot_overlap_for_same_period_and_currency(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('Payroll mixed scope prevention');
        app(CurrentTenant::class)->set($tenant);

        $this->createActiveEmployee($workspace, $owner, (int) $branch->getKey(), 'PAY-MIXED-SCOPE');

        $branchFirstPeriod = app(CreatePayrollPeriod::class)->execute($workspace, $owner, [
            'period_code' => 'PAY-MIXED-BRANCH-FIRST',
            'title' => 'Branch-first payroll',
            'starts_on' => '2026-03-21',
            'ends_on' => '2026-04-20',
        ]);
        app(CreateRun::class)->execute($workspace, $owner, [
            'period_id' => $branchFirstPeriod->getKey(),
            'branch_id' => $branch->getKey(),
            'currency' => 'IRR',
            'idempotency_key' => 'payroll-branch-first',
        ]);

        try {
            app(CreateRun::class)->execute($workspace, $owner, [
                'period_id' => $branchFirstPeriod->getKey(),
                'currency' => 'IRR',
                'idempotency_key' => 'payroll-workspace-after',
            ]);
            $this->fail('A workspace-wide run must not overlap a branch-scoped run.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('branch_id', $exception->errors());
        }

        $workspaceFirstPeriod = app(CreatePayrollPeriod::class)->execute($workspace, $owner, [
            'period_code' => 'PAY-MIXED-WORKSPACE-FIRST',
            'title' => 'Workspace-first payroll',
            'starts_on' => '2026-04-21',
            'ends_on' => '2026-05-20',
        ]);
        app(CreateRun::class)->execute($workspace, $owner, [
            'period_id' => $workspaceFirstPeriod->getKey(),
            'currency' => 'IRR',
            'idempotency_key' => 'payroll-workspace-first',
        ]);

        try {
            app(CreateRun::class)->execute($workspace, $owner, [
                'period_id' => $workspaceFirstPeriod->getKey(),
                'branch_id' => $branch->getKey(),
                'currency' => 'IRR',
                'idempotency_key' => 'payroll-branch-after',
            ]);
            $this->fail('A branch-scoped run must not overlap a workspace-wide run.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('branch_id', $exception->errors());
        }

        $this->assertDatabaseCount('payroll_runs', 2);
    }

    public function test_run_calculates_and_persists_payslips_using_active_rule_versions(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('Payroll calculation');
        app(CurrentTenant::class)->set($tenant);

        $employee = $this->createActiveEmployee($workspace, $owner, $branch->getKey(), 'PAY-001');
        $this->createPayrollComponent($workspace, $owner, 'ALLOWANCE', 'مزایای ماهانه', 'earning', true, false);
        $this->createPayrollComponent($workspace, $owner, 'ADVANCE', 'مساعده', 'deduction', false, false);
        [$taxRules, $insuranceRules] = $this->createActiveRules($workspace, $owner, '2026-03-21', null, 'year_to_date');

        $period = app(CreatePayrollPeriod::class)->execute($workspace, $owner, [
            'period_code' => 'PAY-2026-03',
            'title' => 'Payroll March',
            'starts_on' => '2026-03-21',
            'ends_on' => '2026-04-20',
        ]);
        $run = app(CreateRun::class)->execute($workspace, $owner, [
            'period_id' => $period->getKey(),
            'branch_id' => $branch->getKey(),
            'currency' => 'IRR',
            'idempotency_key' => 'payroll-calc-2026-03',
        ]);

        $input = [
            'employee_inputs' => [
                [
                    'employee_id' => $employee->getKey(),
                    'earnings' => [
                        [
                            'code' => 'ALLOWANCE',
                            'description' => 'مزایای ماهانه',
                            'amount' => '2000',
                            'is_taxable' => false,
                            'is_insurable' => false,
                        ],
                    ],
                    'deductions' => [
                        [
                            'code' => 'ADVANCE',
                            'description' => 'مساعده',
                            'amount' => '1000',
                            'is_taxable' => false,
                            'is_insurable' => false,
                        ],
                    ],
                    'taxable_income_ytd' => '22000',
                    'tax_paid_ytd' => '1000',
                ],
            ],
        ];

        $calculated = app(CalculatePayrollRun::class)->execute(
            $workspace,
            $owner,
            (int) $run->getKey(),
            $input,
        );

        $this->assertSame('calculated', $calculated->status);
        $this->assertSame(1, (int) $calculated->employee_count);
        $this->assertSame('12000.0000', $calculated->gross_total);
        $this->assertSame('1000.0000', $calculated->deduction_total);
        $this->assertSame('0.0000', $calculated->tax_total);
        $this->assertSame('0.0000', $calculated->employee_insurance_total);
        $this->assertSame('0.0000', $calculated->employer_insurance_total);
        $this->assertSame('11000.0000', $calculated->net_total);
        $this->assertSame($taxRules->getKey(), $calculated->tax_rule_set_id);
        $this->assertSame($insuranceRules->getKey(), $calculated->insurance_rule_set_id);

        $this->assertDatabaseHas('payroll_slips', [
            'run_id' => $run->getKey(),
            'employee_id' => $employee->getKey(),
            'gross_amount' => '12000.0000',
            'deduction_amount' => '1000.0000',
            'net_amount' => '11000.0000',
            'status' => 'draft',
        ]);
        $slipId = (int) DB::table('payroll_slips')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('run_id', $run->getKey())
            ->value('id');
        $this->assertDatabaseCount('payroll_slip_calculation_snapshots', 1);

        $snapshotRecord = DB::table('payroll_slip_calculation_snapshots')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('slip_id', $slipId)
            ->first(['snapshot_version', 'snapshot_ciphertext', 'snapshot_hash']);

        $this->assertNotNull($snapshotRecord);
        $this->assertSame('lenya.payroll.calculation.v1', $snapshotRecord->snapshot_version);
        $this->assertStringNotContainsString('22000', $snapshotRecord->snapshot_ciphertext);

        $snapshotJson = Crypt::decryptString((string) $snapshotRecord->snapshot_ciphertext);
        $snapshot = json_decode($snapshotJson, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(hash('sha256', $snapshotJson), $snapshotRecord->snapshot_hash);
        $this->assertSame($slipId, $snapshot['scope']['slip_id']);
        $this->assertSame((int) $employee->getKey(), $snapshot['scope']['employee_id']);
        $contractId = (int) DB::table('payroll_slips')->where('id', $slipId)->value('contract_id');
        $this->assertSame($contractId, $snapshot['scope']['contract_id']);
        $this->assertSame('22000', $snapshot['inputs']['submitted']['taxable_income_ytd']);
        $this->assertSame('1000', $snapshot['inputs']['submitted']['tax_paid_ytd']);
        $this->assertSame('1000', $snapshot['inputs']['resolved']['tax_paid_ytd']);
        $this->assertSame('year_to_date', $snapshot['rules']['income_tax']['rules']['basis']);
        $this->assertSame('tax-run-v1', $snapshot['rules']['income_tax']['version']);
        $this->assertSame('10000.0000', $snapshot['contract']['base_salary']);
        $this->assertSame('12000.0000', $snapshot['result']['gross_total']);
        $this->assertSame('11000.0000', $snapshot['result']['net_total']);

        try {
            DB::table('payroll_slip_calculation_snapshots')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('slip_id', $slipId)
                ->update(['snapshot_hash' => str_repeat('0', 64)]);
            $this->fail('Payroll calculation snapshots must reject updates at database level.');
        } catch (QueryException) {
            $this->assertSame(
                $snapshotRecord->snapshot_hash,
                DB::table('payroll_slip_calculation_snapshots')->where('slip_id', $slipId)->value('snapshot_hash'),
            );
        }

        try {
            DB::table('payroll_slip_calculation_snapshots')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('slip_id', $slipId)
                ->delete();
            $this->fail('Payroll calculation snapshots must reject deletes at database level.');
        } catch (QueryException) {
            $this->assertDatabaseCount('payroll_slip_calculation_snapshots', 1);
        }

        $this->assertDatabaseCount('payroll_slip_lines', 3);
        $this->assertDatabaseHas('payroll_slip_lines', [
            'slip_id' => DB::table('payroll_slips')->where('run_id', $run->getKey())->value('id'),
            'component_code' => 'ALLOWANCE',
            'is_taxable' => true,
            'is_insurable' => false,
        ]);

        $event = AuditEvent::query()
            ->where('event_key', 'payroll.run.calculated')
            ->where('subject_id', $run->getKey())
            ->firstOrFail();

        $this->assertSame('payroll_run', $event->subject_type);
        $this->assertSame(1, $event->metadata['employee_count']);
        $this->assertSame('tax-run-v1', $event->metadata['tax_rule_version']);
    }

    public function test_payroll_run_fails_closed_when_contract_starts_inside_the_period(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('Payroll mid-period contract start');
        app(CurrentTenant::class)->set($tenant);

        $employee = $this->createActiveEmployee(
            $workspace,
            $owner,
            (int) $branch->getKey(),
            'PAY-MID-START',
        );
        $this->createActiveRules($workspace, $owner);

        $contractId = (int) DB::table('payroll_contracts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('employee_id', $employee->getKey())
            ->where('status', 'active')
            ->value('id');

        DB::table('payroll_contracts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $contractId)
            ->update(['starts_on' => '2026-03-22']);

        $period = app(CreatePayrollPeriod::class)->execute($workspace, $owner, [
            'period_code' => 'PAY-MID-START',
            'title' => 'Payroll mid-period contract start',
            'starts_on' => '2026-03-21',
            'ends_on' => '2026-04-20',
        ]);
        $run = app(CreateRun::class)->execute($workspace, $owner, [
            'period_id' => $period->getKey(),
            'branch_id' => $branch->getKey(),
            'currency' => 'IRR',
            'idempotency_key' => 'payroll-mid-period-start',
        ]);

        try {
            app(CalculatePayrollRun::class)->execute(
                $workspace,
                $owner,
                (int) $run->getKey(),
                [],
            );

            $this->fail('A contract that starts inside the payroll period must not be prorated without an approved policy.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('employee_inputs', $exception->errors());
        }

        $this->assertDatabaseCount('payroll_slips', 0);
        $this->assertDatabaseCount('payroll_slip_calculation_snapshots', 0);
        $this->assertDatabaseHas('payroll_runs', [
            'id' => $run->getKey(),
            'status' => 'draft',
        ]);
    }

    public function test_payroll_run_fails_closed_when_contract_ends_inside_the_period(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('Payroll mid-period contract end');
        app(CurrentTenant::class)->set($tenant);

        $employee = $this->createActiveEmployee(
            $workspace,
            $owner,
            (int) $branch->getKey(),
            'PAY-MID-END',
        );
        $this->createActiveRules($workspace, $owner);

        $contractId = (int) DB::table('payroll_contracts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('employee_id', $employee->getKey())
            ->where('status', 'active')
            ->value('id');

        DB::table('payroll_contracts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $contractId)
            ->update(['ends_on' => '2026-04-19']);

        $period = app(CreatePayrollPeriod::class)->execute($workspace, $owner, [
            'period_code' => 'PAY-MID-END',
            'title' => 'Payroll mid-period contract end',
            'starts_on' => '2026-03-21',
            'ends_on' => '2026-04-20',
        ]);
        $run = app(CreateRun::class)->execute($workspace, $owner, [
            'period_id' => $period->getKey(),
            'branch_id' => $branch->getKey(),
            'currency' => 'IRR',
            'idempotency_key' => 'payroll-mid-period-end',
        ]);

        try {
            app(CalculatePayrollRun::class)->execute(
                $workspace,
                $owner,
                (int) $run->getKey(),
                [],
            );

            $this->fail('A contract that ends inside the payroll period must not be prorated without an approved policy.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('employee_inputs', $exception->errors());
        }

        $this->assertDatabaseCount('payroll_slips', 0);
        $this->assertDatabaseCount('payroll_slip_calculation_snapshots', 0);
        $this->assertDatabaseHas('payroll_runs', [
            'id' => $run->getKey(),
            'status' => 'draft',
        ]);
    }

    public function test_daily_run_fails_closed_until_a_reviewed_workday_duration_policy_exists(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('Payroll daily duration policy gate');
        app(CurrentTenant::class)->set($tenant);

        $employee = $this->createActiveEmployee(
            $workspace,
            $owner,
            (int) $branch->getKey(),
            'PAY-DAILY-POLICY-GATE',
        );
        // Keep the employee's hire date strictly before the first attendance
        // day; the work-time policy guard is not a same-day hire test.
        DB::table('payroll_employees')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $employee->getKey())
            ->update(['hired_at' => '2026-03-20']);
        $this->createActiveRules($workspace, $owner);

        DB::table('payroll_contracts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('employee_id', $employee->getKey())
            ->where('status', 'active')
            ->update(['pay_frequency' => 'daily']);

        $period = app(CreatePayrollPeriod::class)->execute($workspace, $owner, [
            'period_code' => 'PAY-DAILY-POLICY-GATE',
            'title' => 'Payroll daily policy gate',
            'starts_on' => '2026-03-21',
            'ends_on' => '2026-03-21',
            'pay_frequency' => 'daily',
        ]);
        $run = app(CreateRun::class)->execute($workspace, $owner, [
            'period_id' => $period->getKey(),
            'branch_id' => $branch->getKey(),
            'currency' => 'IRR',
            'idempotency_key' => 'payroll-daily-policy-gate',
        ]);

        $timeEntries = app(PayrollTimeEntryService::class);
        $entryId = $timeEntries->create($workspace, $owner, [
            'period_id' => $period->getKey(),
            'employee_id' => $employee->getKey(),
            'entry_type' => 'attendance',
            'entry_date' => '2026-03-21',
            'minutes' => 1,
            'idempotency_key' => 'payroll-daily-one-minute-attendance',
        ]);
        $timeEntries->approve($workspace, $owner, $entryId);

        try {
            app(CalculatePayrollRun::class)->execute($workspace, $owner, (int) $run->getKey(), []);
            $this->fail('A daily salary must not treat one minute of attendance as a full payable day without an approved work-time policy.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('pay_frequency', $exception->errors());
        }

        $this->assertDatabaseCount('payroll_slips', 0);
        $this->assertDatabaseCount('payroll_slip_calculation_snapshots', 0);
        $this->assertDatabaseHas('payroll_runs', [
            'id' => $run->getKey(),
            'status' => 'draft',
        ]);
    }

    public function test_monthly_run_fails_closed_when_employee_is_hired_mid_period_without_proration_policy(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('Payroll mid-period monthly hire');
        app(CurrentTenant::class)->set($tenant);

        $employee = $this->createActiveEmployee(
            $workspace,
            $owner,
            (int) $branch->getKey(),
            'PAY-MONTHLY-MID-HIRE',
        );
        $this->createActiveRules($workspace, $owner);

        DB::table('payroll_employees')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $employee->getKey())
            ->update(['hired_at' => '2026-03-25']);

        $period = app(CreatePayrollPeriod::class)->execute($workspace, $owner, [
            'period_code' => 'PAY-MONTHLY-MID-HIRE',
            'title' => 'Payroll monthly mid-period hire',
            'starts_on' => '2026-03-21',
            'ends_on' => '2026-04-20',
            'pay_frequency' => 'monthly',
        ]);
        $run = app(CreateRun::class)->execute($workspace, $owner, [
            'period_id' => $period->getKey(),
            'branch_id' => $branch->getKey(),
            'currency' => 'IRR',
            'idempotency_key' => 'payroll-monthly-mid-hire',
        ]);

        try {
            app(CalculatePayrollRun::class)->execute($workspace, $owner, (int) $run->getKey(), []);
            $this->fail('A mid-period monthly hire must not receive a full monthly salary before an approved proration policy exists.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('hired_at', $exception->errors());
        }

        $this->assertDatabaseCount('payroll_slips', 0);
        $this->assertDatabaseCount('payroll_slip_calculation_snapshots', 0);
        $this->assertDatabaseHas('payroll_runs', ['id' => $run->getKey(), 'status' => 'draft']);
    }

    public function test_weekly_run_fails_closed_when_employee_is_hired_mid_week_without_proration_policy(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('Payroll mid-week hire');
        app(CurrentTenant::class)->set($tenant);

        $employee = $this->createActiveEmployee(
            $workspace,
            $owner,
            (int) $branch->getKey(),
            'PAY-WEEKLY-MID-HIRE',
        );
        $this->createActiveRules($workspace, $owner);

        DB::table('payroll_employees')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $employee->getKey())
            ->update(['hired_at' => '2026-03-24']);
        DB::table('payroll_contracts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('employee_id', $employee->getKey())
            ->where('status', 'active')
            ->update(['pay_frequency' => 'weekly']);

        $period = app(CreatePayrollPeriod::class)->execute($workspace, $owner, [
            'period_code' => 'PAY-WEEKLY-MID-HIRE',
            'title' => 'Payroll weekly mid-week hire',
            'starts_on' => '2026-03-21',
            'ends_on' => '2026-03-27',
            'pay_frequency' => 'weekly',
        ]);
        $run = app(CreateRun::class)->execute($workspace, $owner, [
            'period_id' => $period->getKey(),
            'branch_id' => $branch->getKey(),
            'currency' => 'IRR',
            'idempotency_key' => 'payroll-weekly-mid-hire',
        ]);

        try {
            app(CalculatePayrollRun::class)->execute($workspace, $owner, (int) $run->getKey(), []);
            $this->fail('A mid-week hire must not receive a full weekly salary before an approved proration policy exists.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('hired_at', $exception->errors());
        }

        $this->assertDatabaseCount('payroll_slips', 0);
        $this->assertDatabaseCount('payroll_slip_calculation_snapshots', 0);
        $this->assertDatabaseHas('payroll_runs', ['id' => $run->getKey(), 'status' => 'draft']);
    }

    public function test_monthly_run_fails_closed_for_approved_leave_absence_and_overtime_entries(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('Payroll time policy fail closed');
        app(CurrentTenant::class)->set($tenant);

        $employee = $this->createActiveEmployee(
            $workspace,
            $owner,
            (int) $branch->getKey(),
            'PAY-TIME-GUARD',
        );
        $this->createActiveRules($workspace, $owner);

        $period = app(CreatePayrollPeriod::class)->execute($workspace, $owner, [
            'period_code' => 'PAY-TIME-POLICY-GUARD',
            'title' => 'Payroll time policy guard',
            'starts_on' => '2026-03-21',
            'ends_on' => '2026-04-20',
        ]);
        $run = app(CreateRun::class)->execute($workspace, $owner, [
            'period_id' => $period->getKey(),
            'branch_id' => $branch->getKey(),
            'currency' => 'IRR',
            'idempotency_key' => 'payroll-time-policy-guard',
        ]);

        foreach ([
            ['type' => 'leave', 'date' => '2026-03-22', 'leave_type' => 'annual', 'is_paid' => true],
            ['type' => 'absence', 'date' => '2026-03-23', 'leave_type' => null, 'is_paid' => null],
            ['type' => 'overtime', 'date' => '2026-03-24', 'leave_type' => null, 'is_paid' => null],
        ] as $entry) {
            $idempotencyKey = 'pay-time-policy-'.$entry['type'];

            DB::table('payroll_time_entries')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'period_id' => $period->getKey(),
                'employee_id' => $employee->getKey(),
                'branch_id' => $branch->getKey(),
                'entry_type' => $entry['type'],
                'entry_date' => $entry['date'],
                'minutes' => 60,
                'leave_type' => $entry['leave_type'],
                'is_paid' => $entry['is_paid'],
                'status' => 'approved',
                'source' => 'manual',
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => hash('sha256', $idempotencyKey),
                'created_by' => $owner->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            try {
                app(CalculatePayrollRun::class)->execute(
                    $workspace,
                    $owner,
                    (int) $run->getKey(),
                );
                $this->fail('Monthly payroll must fail closed for '.$entry['type'].' until an approved policy exists.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('time_entries', $exception->errors());
            }

            $this->assertDatabaseCount('payroll_slips', 0);
            $this->assertDatabaseHas('payroll_runs', [
                'id' => $run->getKey(),
                'status' => 'draft',
            ]);

            DB::table('payroll_time_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->delete();
        }
    }

    public function test_run_rejects_unregistered_variable_pay_components_without_persisting_slips(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('Payroll unregistered component');
        app(CurrentTenant::class)->set($tenant);

        $employee = $this->createActiveEmployee($workspace, $owner, $branch->getKey(), 'PAY-UNREGISTERED');
        $this->createActiveRules($workspace, $owner);
        $period = app(CreatePayrollPeriod::class)->execute($workspace, $owner, [
            'period_code' => 'PAY-UNREGISTERED-COMPONENT',
            'title' => 'Payroll unregistered component',
            'starts_on' => '2026-03-21',
            'ends_on' => '2026-04-20',
        ]);
        $run = app(CreateRun::class)->execute($workspace, $owner, [
            'period_id' => $period->getKey(),
            'branch_id' => $branch->getKey(),
            'currency' => 'IRR',
            'idempotency_key' => 'payroll-unregistered-component',
        ]);

        try {
            app(CalculatePayrollRun::class)->execute($workspace, $owner, (int) $run->getKey(), [
                'employee_inputs' => [[
                    'employee_id' => $employee->getKey(),
                    'earnings' => [[
                        'code' => 'UNREGISTERED_COMPONENT',
                        'amount' => '500',
                        'is_taxable' => false,
                        'is_insurable' => false,
                    ]],
                    'deductions' => [],
                ]],
            ]);
            $this->fail('A variable pay line must reference an active trusted component.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('employee_inputs', $exception->errors());
        }

        $this->assertDatabaseCount('payroll_slips', 0);
        $this->assertDatabaseHas('payroll_runs', [
            'id' => $run->getKey(),
            'status' => 'draft',
        ]);
    }

    public function test_variable_pay_amounts_require_explicit_decimal_strings_or_integers(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('Payroll strict decimal input');
        app(CurrentTenant::class)->set($tenant);

        $employee = $this->createActiveEmployee($workspace, $owner, $branch->getKey(), 'PAY-STRICT-DECIMAL');
        $this->createPayrollComponent($workspace, $owner, 'ALLOWANCE', 'مزایای ماهانه', 'earning', true, false);
        $this->createActiveRules($workspace, $owner);
        $period = app(CreatePayrollPeriod::class)->execute($workspace, $owner, [
            'period_code' => 'PAY-STRICT-DECIMAL',
            'title' => 'Payroll strict decimal input',
            'starts_on' => '2026-03-21',
            'ends_on' => '2026-04-20',
        ]);
        $run = app(CreateRun::class)->execute($workspace, $owner, [
            'period_id' => $period->getKey(),
            'branch_id' => $branch->getKey(),
            'currency' => 'IRR',
            'idempotency_key' => 'payroll-strict-decimal',
        ]);

        foreach ([
            ['code' => 'ALLOWANCE', 'amount' => 0.1],
            ['code' => 'ALLOWANCE'],
        ] as $invalidLine) {
            try {
                app(CalculatePayrollRun::class)->execute($workspace, $owner, (int) $run->getKey(), [
                    'employee_inputs' => [[
                        'employee_id' => $employee->getKey(),
                        'earnings' => [$invalidLine],
                        'deductions' => [],
                    ]],
                ]);
                $this->fail('Variable pay amounts must be explicit decimal strings or integers.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('employee_inputs', $exception->errors());
            }

            $this->assertDatabaseCount('payroll_slips', 0);
            $this->assertDatabaseHas('payroll_runs', [
                'id' => $run->getKey(),
                'status' => 'draft',
            ]);
        }
    }

    public function test_replaying_the_same_calculation_is_idempotent_and_different_inputs_are_rejected(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('Payroll calculation idempotency');
        app(CurrentTenant::class)->set($tenant);

        $employee = $this->createActiveEmployee($workspace, $owner, $branch->getKey(), 'PAY-IDEMPOTENT');
        $this->createActiveRules($workspace, $owner);
        $period = app(CreatePayrollPeriod::class)->execute($workspace, $owner, [
            'period_code' => 'PAY-2026-IDEMPOTENT',
            'title' => 'Payroll idempotency',
            'starts_on' => '2026-03-21',
            'ends_on' => '2026-04-20',
        ]);
        $run = app(CreateRun::class)->execute($workspace, $owner, [
            'period_id' => $period->getKey(),
            'branch_id' => $branch->getKey(),
            'currency' => 'IRR',
            'idempotency_key' => 'payroll-calc-idempotent',
        ]);

        $input = [
            'employee_inputs' => [
                ['employee_id' => $employee->getKey(), 'earnings' => [], 'deductions' => []],
            ],
        ];

        $service = app(CalculatePayrollRun::class);
        $first = $service->execute($workspace, $owner, (int) $run->getKey(), $input);
        $replay = $service->execute($workspace, $owner, (int) $run->getKey(), $input);

        $this->assertSame($first->getKey(), $replay->getKey());
        $this->assertDatabaseCount('payroll_slips', 1);
        $this->assertDatabaseCount('payroll_slip_calculation_snapshots', 1);

        try {
            $service->execute($workspace, $owner, (int) $run->getKey(), [
                'employee_inputs' => [
                    [
                        'employee_id' => $employee->getKey(),
                        'earnings' => [[
                            'code' => 'NEW',
                            'description' => 'New allowance',
                            'amount' => '1',
                            'is_taxable' => false,
                            'is_insurable' => false,
                        ]],
                        'deductions' => [],
                    ],
                ],
            ]);

            $this->fail('A calculated payroll run cannot be silently changed by a replay.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('run', $exception->errors());
        }

        $this->assertDatabaseCount('payroll_slips', 1);
        $this->assertDatabaseCount('payroll_slip_calculation_snapshots', 1);
    }

    public function test_calculation_fails_when_statutory_rules_change_inside_the_period(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('Payroll mid-period rule change');
        app(CurrentTenant::class)->set($tenant);

        $this->createActiveEmployee($workspace, $owner, $branch->getKey(), 'PAY-RULE-CHANGE');
        $this->createActiveRules($workspace, $owner, '2026-03-21', '2026-04-04');
        $this->createTaxRule($workspace, $owner, 'tax-mid-period-v2', '2026-04-05', null);

        $period = app(CreatePayrollPeriod::class)->execute($workspace, $owner, [
            'period_code' => 'PAY-RULE-CHANGE',
            'title' => 'Payroll rule change',
            'starts_on' => '2026-03-21',
            'ends_on' => '2026-04-20',
        ]);
        $run = app(CreateRun::class)->execute($workspace, $owner, [
            'period_id' => $period->getKey(),
            'branch_id' => $branch->getKey(),
            'currency' => 'IRR',
            'idempotency_key' => 'payroll-rule-change-run',
        ]);

        try {
            app(CalculatePayrollRun::class)->execute($workspace, $owner, (int) $run->getKey());
            $this->fail('A period spanning two tax rule versions must not be calculated as one rule interval.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rules', $exception->errors());
        }

        $this->assertDatabaseCount('payroll_slips', 0);
    }

    public function test_employee_input_cannot_reference_an_employee_outside_the_run_scope(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('Payroll run branch isolation');
        app(CurrentTenant::class)->set($tenant);

        $this->createActiveEmployee($workspace, $owner, $branch->getKey(), 'PAY-SCOPED');
        $foreignEmployee = $this->createActiveEmployee($workspace, $owner, null, 'PAY-OTHER-BRANCH');
        $this->createActiveRules($workspace, $owner);
        $period = app(CreatePayrollPeriod::class)->execute($workspace, $owner, [
            'period_code' => 'PAY-BRANCH-ISOLATION',
            'title' => 'Payroll branch isolation',
            'starts_on' => '2026-03-21',
            'ends_on' => '2026-04-20',
        ]);
        $run = app(CreateRun::class)->execute($workspace, $owner, [
            'period_id' => $period->getKey(),
            'branch_id' => $branch->getKey(),
            'currency' => 'IRR',
            'idempotency_key' => 'payroll-branch-isolation-run',
        ]);

        $this->expectException(ValidationException::class);
        app(CalculatePayrollRun::class)->execute($workspace, $owner, (int) $run->getKey(), [
            'employee_inputs' => [
                ['employee_id' => $foreignEmployee->getKey(), 'earnings' => [], 'deductions' => []],
            ],
        ]);
    }

    public function test_approved_payroll_run_posts_once_to_shared_ledger_and_locks_period(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('Payroll ledger posting');
        app(CurrentTenant::class)->set($tenant);

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'IRR',
                'currency_precision' => 0,
                'rounding_mode' => 'half_up',
            ]);

        $employee = $this->createActiveEmployee($workspace, $owner, (int) $branch->getKey(), 'PAY-LEDGER-001');
        $this->createPayrollComponent($workspace, $owner, 'ALLOWANCE', 'مزایای ماهانه', 'earning', false, false);
        $this->createPayrollComponent($workspace, $owner, 'ADVANCE', 'مساعده', 'deduction', false, false);
        $this->createActiveRules($workspace, $owner);

        $period = app(CreatePayrollPeriod::class)->execute($workspace, $owner, [
            'period_code' => 'PAY-LEDGER-2026-03',
            'title' => 'Payroll ledger posting',
            'starts_on' => '2026-03-21',
            'ends_on' => '2026-04-20',
        ]);
        $run = app(CreateRun::class)->execute($workspace, $owner, [
            'period_id' => $period->getKey(),
            'branch_id' => $branch->getKey(),
            'currency' => 'IRR',
            'idempotency_key' => 'payroll-ledger-2026-03',
        ]);

        $calculated = app(CalculatePayrollRun::class)->execute($workspace, $owner, (int) $run->getKey(), [
            'employee_inputs' => [
                [
                    'employee_id' => $employee->getKey(),
                    'earnings' => [[
                        'code' => 'ALLOWANCE',
                        'description' => 'مزایای ماهانه',
                        'amount' => '2000',
                        'is_taxable' => false,
                        'is_insurable' => false,
                    ]],
                    'deductions' => [[
                        'code' => 'ADVANCE',
                        'description' => 'بازپرداخت مساعده',
                        'amount' => '1000',
                        'is_taxable' => false,
                        'is_insurable' => false,
                    ]],
                ],
            ],
        ]);

        $this->assertSame('calculated', $calculated->status);

        $approved = app(ApprovePayrollRun::class)->execute($workspace, $owner, (int) $run->getKey());
        $this->assertSame('approved', $approved->status);
        $this->assertNotNull($approved->approved_at);
        $this->assertSame($owner->getKey(), $approved->approved_by);

        $chart = collect(app(ChartOfAccounts::class)->ensure($workspace, $owner))->keyBy('code');
        $postingData = [
            'chart_accounts' => [
                'payroll_expense' => (int) $chart['6000']->id,
                'employer_insurance_expense' => (int) $chart['6000']->id,
                'net_payable' => (int) $chart['2000']->id,
                'income_tax_payable' => (int) $chart['2300']->id,
                'employee_insurance_payable' => (int) $chart['2100']->id,
                'employer_insurance_payable' => (int) $chart['2100']->id,
                'deduction_accounts' => [
                    'ADVANCE' => (int) $chart['1100']->id,
                ],
            ],
        ];

        $posted = app(PostPayrollRunToLedger::class)->execute(
            $workspace,
            $owner,
            (int) $run->getKey(),
            $postingData,
        );

        $this->assertSame('posted', $posted->status);
        $this->assertNotNull($posted->journal_entry_id);
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $posted->journal_entry_id,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'type' => 'journal',
            'currency' => 'IRR',
        ]);

        $ledgerLines = DB::table('ledger_lines')
            ->where('ledger_entry_id', $posted->journal_entry_id)
            ->get();
        $this->assertCount(3, $ledgerLines);
        $debit = $ledgerLines->where('side', 'debit')->sum('amount');
        $credit = $ledgerLines->where('side', 'credit')->sum('amount');
        $this->assertEquals($debit, $credit);

        $replay = app(PostPayrollRunToLedger::class)->execute(
            $workspace,
            $owner,
            (int) $run->getKey(),
            $postingData,
        );
        $this->assertSame($posted->journal_entry_id, $replay->journal_entry_id);
        $this->assertDatabaseCount('ledger_entries', 1);
        $this->assertDatabaseCount('ledger_lines', 3);

        $locked = app(LockPayrollPeriod::class)->execute($workspace, $owner, (int) $period->getKey());
        $this->assertSame('locked', $locked->status);
        $this->assertNotNull($locked->locked_at);
        $this->assertDatabaseHas('payroll_runs', [
            'id' => $run->getKey(),
            'status' => 'locked',
            'journal_entry_id' => $posted->journal_entry_id,
        ]);
        $this->assertDatabaseHas('payroll_slips', [
            'run_id' => $run->getKey(),
            'employee_id' => $employee->getKey(),
            'status' => 'issued',
        ]);

        $lockedSlip = DB::table('payroll_slips')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('run_id', $run->getKey())
            ->where('employee_id', $employee->getKey())
            ->first(['id', 'net_amount', 'branch_id']);

        $this->assertNotNull($lockedSlip);
        $this->assertGreaterThan('0', (string) $lockedSlip->net_amount);

        $payable = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('payroll_slip_id', $lockedSlip->id)
            ->first();

        $this->assertNotNull($payable);
        $this->assertSame((string) $lockedSlip->net_amount, (string) $payable->total_amount);
        $this->assertSame((int) $posted->journal_entry_id, (int) $payable->journal_entry_id);
        $this->assertSame((int) $branch->getKey(), (int) $payable->branch_id);
        $this->assertSame('open', $payable->status);
        $this->assertDatabaseCount('financial_payables', 1);
        $this->assertDatabaseCount('ledger_entries', 1);

        $this->assertDatabaseHas('payroll_payable_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'payable_id' => $payable->id,
            'payroll_slip_id' => $lockedSlip->id,
            'event_type' => 'created',
            'journal_entry_id' => $posted->journal_entry_id,
            'actor_user_id' => $owner->getKey(),
        ]);

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'payroll.run.approved',
            'subject_id' => $run->getKey(),
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'payroll.run.ledger_posted',
            'subject_id' => $run->getKey(),
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'payroll.period.locked',
            'subject_id' => $period->getKey(),
        ]);
    }

    public function test_payroll_correction_rejects_float_and_unbalanced_accounting_deltas(): void
    {
        [$owner, , , $workspace, , $run, , $slip, , $chart] =
            $this->createPostedLockedPayrollRunForCorrection('validation');

        $service = app(PayrollRunCorrectionService::class);
        $base = [
            'run_id' => (int) $run->getKey(),
            'reason' => 'اصلاح مزایای ثبت‌شده',
        ];
        $earning = [
            'original_slip_id' => (int) $slip->id,
            'correction_type' => 'earning',
            'component_code' => 'BONUS_ADJUSTMENT',
            'description' => 'اصلاح مزایا',
            'amount_delta' => '500',
            'chart_account_id' => (int) $chart['6000']->id,
        ];
        $netPayable = [
            'original_slip_id' => (int) $slip->id,
            'correction_type' => 'other',
            'component_code' => 'NET_PAYABLE',
            'description' => 'افزایش خالص پرداختنی',
            'amount_delta' => '500',
            'chart_account_id' => (int) $chart['2000']->id,
        ];

        try {
            $service->create($workspace, $owner, [
                ...$base,
                'lines' => [
                    [...$earning, 'amount_delta' => 500.0],
                    $netPayable,
                ],
            ]);
            $this->fail('Payroll correction amounts must be exact integer or decimal strings, never floats.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('lines.0.amount_delta', $exception->errors());
        }

        try {
            $service->create($workspace, $owner, [
                ...$base,
                'lines' => [$earning],
            ]);
            $this->fail('A payroll correction must balance its debit and credit deltas.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('lines', $exception->errors());
        }

        $this->assertDatabaseCount('payroll_run_corrections', 0);
        $this->assertDatabaseCount('payroll_run_correction_lines', 0);
    }

    public function test_payroll_correction_requires_an_independent_reviewer_and_posts_one_balanced_replacement(): void
    {
        [$owner, $reviewer, $tenant, $workspace, $branch, $run, $employee, $slip, $originalEntry, $chart] =
            $this->createPostedLockedPayrollRunForCorrection('maker-checker');

        app(CurrentTenant::class)->set($tenant);

        try {
            app(ReverseFinancialTransaction::class)->execute(
                $workspace,
                $originalEntry,
                $owner,
                'تلاش برای برگشت عمومی سند اجرای حقوق',
            );
            $this->fail('A payroll-run journal must only be reversed through an independently reviewed correction.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entry', $exception->errors());
        }

        $this->assertDatabaseMissing('ledger_entries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'reversal_of_id' => $originalEntry->getKey(),
        ]);

        $originalLedgerEntry = LedgerEntry::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey((int) $originalEntry->id)
            ->firstOrFail();
                $originalLedgerEntry,
            $this->fail('A payroll-run journal must not be reversed outside the reviewed correction workflow.');
            'reversal_of_id' => (int) $originalEntry->id,
        $service = app(PayrollRunCorrectionService::class);
        $correction = $service->create($workspace, $owner, [
            'run_id' => (int) $run->getKey(),
            'reason' => 'اصلاح مزایای ثبت‌شده',
            'lines' => [
                [
                    'original_slip_id' => (int) $slip->id,
                    'correction_type' => 'earning',
                    'component_code' => 'BONUS_ADJUSTMENT',
                    'description' => 'اصلاح مزایا',
                    'amount_delta' => '500',
                    'chart_account_id' => (int) $chart['6000']->id,
                ],
                [
                    'original_slip_id' => (int) $slip->id,
                    'correction_type' => 'other',
                    'component_code' => 'NET_PAYABLE',
                    'description' => 'افزایش خالص پرداختنی',
                    'amount_delta' => '500',
                    'chart_account_id' => (int) $chart['2000']->id,
                ],
            ],
        ]);

        $originalGross = (string) $slip->gross_amount;
        $originalNet = (string) $slip->net_amount;
        $service->submit($workspace, $owner, (int) $correction->getKey());

        try {
            $service->approve($workspace, $owner, (int) $correction->getKey());
            $this->fail('The correction creator must not approve their own submission.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('correction', $exception->errors());
        }

        $approved = $service->approve($workspace, $reviewer, (int) $correction->getKey());
        $this->assertSame('approved', $approved->status);
        $this->assertSame((int) $reviewer->getKey(), (int) $approved->reviewed_by);

        $posted = $service->post($workspace, $owner, (int) $correction->getKey());
        $this->assertSame('posted', $posted->status);
        $this->assertNotNull($posted->reversal_journal_entry_id);
        $this->assertNotNull($posted->journal_entry_id);
        $this->assertNotSame((int) $originalEntry->id, (int) $posted->journal_entry_id);

        $this->assertDatabaseHas('ledger_entries', [
            'id' => $posted->reversal_journal_entry_id,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'reversal_of_id' => $originalEntry->id,
        ]);
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $posted->journal_entry_id,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'type' => 'journal',
        ]);

        $this->assertDatabaseHas('payroll_slips', [
            'id' => $slip->id,
            'gross_amount' => $originalGross,
            'net_amount' => $originalNet,
        ]);
        $this->assertSame(
            (int) $originalEntry->id,
            (int) DB::table('payroll_runs')->where('id', $run->getKey())->value('journal_entry_id'),
        );

        $payable = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('payroll_slip_id', $slip->id)
            ->first();
        $this->assertNotNull($payable);
        $this->assertSame(0, Decimal::compare('11500.0000', (string) $payable->total_amount));
        $this->assertSame((int) $posted->journal_entry_id, (int) $payable->journal_entry_id);
        $this->assertDatabaseHas('payroll_payable_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'payable_id' => $payable->id,
            'payroll_slip_id' => $slip->id,
            'event_type' => 'correction_adjusted',
            'to_amount' => '11500.0000',
        ]);

        $this->assertDatabaseHas('payroll_run_correction_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'correction_id' => $correction->getKey(),
            'event_key' => 'posted',
            'actor_user_id' => $owner->getKey(),
        ]);

        $replay = $service->post($workspace, $owner, (int) $correction->getKey());
        $this->assertSame($posted->reversal_journal_entry_id, $replay->reversal_journal_entry_id);
        $this->assertSame($posted->journal_entry_id, $replay->journal_entry_id);
        $this->assertSame(3, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertSame(1, DB::table('payroll_payable_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('payable_id', $payable->id)
            ->where('event_type', 'correction_adjusted')
            ->count());
    }

    public function test_payroll_correction_is_blocked_while_a_returned_salary_cheque_can_be_reissued(): void
    {
        [$owner, $reviewer, $tenant, $workspace, $branch, $run, , $slip, $originalEntry, $chart] =
            $this->createPostedLockedPayrollRunForCorrection('returned-cheque');

        app(CurrentTenant::class)->set($tenant);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب بانکی چک حقوق',
            'type' => 'bank',
            'currency' => 'IRR',
            'branch_id' => $branch->getKey(),
        ]);

        $cheques = app(ChequeManagementService::class);
        $bookId = $cheques->createBook((int) $workspace->getKey(), $owner, [
            'financial_account_id' => $account->getKey(),
            'branch_id' => $branch->getKey(),
            'bank_name' => 'بانک آزمایشی',
            'account_reference' => 'PAYROLL-CHEQUE-SEC',
            'series' => 'PAY',
            'first_number' => 700,
            'last_number' => 710,
        ]);

        $payableId = (int) DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('payroll_slip_id', $slip->id)
            ->value('id');
        $this->assertGreaterThan(0, $payableId);

        $chequeId = $cheques->register((int) $workspace->getKey(), $owner, [
            'direction' => 'outgoing',
            'cheque_book_id' => $bookId,
            'financial_account_id' => $account->getKey(),
            'cheque_number' => '700',
            'bank_name' => 'بانک آزمایشی',
            'party_name' => 'پرسنل آزمایشی',
            'amount' => '500',
            'currency' => 'IRR',
            'exchange_rate' => '1.0000',
            'issue_date' => '2026-03-21',
            'due_date' => '2026-04-20',
            'payable_id' => $payableId,
            'idempotency_key' => 'payroll-returned-cheque-0001',
        ]);
        $cheques->transition((int) $workspace->getKey(), $chequeId, $owner, 'issued');
        $cheques->transition((int) $workspace->getKey(), $chequeId, $owner, 'returned');

        $this->assertDatabaseHas('financial_cheques', [
            'id' => $chequeId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'payable_id' => $payableId,
            'direction' => 'outgoing',
            'status' => 'returned',
        ]);

        $service = app(PayrollRunCorrectionService::class);
        $correction = $service->create($workspace, $owner, [
            'run_id' => (int) $run->getKey(),
            'reason' => 'اصلاح مزایای دارای چک برگشتی',
            'lines' => [
                [
                    'original_slip_id' => (int) $slip->id,
                    'correction_type' => 'earning',
                    'component_code' => 'BONUS_ADJUSTMENT',
                    'description' => 'اصلاح مزایا',
                    'amount_delta' => '500',
                    'chart_account_id' => (int) $chart['6000']->id,
                ],
                [
                    'original_slip_id' => (int) $slip->id,
                    'correction_type' => 'other',
                    'component_code' => 'NET_PAYABLE',
                    'description' => 'افزایش خالص پرداختنی',
                    'amount_delta' => '500',
                    'chart_account_id' => (int) $chart['2000']->id,
                ],
            ],
        ]);
        $service->submit($workspace, $owner, (int) $correction->getKey());
        $approved = $service->approve($workspace, $reviewer, (int) $correction->getKey());
        $this->assertSame('approved', $approved->status);

        try {
            $service->post($workspace, $owner, (int) $correction->getKey());
            $this->fail('A returned outgoing cheque remains re-issuable and must block payroll payable adjustment.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('payroll_payables', $exception->errors());
        }

        $this->assertDatabaseHas('payroll_run_corrections', [
            'id' => $correction->getKey(),
            'status' => 'approved',
            'reversal_journal_entry_id' => null,
            'journal_entry_id' => null,
        ]);
        $this->assertSame(1, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertDatabaseMissing('payroll_run_correction_events', [
            'correction_id' => $correction->getKey(),
            'event_key' => 'posted',
        ]);
        $this->assertDatabaseHas('financial_cheques', [
            'id' => $chequeId,
            'status' => 'returned',
        ]);
        $this->assertSame((int) $originalEntry->id, (int) DB::table('payroll_runs')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $run->getKey())
            ->value('journal_entry_id'));
    }

    /**
     * @return array{0:User,1:User,2:Tenant,3:Workspace,4:Branch,5:PayrollRun,6:PayrollEmployee,7:object,8:object,9:Collection}
     */
    private function createPostedLockedPayrollRunForCorrection(string $suffix): array
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('Payroll correction '.$suffix);
        $reviewer = $this->ruleReviewer;
        $this->assertNotNull($reviewer);
        app(CurrentTenant::class)->set($tenant);

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'IRR',
                'currency_precision' => 0,
                'rounding_mode' => 'half_up',
            ]);

        $employee = $this->createActiveEmployee(
            $workspace,
            $owner,
            (int) $branch->getKey(),
            'PAY-CORR-'.$suffix,
        );
        $this->createPayrollComponent($workspace, $owner, 'ALLOWANCE', 'مزایای ماهانه', 'earning', false, false);
        $this->createPayrollComponent($workspace, $owner, 'ADVANCE', 'مساعده', 'deduction', false, false);
        $this->createActiveRules($workspace, $owner);

        $period = app(CreatePayrollPeriod::class)->execute($workspace, $owner, [
            'period_code' => 'PAY-CORR-'.$suffix,
            'title' => 'دوره حقوق اصلاحیه '.$suffix,
            'starts_on' => '2026-03-21',
            'ends_on' => '2026-04-20',
        ]);
        $run = app(CreateRun::class)->execute($workspace, $owner, [
            'period_id' => $period->getKey(),
            'branch_id' => $branch->getKey(),
            'currency' => 'IRR',
            'idempotency_key' => 'payroll-correction-'.$suffix,
        ]);
        $calculated = app(CalculatePayrollRun::class)->execute($workspace, $owner, (int) $run->getKey(), [
            'employee_inputs' => [[
                'employee_id' => $employee->getKey(),
                'earnings' => [[
                    'code' => 'ALLOWANCE',
                    'description' => 'مزایای ماهانه',
                    'amount' => '2000',
                    'is_taxable' => false,
                    'is_insurable' => false,
                ]],
                'deductions' => [[
                    'code' => 'ADVANCE',
                    'description' => 'مساعده',
                    'amount' => '1000',
                    'is_taxable' => false,
                    'is_insurable' => false,
                ]],
            ]],
        ]);
        $this->assertSame('calculated', $calculated->status);

        $approved = app(ApprovePayrollRun::class)->execute($workspace, $owner, (int) $run->getKey());
        $chart = collect(app(ChartOfAccounts::class)->ensure($workspace, $owner))->keyBy('code');
        $posted = app(PostPayrollRunToLedger::class)->execute($workspace, $owner, (int) $run->getKey(), [
            'chart_accounts' => [
                'payroll_expense' => (int) $chart['6000']->id,
                'employer_insurance_expense' => (int) $chart['6000']->id,
                'net_payable' => (int) $chart['2000']->id,
                'income_tax_payable' => (int) $chart['2300']->id,
                'employee_insurance_payable' => (int) $chart['2100']->id,
                'employer_insurance_payable' => (int) $chart['2100']->id,
                'deduction_accounts' => ['ADVANCE' => (int) $chart['1100']->id],
            ],
        ]);
        $lockedPeriod = app(LockPayrollPeriod::class)->execute(
            $workspace,
            $owner,
            (int) $period->getKey(),
        );
        $this->assertSame('locked', $lockedPeriod->status);

        $originalEntry = LedgerEntry::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey((int) $posted->journal_entry_id)
            ->firstOrFail();

        $slip = DB::table('payroll_slips')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('run_id', $run->getKey())
            ->first();
        $this->assertNotNull($slip);

        return [
            $owner,
            $reviewer,
            $tenant,
            $workspace,
            $branch,
            $run->refresh(),
            $employee,
            $slip,
            $originalEntry,
            $chart,
        ];
    }

    private function createPayrollComponent(
        Workspace $workspace,
        User $owner,
        string $code,
        string $name,
        string $lineType,
        bool $taxable,
        bool $insurable,
    ): PayrollComponent {
        return PayrollComponent::query()->create([
            'tenant_id' => app(CurrentTenant::class)->require()->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => $code,
            'name' => $name,
            'line_type' => $lineType,
            'default_amount' => null,
            'is_taxable' => $taxable,
            'is_insurable' => $insurable,
            'is_active' => true,
            'display_order' => 0,
            'created_by' => $owner->getKey(),
        ]);
    }

    private function createActiveEmployee(Workspace $workspace, User $owner, ?int $branchId, string $code): PayrollEmployee
    {
        $employee = app(CreatePayrollEmployee::class)->execute($workspace, $owner, [
            'employee_code' => $code,
            'full_name' => 'پرسنل آزمایشی',
            'hired_at' => '2026-03-21',
            'branch_id' => $branchId,
        ]);

        $contract = app(CreatePayrollContract::class)->execute($workspace, $owner, [
            'employee_id' => $employee->getKey(),
            'contract_number' => $code.'-CONTRACT',
            'employment_type' => 'permanent',
            'job_title' => 'کارمند آزمایشی',
            'starts_on' => '2026-03-21',
            'pay_frequency' => 'monthly',
            'base_salary' => '10000',
            'currency' => 'IRR',
            'branch_id' => $branchId,
        ]);

        app(ActivatePayrollContract::class)->execute($workspace, $owner, (int) $contract->getKey());

        return $employee;
    }

    /**
     * @return array{0: PayrollRuleSet, 1: PayrollRuleSet}
     */
    private function createActiveRules(
        Workspace $workspace,
        User $owner,
        string $startsOn = '2026-03-21',
        ?string $endsOn = null,
        string $taxBasis = 'period',
    ): array {
        return [
            $this->createTaxRule($workspace, $owner, 'tax-run-v1', $startsOn, $endsOn, $taxBasis),
            $this->createInsuranceRule($workspace, $owner, 'insurance-run-v1', $startsOn, $endsOn),
        ];
    }

    private function createTaxRule(Workspace $workspace, User $owner, string $version, string $startsOn, ?string $endsOn, string $basis = 'period'): PayrollRuleSet
    {
        $rule = app(CreatePayrollRuleSet::class)->execute($workspace, $owner, [
            'rule_type' => 'income_tax',
            'version' => $version,
            'name' => 'قواعد مالیات آزمایشی',
            'effective_from' => $startsOn,
            'effective_to' => $endsOn,
            'source_authority' => 'سازمان امور مالیاتی',
            'source_reference' => '1405/01/01',
            'source_document_date' => $startsOn,
            'source_url' => 'https://tax.gov.ir/payroll-rule',
            'rules' => [
                'basis' => $basis,
                'exemption' => '0',
                'base_salary_taxable' => false,
                'brackets' => [
                    ['up_to' => null, 'rate' => '0'],
                ],
            ],
        ]);

        // Statutory rule activation is owner-only and must be performed by
        // a second active Workspace owner, not the rule creator.
        $reviewer = $this->ruleReviewer;
        $this->assertNotNull($reviewer);

        return app(ActivatePayrollRuleSet::class)->execute($workspace, $reviewer, (int) $rule->getKey());
    }

    private function createInsuranceRule(Workspace $workspace, User $owner, string $version, string $startsOn, ?string $endsOn): PayrollRuleSet
    {
        $rule = app(CreatePayrollRuleSet::class)->execute($workspace, $owner, [
            'rule_type' => 'social_insurance',
            'version' => $version,
            'name' => 'قواعد بیمه آزمایشی',
            'effective_from' => $startsOn,
            'effective_to' => $endsOn,
            'source_authority' => 'سازمان تأمین اجتماعی',
            'source_reference' => '5000/1405/01',
            'source_document_date' => $startsOn,
            'source_url' => 'https://tamin.ir/payroll-rule',
            'rules' => [
                'base_salary_insurable' => false,
                'employee_rate' => '0',
                'employer_rate' => '0',
            ],
        ]);

        // Statutory rule activation is owner-only and must be performed by
        // a second active Workspace owner, not the rule creator.
        $reviewer = $this->ruleReviewer;
        $this->assertNotNull($reviewer);

        return app(ActivatePayrollRuleSet::class)->execute($workspace, $reviewer, (int) $rule->getKey());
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

        $reviewer = User::factory()->create();
        $tenant->users()->attach($reviewer->getKey(), ['role' => 'member']);
        $workspace->users()->attach($reviewer->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'owner',
            'status' => 'active',
        ]);
        $this->ruleReviewer = $reviewer;

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'Main branch',
            'code' => 'MAIN',
            'is_main' => true,
        ]);

        return [$owner, $tenant, $workspace, $branch];
    }
}
