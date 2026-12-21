<?php

namespace Tests\Feature\Payroll;

use App\Models\Branch;
use App\Models\PayrollEmployee;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\ChartOfAccounts;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\FinancialDocumentService;
use App\Services\Payroll\ActivatePayrollContract;
use App\Services\Payroll\ActivatePayrollRuleSet;
use App\Services\Payroll\ApprovePayrollRun;
use App\Services\Payroll\CalculatePayrollRun;
use App\Services\Payroll\CreatePayrollContract;
use App\Services\Payroll\CreatePayrollEmployee;
use App\Services\Payroll\CreatePayrollPeriod;
use App\Services\Payroll\CreatePayrollRuleSet;
use App\Services\Payroll\CreatePayrollRun;
use App\Services\Payroll\LockPayrollPeriod;
use App\Services\Payroll\PayrollRunCorrectionService;
use App\Services\Payroll\PayrollAuthorization;
use App\Services\Payroll\PostPayrollRunToLedger;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WorkspacePayrollAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_payroll_form_defaults_use_the_organization_local_date(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-06 21:00:00', 'UTC'));

        try {
            [$owner, $tenant, $workspace] = $this->createPayrollScenario('Payroll local date');

            DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->update(['timezone' => 'Asia/Tehran']);

            $this->actingAs($owner)
                ->withSession(['current_tenant_id' => $tenant->getKey()])
                ->get(route('workspaces.payroll.index', $workspace))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('workspaces/payroll/index')
                    ->where('today', '2026-12-07'));

            $this->actingAs($owner)
                ->withSession(['current_tenant_id' => $tenant->getKey()])
                ->get(route('workspaces.payroll.time-entries.index', $workspace))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('workspaces/payroll/time-entries/index')
                    ->where('today', '2026-12-07'));

            $this->actingAs($owner)
                ->withSession(['current_tenant_id' => $tenant->getKey()])
                ->get(route('workspaces.payroll.contract-revisions.index', $workspace))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('workspaces/payroll/contract-revisions')
                    ->where('today', '2026-12-07')
                    ->where('tomorrow', '2026-12-08'));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_payslip_exposes_the_workspace_timezone_for_audit_timestamps(): void
    {
        [$owner, $tenant, $workspace, , , $mainSlip] = $this->createPayrollScenario('Payroll slip timezone');

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['timezone' => 'Asia/Tehran']);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.payroll.slips.show', [$workspace, $mainSlip]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/payroll/slips/show')
                ->where('workspace.timezone', 'Asia/Tehran'));

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.payroll.corrections.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/payroll/corrections/index')
                ->where('workspace.timezone', 'Asia/Tehran'));
    }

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
            $owner,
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

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.payroll.slips.calculation-snapshot', [$workspace, $mainSlip]))
            ->assertForbidden();

        $compensationViewer = $this->addWorkspaceMember(
            $owner,
            $tenant,
            $workspace,
            'payroll-compensation-viewer',
            ['payroll.view', 'payroll.compensation.view'],
            $mainBranch->getKey(),
        );

        $this->actingAs($compensationViewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.payroll.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/payroll/index')
                ->where('canViewCompensation', true)
                ->where('contracts.0.baseSalary', $contractSalary)
                ->where('runs.0.grossTotal', $runGross));

        $this->actingAs($compensationViewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.payroll.slips.show', [$workspace, $mainSlip]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/payroll/slips/show')
                ->where('slip.gross', $runGross));

        $snapshotResponse = $this->actingAs($compensationViewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.payroll.slips.calculation-snapshot', [$workspace, $mainSlip]));

        $snapshotResponse
            ->assertOk()
            ->assertDownload()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($compensationViewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.payroll.slips.show', [$workspace, $secondarySlip]))
            ->assertForbidden();

        $this->actingAs($compensationViewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.payroll.slips.calculation-snapshot', [$workspace, $secondarySlip]))
            ->assertForbidden();
    }

    public function test_payroll_correction_page_filters_slips_and_lines_by_historical_branch(): void
    {
        $scenario = $this->createPayrollScenario('Payroll correction branch isolation');
        [$owner, $tenant, $workspace, $mainBranch, , $mainSlip, $secondarySlip, , , , $mainRunId] = $scenario;

        $chart = collect(app(ChartOfAccounts::class)->ensure($workspace, $owner))->keyBy('code');
        $approvedRun = app(ApprovePayrollRun::class)->execute($workspace, $owner, $mainRunId);
        $this->assertSame('approved', $approvedRun->status);

        $postedRun = app(PostPayrollRunToLedger::class)->execute(
            $workspace,
            $owner,
            $mainRunId,
            [
                'chart_accounts' => [
                    'payroll_expense' => (int) $chart['6000']->id,
                    'employer_insurance_expense' => (int) $chart['6000']->id,
                    'net_payable' => (int) $chart['2000']->id,
                    'income_tax_payable' => (int) $chart['2300']->id,
                    'employee_insurance_payable' => (int) $chart['2100']->id,
                    'employer_insurance_payable' => (int) $chart['2100']->id,
                    'deduction_accounts' => [],
                ],
            ],
        );
        $this->assertSame('posted', $postedRun->status);

        $correction = app(PayrollRunCorrectionService::class)->create($workspace, $owner, [
            'run_id' => $mainRunId,
            'reason' => 'اصلاحیه آزمایشی برای بررسی جداسازی شعب',
            'lines' => [
                [
                    'original_slip_id' => $mainSlip,
                    'correction_type' => 'earning',
                    'component_code' => 'BRANCH_SCOPE_EARNING',
                    'description' => 'اصلاح مزایا',
                    'amount_delta' => '100',
                    'chart_account_id' => (int) $chart['6000']->id,
                ],
                [
                    'original_slip_id' => $mainSlip,
                    'correction_type' => 'other',
                    'component_code' => 'NET_PAYABLE',
                    'description' => 'موازنه پرداخت خالص',
                    'amount_delta' => '100',
                    'chart_account_id' => (int) $chart['2000']->id,
                ],
            ],
        ]);

        $secondarySlipRow = DB::table('payroll_slips')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $secondarySlip)
            ->first(['employee_id', 'branch_id']);

        $this->assertNotNull($secondarySlipRow);
        $this->assertSame((int) $mainBranch->getKey() !== (int) $secondarySlipRow->branch_id, true);

        // Simulate inconsistent legacy data to ensure the page fails closed
        // even when a foreign-branch slip is attached to a visible run.
        DB::table('payroll_slips')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $secondarySlip)
            ->update(['run_id' => $mainRunId]);

        // Draft-only inserts are allowed by the database immutability trigger.
        // This fixture simulates a foreign-branch line in an otherwise visible correction.
        DB::table('payroll_run_correction_lines')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'correction_id' => $correction->getKey(),
            'original_slip_id' => $secondarySlip,
            'employee_id' => $secondarySlipRow->employee_id,
            'correction_type' => 'earning',
            'component_code' => 'FOREIGN_BRANCH_TEST',
            'description' => 'ردیف شعبه غیرمجاز برای آزمون جداسازی',
            'amount_delta' => '1.0000',
            'chart_account_id' => $chart['6000']->id,
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $viewer = $this->addWorkspaceMember(
            $owner,
            $tenant,
            $workspace,
            'payroll-correction-branch-reader',
            ['payroll.view', 'payroll.compensation.view'],
            $mainBranch->getKey(),
        );

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.payroll.corrections.index', [
                $workspace,
                'run_id' => $mainRunId,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/payroll/corrections/index')
                ->has('slips', 1)
                ->where('slips.0.id', $mainSlip)
                ->has('corrections', 1)
                ->has('correctionLines', 2)
                ->where('correctionLines.0.originalSlipId', $mainSlip)
                ->where('correctionLines.1.originalSlipId', $mainSlip)
                ->has('corrections.0.slipTotals.before', 1));
    }

    public function test_finalized_payroll_report_requires_compensation_access_and_respects_branch_scope(): void
    {
        $scenario = $this->createPayrollScenario('Payroll finalized report');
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
        ] = $scenario;
        $periodId = (int) $scenario[9];
        $mainRunId = (int) $scenario[10];

        $chart = collect(app(ChartOfAccounts::class)->ensure($workspace, $owner))->keyBy('code');
        $approvedRun = app(ApprovePayrollRun::class)->execute($workspace, $owner, $mainRunId);
        $this->assertSame('approved', $approvedRun->status);

        $postedRun = app(PostPayrollRunToLedger::class)->execute(
            $workspace,
            $owner,
            $mainRunId,
            [
                'chart_accounts' => [
                    'payroll_expense' => (int) $chart['6000']->id,
                    'employer_insurance_expense' => (int) $chart['6000']->id,
                    'net_payable' => (int) $chart['2000']->id,
                    'income_tax_payable' => (int) $chart['2300']->id,
                    'employee_insurance_payable' => (int) $chart['2100']->id,
                    'employer_insurance_payable' => (int) $chart['2100']->id,
                    'deduction_accounts' => [],
                ],
            ],
        );
        $this->assertSame('posted', $postedRun->status);

        $checker = $this->addWorkspaceMember(
            $owner,
            $tenant,
            $workspace,
            'payroll-report-correction-checker',
            ['payroll.manage', 'payroll.compensation.view'],
            $mainBranch->getKey(),
        );

        $correctionService = app(PayrollRunCorrectionService::class);
        $correction = $correctionService->create($workspace, $owner, [
            'run_id' => $mainRunId,
            'reason' => 'اصلاح مستند مزایای دوره برای آزمون جمع گزارش',
            'lines' => [
                [
                    'original_slip_id' => $mainSlip,
                    'correction_type' => 'earning',
                    'component_code' => 'PAYROLL_ADJUSTMENT',
                    'description' => 'اصلاح مزایا',
                    'amount_delta' => '100',
                    'chart_account_id' => (int) $chart['6000']->id,
                ],
                [
                    'original_slip_id' => $mainSlip,
                    'correction_type' => 'other',
                    'component_code' => 'NET_PAYABLE',
                    'description' => 'موازنه پرداخت خالص',
                    'amount_delta' => '100',
                    'chart_account_id' => (int) $chart['2000']->id,
                ],
            ],
        ]);
        $correctionService->submit($workspace, $owner, (int) $correction->getKey());
        $approvedCorrection = $correctionService->approve($workspace, $checker, (int) $correction->getKey());
        $this->assertSame('approved', $approvedCorrection->status);
        $postedCorrection = $correctionService->post($workspace, $owner, (int) $correction->getKey());
        $this->assertSame('posted', $postedCorrection->status);

        $correctedGross = Decimal::add($runGross, '100.0000');

        DB::table('payroll_periods')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $periodId)
            ->update(['status' => 'locked']);

        DB::table('payroll_runs')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $mainRunId)
            ->update(['status' => 'locked']);

        DB::table('payroll_slips')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $mainSlip)
            ->update([
                'status' => 'issued',
                'issued_at' => now(),
                'updated_at' => now(),
            ]);

        $basicViewer = $this->addWorkspaceMember(
            $owner,
            $tenant,
            $workspace,
            'payroll-report-reader',
            ['payroll.view'],
            $mainBranch->getKey(),
        );

        $this->actingAs($basicViewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.payroll.reports.index', $workspace))
            ->assertForbidden();

        $compensationViewer = $this->addWorkspaceMember(
            $owner,
            $tenant,
            $workspace,
            'payroll-report-compensation-reader',
            ['payroll.view', 'payroll.compensation.view'],
            $mainBranch->getKey(),
        );

        $this->actingAs($compensationViewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.payroll.reports.index', [
                $workspace,
                'group_by' => 'branch',
                'from' => '2026-03-21',
                'to' => '2026-04-20',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/payroll/reports/index')
                ->where('finalizedOnly', true)
                ->where('rows.0.dimensionType', 'branch')
                ->where('rows.0.dimensionId', (int) $mainBranch->getKey())
                ->where('rows.0.dimensionName', 'Main branch')
                ->where('rows.0.slipCount', 1)
                ->where('rows.0.grossTotal', $correctedGross)
                ->where('rows.0.netTotal', $correctedGross)
                ->where('currencyTotals.0.grossTotal', $correctedGross)
                ->where('currencyTotals.0.netTotal', $correctedGross));

        $this->actingAs($compensationViewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.payroll.reports.index', [
                $workspace,
                'group_by' => 'branch',
                'branch_id' => $secondaryBranch->getKey(),
            ]))
            ->assertForbidden();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.payroll.reports.index', [
                $workspace,
                'group_by' => 'branch',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/payroll/reports/index')
                ->has('rows', 1)
                ->where('rows.0.dimensionId', (int) $mainBranch->getKey())
                ->where('rows.0.grossTotal', $correctedGross));
    }

    public function test_posted_corrections_adjust_open_salary_payables_and_block_after_payment(): void
    {
        $scenario = $this->createPayrollScenario('Payroll payable correction lifecycle');
        $owner = $scenario[0];
        $tenant = $scenario[1];
        $workspace = $scenario[2];
        $mainBranch = $scenario[3];
        $mainSlip = (int) $scenario[5];
        $periodId = (int) $scenario[9];
        $mainRunId = (int) $scenario[10];
        $secondaryRunId = (int) $scenario[11];

        $chart = collect(app(ChartOfAccounts::class)->ensure($workspace, $owner))->keyBy('code');
        $postingData = [
            'chart_accounts' => [
                'payroll_expense' => (int) $chart['6000']->id,
                'employer_insurance_expense' => (int) $chart['6000']->id,
                'net_payable' => (int) $chart['2000']->id,
                'income_tax_payable' => (int) $chart['2300']->id,
                'employee_insurance_payable' => (int) $chart['2100']->id,
                'employer_insurance_payable' => (int) $chart['2100']->id,
                'deduction_accounts' => [],
            ],
        ];

        foreach ([$mainRunId, $secondaryRunId] as $runId) {
            $approved = app(ApprovePayrollRun::class)->execute($workspace, $owner, $runId);
            $this->assertSame('approved', $approved->status);

            $posted = app(PostPayrollRunToLedger::class)->execute(
                $workspace,
                $owner,
                $runId,
                $postingData,
            );
            $this->assertSame('posted', $posted->status);
        }

        app(LockPayrollPeriod::class)->execute($workspace, $owner, $periodId);

        $payable = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('payroll_slip_id', $mainSlip)
            ->first();

        $this->assertNotNull($payable);
        $originalAmount = (string) $payable->total_amount;
        $originalJournalId = (int) $payable->journal_entry_id;

        $checker = $this->addWorkspaceMember(
            $owner,
            $tenant,
            $workspace,
            'payroll-payable-correction-checker',
            ['payroll.manage', 'payroll.compensation.view'],
            $mainBranch->getKey(),
        );

        $corrections = app(PayrollRunCorrectionService::class);
        $createCorrection = function (string $suffix, string $amount) use (
            $corrections,
            $workspace,
            $owner,
            $checker,
            $mainRunId,
            $mainSlip,
            $chart,
        ) {
            $correction = $corrections->create($workspace, $owner, [
                'run_id' => $mainRunId,
                'reason' => 'اصلاح مستند حقوق برای آزمون اتصال پرداختنی '.$suffix,
                'lines' => [
                    [
                        'original_slip_id' => $mainSlip,
                        'correction_type' => 'earning',
                        'component_code' => 'PAYROLL_ADJUSTMENT_'.$suffix,
                        'description' => 'اصلاح مزایا',
                        'amount_delta' => $amount,
                        'chart_account_id' => (int) $chart['6000']->id,
                    ],
                    [
                        'original_slip_id' => $mainSlip,
                        'correction_type' => 'other',
                        'component_code' => 'NET_PAYABLE',
                        'description' => 'موازنه پرداخت خالص',
                        'amount_delta' => $amount,
                        'chart_account_id' => (int) $chart['2000']->id,
                    ],
                ],
            ]);

            $corrections->submit($workspace, $owner, (int) $correction->getKey());
            $approved = $corrections->approve($workspace, $checker, (int) $correction->getKey());
            $this->assertSame('approved', $approved->status);

            return $correction;
        };

        $firstCorrection = $createCorrection('ONE', '100');
        $postedCorrection = $corrections->post($workspace, $owner, (int) $firstCorrection->getKey());
        $this->assertSame('posted', $postedCorrection->status);
        $this->assertNotSame($originalJournalId, (int) $postedCorrection->journal_entry_id);

        $expectedAdjustedAmount = Decimal::add($originalAmount, '100.0000');
        $adjustedPayable = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('payroll_slip_id', $mainSlip)
            ->first();

        $this->assertSame(0, Decimal::compare($expectedAdjustedAmount, (string) $adjustedPayable->total_amount));
        $this->assertSame((int) $postedCorrection->journal_entry_id, (int) $adjustedPayable->journal_entry_id);

        $payrollSlipIdentity = DB::table('payroll_slips')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $mainSlip)
            ->first(['employee_id', 'branch_id']);

        $expectedPayableHash = hash('sha256', json_encode([
            'payroll_slip_id' => (int) $mainSlip,
            'run_id' => $mainRunId,
            'employee_id' => (int) $payrollSlipIdentity->employee_id,
            'branch_id' => $payrollSlipIdentity->branch_id === null ? null : (int) $payrollSlipIdentity->branch_id,
            'journal_entry_id' => (int) $postedCorrection->journal_entry_id,
            'currency' => strtoupper((string) $adjustedPayable->currency),
            'net_amount' => $expectedAdjustedAmount,
            'due_date' => (string) $adjustedPayable->due_date,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        $this->assertSame($expectedPayableHash, (string) $adjustedPayable->payload_hash);

        $this->assertDatabaseHas('payroll_payable_events', [
            'payable_id' => $adjustedPayable->id,
            'payroll_slip_id' => $mainSlip,
            'event_type' => 'correction_adjusted',
            'from_amount' => $originalAmount,
            'to_amount' => $expectedAdjustedAmount,
            'journal_entry_id' => $postedCorrection->journal_entry_id,
        ]);

        $secondCorrection = $createCorrection('TWO', '50');
        DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $adjustedPayable->id)
            ->update([
                'paid_amount' => '1.0000',
                'status' => 'partially_paid',
            ]);

        $ledgerCountBeforeBlockedCorrection = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        try {
            $corrections->post($workspace, $owner, (int) $secondCorrection->getKey());
            $this->fail('A payroll correction must not rewrite a salary payable with an unreversed payment balance.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('payroll_payables', $exception->errors());
        }

        $this->assertSame(
            $ledgerCountBeforeBlockedCorrection,
            DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
            'The failed correction transaction must roll back its provisional reversal.',
        );
        $this->assertDatabaseHas('payroll_run_corrections', [
            'id' => $secondCorrection->getKey(),
            'status' => 'approved',
        ]);
        $this->assertSame(
            0,
            Decimal::compare(
                $expectedAdjustedAmount,
                (string) DB::table('financial_payables')->where('id', $adjustedPayable->id)->value('total_amount'),
            ),
        );

        $financeManager = $this->addWorkspaceMember(
            $owner,
            $tenant,
            $workspace,
            'payroll-payable-finance-only',
            ['finance.view', 'finance.manage', 'reports.view'],
            $mainBranch->getKey(),
        );

        $this->actingAs($financeManager)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.financial-payables.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/financial-payables/index')
                ->has('payables', 0));

        $this->actingAs($financeManager)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.financial-payables.payments.store', [$workspace, $adjustedPayable->id]), [
                'amount' => '1.0000',
                'financial_account_id' => 1,
                'idempotency_key' => 'finance-payable-attempt-01',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('financial_payable_payments', 0);

        $compensationViewer = $this->addWorkspaceMember(
            $owner,
            $tenant,
            $workspace,
            'payroll-payable-compensation-reader',
            ['finance.view', 'reports.view', 'payroll.view', 'payroll.compensation.view'],
            $mainBranch->getKey(),
        );

        $this->actingAs($compensationViewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.financial-payables.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/financial-payables/index')
                ->has('payables', 1)
                ->where('payables.0.sourceType', 'payroll')
                ->where('payables.0.payrollEmployeeCode', 'PAY-MAIN'));
    }

    public function test_locking_period_sums_posted_salary_corrections_with_exact_decimal_arithmetic(): void
    {
        $scenario = $this->createPayrollScenario('Payroll exact decimal payable');
        $owner = $scenario[0];
        $tenant = $scenario[1];
        $workspace = $scenario[2];
        $mainBranch = $scenario[3];
        $mainSlip = (int) $scenario[5];
        $periodId = (int) $scenario[9];
        $mainRunId = (int) $scenario[10];
        $secondaryRunId = (int) $scenario[11];

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        $chart = collect(app(ChartOfAccounts::class)->ensure($workspace, $owner))->keyBy('code');
        $postingData = [
            'chart_accounts' => [
                'payroll_expense' => (int) $chart['6000']->id,
                'employer_insurance_expense' => (int) $chart['6000']->id,
                'net_payable' => (int) $chart['2000']->id,
                'income_tax_payable' => (int) $chart['2300']->id,
                'employee_insurance_payable' => (int) $chart['2100']->id,
                'employer_insurance_payable' => (int) $chart['2100']->id,
                'deduction_accounts' => [],
            ],
        ];

        foreach ([$mainRunId, $secondaryRunId] as $runId) {
            $approved = app(ApprovePayrollRun::class)->execute($workspace, $owner, $runId);
            $this->assertSame('approved', $approved->status);

            $posted = app(PostPayrollRunToLedger::class)->execute(
                $workspace,
                $owner,
                $runId,
                $postingData,
            );
            $this->assertSame('posted', $posted->status);
        }

        $checker = $this->addWorkspaceMember(
            $owner,
            $tenant,
            $workspace,
            'payroll-decimal-correction-checker',
            ['payroll.manage', 'payroll.compensation.view'],
            $mainBranch->getKey(),
        );
        $corrections = app(PayrollRunCorrectionService::class);

        foreach ([['ONE', '0.10'], ['TWO', '0.20']] as [$suffix, $amount]) {
            $correction = $corrections->create($workspace, $owner, [
                'run_id' => $mainRunId,
                'reason' => 'اصلاح اعشاری حقوق برای آزمون دقت جمع '.$suffix,
                'lines' => [
                    [
                        'original_slip_id' => $mainSlip,
                        'correction_type' => 'earning',
                        'component_code' => 'PAYROLL_DECIMAL_'.$suffix,
                        'description' => 'اصلاح اعشاری مزایا',
                        'amount_delta' => $amount,
                        'chart_account_id' => (int) $chart['6000']->id,
                    ],
                    [
                        'original_slip_id' => $mainSlip,
                        'correction_type' => 'other',
                        'component_code' => 'NET_PAYABLE',
                        'description' => 'موازنه پرداخت خالص',
                        'amount_delta' => $amount,
                        'chart_account_id' => (int) $chart['2000']->id,
                    ],
                ],
            ]);

            $corrections->submit($workspace, $owner, (int) $correction->getKey());
            $approved = $corrections->approve($workspace, $checker, (int) $correction->getKey());
            $this->assertSame('approved', $approved->status);

            $postedCorrection = $corrections->post($workspace, $owner, (int) $correction->getKey());
            $this->assertSame('posted', $postedCorrection->status);
        }

        $slipBeforeLock = DB::table('payroll_slips')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $mainSlip)
            ->first(['net_amount']);

        $locked = app(LockPayrollPeriod::class)->execute($workspace, $owner, $periodId);
        $this->assertSame('locked', $locked->status);

        $payable = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('payroll_slip_id', $mainSlip)
            ->first();

        $this->assertNotNull($payable);
        $this->assertSame(
            0,
            Decimal::compare(
                Decimal::add((string) $slipBeforeLock->net_amount, '0.3000'),
                (string) $payable->total_amount,
            ),
        );

        $latestCorrectionJournalId = DB::table('payroll_run_corrections')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('original_run_id', $mainRunId)
            ->where('status', 'posted')
            ->orderByDesc('id')
            ->value('journal_entry_id');

        $this->assertSame((int) $latestCorrectionJournalId, (int) $payable->journal_entry_id);
        $this->assertDatabaseCount('financial_payables', 2);
        $this->assertDatabaseHas('payroll_payable_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'payable_id' => $payable->id,
            'payroll_slip_id' => $mainSlip,
            'event_type' => 'created',
            'to_amount' => Decimal::add((string) $slipBeforeLock->net_amount, '0.3000'),
            'journal_entry_id' => $latestCorrectionJournalId,
        ]);
    }

    public function test_payroll_payments_do_not_publish_generic_supplier_webhook_events(): void
    {
        $scenario = $this->createPayrollScenario('Payroll webhook privacy');
        $owner = $scenario[0];
        $tenant = $scenario[1];
        $workspace = $scenario[2];
        $mainBranch = $scenario[3];
        $mainSlip = (int) $scenario[5];
        $periodId = (int) $scenario[9];
        $mainRunId = (int) $scenario[10];
        $secondaryRunId = (int) $scenario[11];

        $chart = collect(app(ChartOfAccounts::class)->ensure($workspace, $owner))->keyBy('code');
        $postingData = [
            'chart_accounts' => [
                'payroll_expense' => (int) $chart['6000']->id,
                'employer_insurance_expense' => (int) $chart['6000']->id,
                'net_payable' => (int) $chart['2000']->id,
                'income_tax_payable' => (int) $chart['2300']->id,
                'employee_insurance_payable' => (int) $chart['2100']->id,
                'employer_insurance_payable' => (int) $chart['2100']->id,
                'deduction_accounts' => [],
            ],
        ];

        foreach ([$mainRunId, $secondaryRunId] as $runId) {
            $approved = app(ApprovePayrollRun::class)->execute($workspace, $owner, $runId);
            $this->assertSame('approved', $approved->status);

            $posted = app(PostPayrollRunToLedger::class)->execute(
                $workspace,
                $owner,
                $runId,
                $postingData,
            );
            $this->assertSame('posted', $posted->status);
        }

        $locked = app(LockPayrollPeriod::class)->execute($workspace, $owner, $periodId);
        $this->assertSame('locked', $locked->status);

        $payable = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('payroll_slip_id', $mainSlip)
            ->first();

        $this->assertNotNull($payable);
        $this->assertNull($payable->supplier_party_id);
        $this->assertSame('open', $payable->status);

        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'Payroll disbursement bank',
            'type' => 'bank',
            'currency' => 'IRR',
            'branch_id' => $mainBranch->getKey(),
        ]);

        DB::table('api_webhook_endpoints')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'Supplier payment subscriber',
            'url' => 'https://trusted.example.test/events',
            'signing_secret_encrypted' => Crypt::encryptString('test-webhook-signing-secret'),
            'events' => json_encode(['financial.payable.payment_recorded'], JSON_THROW_ON_ERROR),
            'is_active' => true,
            'max_attempts' => 6,
            'timeout_seconds' => 10,
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(FinancialDocumentService::class)->payPayable(
            (int) $workspace->getKey(),
            (int) $payable->id,
            $owner,
            [
                'amount' => (string) $payable->total_amount,
                'financial_account_id' => (int) $account->getKey(),
                'exchange_rate' => '1',
                'note' => 'Payroll disbursement',
                'idempotency_key' => 'payroll-webhook-privacy-attempt-01',
            ],
        );

        $this->assertDatabaseCount('financial_payable_payments', 1);
        $this->assertDatabaseCount('api_webhook_deliveries', 0);
    }

    public function test_payroll_manager_without_branch_assignment_cannot_create_employee(): void
    {
        [$owner, $tenant, $workspace, $mainBranch] = $this->createPayrollScenario('Payroll write branch isolation');

        $manager = $this->addWorkspaceMember(
            $owner,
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

    public function test_inactive_tenant_member_cannot_access_payroll_with_stale_active_workspace_and_branch_memberships(): void
    {
        [$owner, $tenant, $workspace, $mainBranch] = $this->createPayrollScenario('Payroll inactive tenant membership');

        $employee = $this->addWorkspaceMember(
            $owner,
            $tenant,
            $workspace,
            'payroll-viewer-inactive-tenant',
            ['payroll.view'],
            (int) $mainBranch->getKey(),
        );

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $employee->getKey())
            ->update(['status' => 'inactive']);

        app(CurrentTenant::class)->set($tenant);

        $this->expectException(AuthorizationException::class);

        DB::transaction(function () use ($workspace, $employee): void {
            app(PayrollAuthorization::class)->branchScope(
                $workspace,
                $employee,
                'payroll.view',
                true,
            );
        });
    }

    /**
     * @return array{User, Tenant, Workspace, Branch, Branch, int, int, string, string, int, int, int}
     */

    public function test_disabled_main_account_cannot_authorize_payroll_with_existing_active_memberships(): void
    {
        [$owner, $tenant, $workspace] = $this->createPayrollScenario('Disabled account payroll guard');
        $owner->forceFill(['disabled_at' => now()])->save();

        app(CurrentTenant::class)->set($tenant);

        $this->expectException(AuthorizationException::class);
        DB::transaction(function () use ($workspace, $owner): void {
            app(PayrollAuthorization::class)->branchScope(
                $workspace,
                $owner,
                'payroll.view',
                true,
            );
        });
    }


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

        $reviewer = User::factory()->create();
        $tenant->users()->attach($reviewer->getKey(), ['role' => 'member']);
        $workspace->users()->attach($reviewer->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'owner',
            'status' => 'active',
        ]);

        $mainEmployee = $this->createActiveEmployee($workspace, $owner, (int) $mainBranch->getKey(), 'PAY-MAIN');
        $secondaryEmployee = $this->createActiveEmployee($workspace, $owner, (int) $secondaryBranch->getKey(), 'PAY-SECONDARY');
        $this->createActiveRules($workspace, $owner, $reviewer);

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
            (int) $period->getKey(),
            (int) $mainRun->getKey(),
            (int) $secondaryRun->getKey(),
        ];
    }

    private function createActiveEmployee(Workspace $workspace, User $owner, int $branchId, string $code): PayrollEmployee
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

    private function createActiveRules(Workspace $workspace, User $owner, User $reviewer): void
    {
        $taxRule = app(CreatePayrollRuleSet::class)->execute($workspace, $owner, [
            'rule_type' => 'income_tax',
            'version' => 'tax-http-v1',
            'name' => 'Payroll HTTP test tax rules',
            'effective_from' => '2026-03-21',
            'source_authority' => 'سازمان امور مالیاتی',
            'source_reference' => 'PAYROLL-HTTP-TAX-1',
            'source_document_date' => '2026-03-21',
            'source_url' => 'https://tax.gov.ir/payroll-rule',
            'rules' => [
                'basis' => 'period',
                'exemption' => '0',
                'base_salary_taxable' => false,
                'brackets' => [['up_to' => null, 'rate' => '0']],
            ],
        ]);
        app(ActivatePayrollRuleSet::class)->execute($workspace, $reviewer, (int) $taxRule->getKey());

        $insuranceRule = app(CreatePayrollRuleSet::class)->execute($workspace, $owner, [
            'rule_type' => 'social_insurance',
            'version' => 'insurance-http-v1',
            'name' => 'Payroll HTTP test insurance rules',
            'effective_from' => '2026-03-21',
            'source_authority' => 'سازمان تأمین اجتماعی',
            'source_reference' => 'PAYROLL-HTTP-INSURANCE-1',
            'source_document_date' => '2026-03-21',
            'source_url' => 'https://tamin.ir/payroll-rule',
            'rules' => [
                'base_salary_insurable' => false,
                'employee_rate' => '0',
                'employer_rate' => '0',
            ],
        ]);
        app(ActivatePayrollRuleSet::class)->execute($workspace, $reviewer, (int) $insuranceRule->getKey());
    }

    private function addWorkspaceMember(
        User $createdBy,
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
            'created_by' => $createdBy->getKey(),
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
