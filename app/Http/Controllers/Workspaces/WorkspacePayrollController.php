<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\CostCenter;
use App\Models\FinancialChartAccount;
use App\Models\PayrollContract;
use App\Models\PayrollContractRevision;
use App\Models\PayrollContractTermination;
use App\Models\PayrollEmployee;
use App\Models\PayrollPeriod;
use App\Models\PayrollRuleSet;
use App\Models\PayrollRun;
use App\Models\PayrollSlip;
use App\Models\Workspace;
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
use App\Services\Payroll\PayrollAuthorization;
use App\Services\Payroll\PostPayrollRunToLedger;
use App\Services\Payroll\RevisePayrollContract;
use App\Services\Payroll\TerminatePayrollContract;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class WorkspacePayrollController extends Controller
{
    public function index(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        PayrollAuthorization $authorization,
    ): Response {
        $tenant = $currentTenant->require();
        $actor = $request->user();
        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['currency', 'timezone']);
        abort_unless($organization, 404);

        $timezone = filled($organization->timezone)
            ? (string) $organization->timezone
            : (string) config('app.timezone', 'UTC');

        $branchScope = $authorization->branchScope($workspace, $actor, 'payroll.view');
        $canManage = false;

        try {
            $authorization->branchScope($workspace, $actor, 'payroll.manage');
            $canManage = true;
        } catch (AuthorizationException) {
            // Read-only members may view the protected payroll overview.
        }

        $compensationScope = [];
        $canViewCompensation = false;

        try {
            $compensationScope = $authorization->branchScope($workspace, $actor, 'payroll.compensation.view');
            $canViewCompensation = true;
        } catch (AuthorizationException) {
            // Payroll access alone never grants access to compensation amounts.
        }

        $employees = PayrollEmployee::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope))
            ->with(['branch:id,name', 'costCenter:id,name'])
            ->orderBy('employee_code')
            ->limit(100)
            ->get([
                'id', 'tenant_id', 'workspace_id', 'branch_id', 'cost_center_id',
                'employee_code', 'full_name', 'employment_status', 'hired_at',
            ]);

        $contracts = PayrollContract::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('employee_id', $employees->modelKeys())
            ->when($branchScope !== null, fn ($query) => $query->where(function ($nested) use ($branchScope): void {
                // A contract's explicit branch takes precedence over the employee's
                // default branch. Do not expose cross-branch contracts merely because
                // the employee also has an assignment in an allowed branch.
                $nested->whereNull('branch_id')->orWhereIn('branch_id', $branchScope);
            }))
            ->with(['employee:id,employee_code,full_name,branch_id', 'costCenter:id,name,branch_id'])
            ->orderByDesc('starts_on')
            ->limit(100)
            ->get([
                'id', 'tenant_id', 'workspace_id', 'employee_id', 'contract_number',
                'employment_type', 'job_title', 'department_name', 'starts_on', 'ends_on',
                'pay_frequency', 'base_salary', 'currency', 'status', 'branch_id',
                'cost_center_id', 'weekly_working_hours',
            ]);

        $periods = PayrollPeriod::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->withCount(['runs' => fn ($query) => $query
                ->when($branchScope !== null, fn ($runs) => $runs->whereIn('branch_id', $branchScope))])
            ->orderByDesc('starts_on')
            ->limit(24)
            ->get([
                'id', 'period_code', 'title', 'starts_on', 'ends_on',
                'pay_frequency', 'payable_on', 'status', 'locked_at',
            ]);

        $runs = PayrollRun::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope))
            ->with(['period:id,period_code,title', 'taxRuleSet:id,version', 'insuranceRuleSet:id,version', 'slips:id,run_id,employee_id,status', 'slips.employee:id,employee_code,full_name'])
            ->orderByDesc('created_at')
            ->limit(40)
            ->get([
                'id', 'tenant_id', 'workspace_id', 'period_id', 'branch_id',
                'tax_rule_set_id', 'insurance_rule_set_id', 'revision', 'status',
                'currency', 'employee_count', 'gross_total', 'deduction_total',
                'tax_total', 'employee_insurance_total', 'employer_insurance_total',
                'net_total', 'journal_entry_id', 'created_at',
            ]);

        $ruleSets = PayrollRuleSet::query()
            ->with('reviewer:id,name')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->orderBy('rule_type')
            ->orderByDesc('effective_from')
            ->limit(40)
            ->get([
                'id', 'rule_type', 'version', 'name', 'effective_from', 'effective_to',
                'source_authority', 'source_reference', 'status', 'reviewed_at',
            ]);

        $branches = Branch::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->when($branchScope !== null, fn ($query) => $query->whereIn('id', $branchScope))
            ->orderBy('name')
            ->get(['id', 'name']);

        return Inertia::render('workspaces/payroll/index', [
            'workspace' => [
                'id' => (int) $workspace->getKey(),
                'name' => $workspace->name,
                'currency' => $organization->currency,
            ],
            'today' => now($timezone)->toDateString(),
            'canManage' => $canManage,
            'canViewCompensation' => $canViewCompensation,
            'employees' => $employees->map(fn (PayrollEmployee $employee): array => [
                'id' => (int) $employee->getKey(),
                'code' => $employee->employee_code,
                'name' => $employee->full_name,
                'status' => $employee->employment_status,
                'hiredAt' => $employee->hired_at?->toDateString(),
                'branch' => $employee->branch?->name,
                'costCenter' => $employee->costCenter?->name,
            ]),
            'contracts' => $contracts->map(function (PayrollContract $contract) use ($canViewCompensation, $compensationScope): array {
                $contractBranchId = $contract->branch_id === null
                    ? $contract->employee?->branch_id
                    : $contract->branch_id;
                $canViewContractCompensation = $canViewCompensation && (
                    $compensationScope === null
                    || ($contractBranchId !== null && in_array((int) $contractBranchId, $compensationScope, true))
                );

                return [
                    'id' => (int) $contract->getKey(),
                    'employeeId' => (int) $contract->employee_id,
                    'employeeCode' => $contract->employee?->employee_code,
                    'employeeName' => $contract->employee?->full_name,
                    'number' => $contract->contract_number,
                    'jobTitle' => $contract->job_title,
                    'departmentName' => $contract->department_name,
                    'costCenterName' => $contract->costCenter?->name,
                    'weeklyWorkingHours' => $canViewContractCompensation && $contract->weekly_working_hours !== null
                        ? (string) $contract->weekly_working_hours
                        : null,
                    'startsOn' => $contract->starts_on?->toDateString(),
                    'endsOn' => $contract->ends_on?->toDateString(),
                    'payFrequency' => $contract->pay_frequency,
                    'baseSalary' => $canViewContractCompensation ? (string) $contract->base_salary : null,
                    'currency' => $contract->currency,
                    'status' => $contract->status,
                ];
            }),
            'periods' => $periods->map(fn (PayrollPeriod $period): array => [
                'id' => (int) $period->getKey(),
                'code' => $period->period_code,
                'title' => $period->title,
                'startsOn' => $period->starts_on?->toDateString(),
                'endsOn' => $period->ends_on?->toDateString(),
                'payFrequency' => $period->pay_frequency,
                'payableOn' => $period->payable_on?->toDateString(),
                'status' => $period->status,
                'runsCount' => (int) $period->runs_count,
                'lockedAt' => $period->locked_at?->toIso8601String(),
            ]),
            'runs' => $runs->map(function (PayrollRun $run) use ($canViewCompensation, $compensationScope): array {
                $canViewRunCompensation = $canViewCompensation && (
                    $compensationScope === null
                    || ($run->branch_id !== null && in_array((int) $run->branch_id, $compensationScope, true))
                );

                return [
                    'id' => (int) $run->getKey(),
                    'periodId' => (int) $run->period_id,
                    'periodCode' => $run->period?->period_code,
                    'branchId' => $run->branch_id === null ? null : (int) $run->branch_id,
                    'revision' => (int) $run->revision,
                    'status' => $run->status,
                    'currency' => $run->currency,
                    'employeeCount' => (int) $run->employee_count,
                    'grossTotal' => $canViewRunCompensation ? (string) $run->gross_total : null,
                    'deductionTotal' => $canViewRunCompensation ? (string) $run->deduction_total : null,
                    'taxTotal' => $canViewRunCompensation ? (string) $run->tax_total : null,
                    'employeeInsuranceTotal' => $canViewRunCompensation ? (string) $run->employee_insurance_total : null,
                    'employerInsuranceTotal' => $canViewRunCompensation ? (string) $run->employer_insurance_total : null,
                    'netTotal' => $canViewRunCompensation ? (string) $run->net_total : null,
                    'journalEntryId' => $run->journal_entry_id === null ? null : (int) $run->journal_entry_id,
                    'taxRuleVersion' => $run->taxRuleSet?->version,
                    'insuranceRuleVersion' => $run->insuranceRuleSet?->version,
                    'slips' => $run->slips->map(fn (PayrollSlip $slip): array => [
                        'id' => (int) $slip->getKey(),
                        'employeeCode' => $slip->employee?->employee_code,
                        'employeeName' => $slip->employee?->full_name,
                        'status' => $slip->status,
                    ]),
                ];
            }),
            'ruleSets' => $ruleSets->map(fn (PayrollRuleSet $ruleSet): array => [
                'id' => (int) $ruleSet->getKey(),
                'type' => $ruleSet->rule_type,
                'version' => $ruleSet->version,
                'name' => $ruleSet->name,
                'effectiveFrom' => $ruleSet->effective_from?->toDateString(),
                'effectiveTo' => $ruleSet->effective_to?->toDateString(),
                'sourceAuthority' => $ruleSet->source_authority,
                'sourceReference' => $ruleSet->source_reference,
                'status' => $ruleSet->status,
                'reviewedBy' => $ruleSet->reviewer?->name,
                'reviewedAt' => $ruleSet->reviewed_at?->toIso8601String(),
            ]),
            'branches' => $branches,
            'costCenters' => $canManage
                ? CostCenter::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('is_active', true)
                    ->when($branchScope !== null, fn ($query) => $query->where(function ($nested) use ($branchScope): void {
                        $nested->whereNull('branch_id')->orWhereIn('branch_id', $branchScope);
                    }))
                    ->orderBy('name')
                    ->get(['id', 'name', 'branch_id'])
                : [],
            'chartAccounts' => $canManage
                ? FinancialChartAccount::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('is_active', true)
                    ->orderBy('code')
                    ->get(['id', 'code', 'name', 'account_type', 'normal_side'])
                : [],
        ]);
    }

    public function storeEmployee(Request $request, Workspace $workspace, CreatePayrollEmployee $service): RedirectResponse
    {
        $service->execute($workspace, $request->user(), $request->all());

        return back()->with('success', 'پرسنل با موفقیت ثبت شد.');
    }

    public function storeContract(Request $request, Workspace $workspace, CreatePayrollContract $service): RedirectResponse
    {
        $service->execute($workspace, $request->user(), $request->all());

        return back()->with('success', 'قرارداد در وضعیت پیش‌نویس ثبت شد.');
    }

    public function activateContract(Request $request, Workspace $workspace, int $contract, ActivatePayrollContract $service): RedirectResponse
    {
        $service->execute($workspace, $request->user(), $contract);

        return back()->with('success', 'قرارداد فعال شد.');
    }

    public function contractRevisions(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        PayrollAuthorization $authorization,
    ): Response {
        $tenant = $currentTenant->require();
        $actor = $request->user();
        $branchScope = $authorization->branchScope($workspace, $actor, 'payroll.manage');
        $authorization->branchScope($workspace, $actor, 'payroll.compensation.view');
        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['currency', 'timezone']);
        abort_unless($organization, 404);

        $timezone = filled($organization->timezone)
            ? (string) $organization->timezone
            : (string) config('app.timezone', 'UTC');
        $today = now($timezone)->toDateString();
        $tomorrow = now($timezone)->addDay()->toDateString();

        $contracts = PayrollContract::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->whereDoesntHave('terminations')
            ->where(function ($query) use ($today): void {
                $query->whereNull('ends_on')
                    ->orWhereDate('ends_on', '>=', $today);
            })
            ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope))
            ->with('employee:id,employee_code,full_name')
            ->orderBy('contract_number')
            ->limit(200)
            ->get([
                'id', 'tenant_id', 'workspace_id', 'employee_id', 'branch_id',
                'cost_center_id', 'contract_number', 'employment_type', 'job_title',
                'branch_id',
                'department_name', 'starts_on', 'ends_on', 'pay_frequency',
                'base_salary', 'currency', 'weekly_working_hours',
            ])
            ->map(static fn (PayrollContract $contract): array => [
                'id' => (int) $contract->getKey(),
                'employeeId' => (int) $contract->employee_id,
                'employeeCode' => $contract->employee?->employee_code,
                'employeeName' => $contract->employee?->full_name,
                'branchId' => $contract->branch_id === null ? null : (int) $contract->branch_id,
                'costCenterId' => $contract->cost_center_id === null ? null : (int) $contract->cost_center_id,
                'number' => $contract->contract_number,
                'employmentType' => $contract->employment_type,
                'jobTitle' => $contract->job_title,
                'departmentName' => $contract->department_name,
                'startsOn' => $contract->starts_on?->toDateString(),
                'endsOn' => $contract->ends_on?->toDateString(),
                'payFrequency' => $contract->pay_frequency,
                'baseSalary' => (string) $contract->base_salary,
                'currency' => $contract->currency,
                'weeklyWorkingHours' => $contract->weekly_working_hours === null
                    ? null
                    : (string) $contract->weekly_working_hours,
            ]);

        $revisions = PayrollContractRevision::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->when($branchScope !== null, fn ($query) => $query->whereHas(
                'previousContract',
                fn ($contractQuery) => $contractQuery->whereIn('branch_id', $branchScope),
            ))
            ->with([
                'employee:id,employee_code,full_name',
                'previousContract:id,contract_number,job_title',
                'replacementContract:id,contract_number,job_title',
                'creator:id,name',
            ])
            ->orderByDesc('effective_on')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(static fn (PayrollContractRevision $revision): array => [
                'id' => (int) $revision->getKey(),
                'employeeCode' => $revision->employee?->employee_code,
                'employeeName' => $revision->employee?->full_name,
                'previousNumber' => $revision->previousContract?->contract_number,
                'replacementNumber' => $revision->replacementContract?->contract_number,
                'previousTitle' => $revision->previousContract?->job_title,
                'replacementTitle' => $revision->replacementContract?->job_title,
                'effectiveOn' => $revision->effective_on?->toDateString(),
                'reason' => $revision->reason,
                'createdBy' => $revision->creator?->name,
                'createdAt' => $revision->created_at?->toIso8601String(),
            ]);

        $terminations = PayrollContractTermination::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->when($branchScope !== null, fn ($query) => $query->whereHas(
                'contract',
                fn ($contractQuery) => $contractQuery->whereIn('branch_id', $branchScope),
            ))
            ->with([
                'employee:id,employee_code,full_name',
                'contract:id,contract_number,job_title',
                'creator:id,name',
            ])
            ->orderByDesc('last_working_day')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(static fn (PayrollContractTermination $termination): array => [
                'id' => (int) $termination->getKey(),
                'employeeCode' => $termination->employee?->employee_code,
                'employeeName' => $termination->employee?->full_name,
                'contractNumber' => $termination->contract?->contract_number,
                'jobTitle' => $termination->contract?->job_title,
                'employeeStatusAfter' => $termination->employee_after_snapshot['employment_status'] ?? null,
                'lastWorkingDay' => $termination->last_working_day?->toDateString(),
                'reason' => $termination->reason,
                'createdBy' => $termination->creator?->name,
                'createdAt' => $termination->created_at?->toIso8601String(),
            ]);

        return Inertia::render('workspaces/payroll/contract-revisions', [
            'workspace' => [
                'id' => (int) $workspace->getKey(),
                'name' => $workspace->name,
                'currency' => $organization->currency,
            ],
            'today' => $today,
            'tomorrow' => $tomorrow,
            'contracts' => $contracts,
            'costCenters' => CostCenter::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->when($branchScope !== null, fn ($query) => $query->where(function ($nested) use ($branchScope): void {
                    $nested->whereNull('branch_id')->orWhereIn('branch_id', $branchScope);
                }))
                ->orderBy('name')
                ->get(['id', 'name', 'branch_id'])
                ->map(static fn (CostCenter $costCenter): array => [
                    'id' => (int) $costCenter->getKey(),
                    'name' => (string) $costCenter->name,
                    'branchId' => $costCenter->branch_id === null ? null : (int) $costCenter->branch_id,
                ])
                ->all(),
            'revisions' => $revisions,
            'terminations' => $terminations,
        ]);
    }

    public function reviseContract(
        Request $request,
        Workspace $workspace,
        int $contract,
        RevisePayrollContract $service,
    ): RedirectResponse {
        $data = $request->all();
        $service->execute($workspace, $request->user(), $contract, $data);

        return back()->with('success', 'اصلاحیه قرارداد از تاریخ اثر ثبت و فعال شد؛ نسخه قبلی در تاریخچه حفظ شد.');
    }

    public function terminateContract(
        Request $request,
        Workspace $workspace,
        int $contract,
        TerminatePayrollContract $service,
    ): RedirectResponse {
        $service->execute($workspace, $request->user(), $contract, $request->only([
            'last_working_day',
            'reason',
        ]));

        return back()->with('success', 'خاتمه قرارداد با حفظ سوابق و دلیل ثبت شد.');
    }

    public function storeRuleSet(Request $request, Workspace $workspace, CreatePayrollRuleSet $service): RedirectResponse
    {
        $service->execute($workspace, $request->user(), $request->all());

        return back()->with('success', 'نسخه قواعد حقوق با وضعیت پیش‌نویس ذخیره شد.');
    }

    public function activateRuleSet(Request $request, Workspace $workspace, int $ruleSet, ActivatePayrollRuleSet $service): RedirectResponse
    {
        $service->execute($workspace, $request->user(), $ruleSet);

        return back()->with('success', 'نسخه قواعد فعال شد.');
    }

    public function storePeriod(Request $request, Workspace $workspace, CreatePayrollPeriod $service): RedirectResponse
    {
        $service->execute($workspace, $request->user(), $request->all());

        return back()->with('success', 'دوره حقوق ثبت شد.');
    }

    public function storeRun(Request $request, Workspace $workspace, CreatePayrollRun $service): RedirectResponse
    {
        $service->execute($workspace, $request->user(), $request->all());

        return back()->with('success', 'اجرای جدید حقوق ساخته شد.');
    }

    public function calculateRun(Request $request, Workspace $workspace, int $run, CalculatePayrollRun $service): RedirectResponse
    {
        $service->execute($workspace, $request->user(), $run, $request->only('employee_inputs'));

        return back()->with('success', 'محاسبه حقوق و فیش‌های پیش‌نویس ذخیره شد.');
    }

    public function approveRun(Request $request, Workspace $workspace, int $run, ApprovePayrollRun $service): RedirectResponse
    {
        $service->execute($workspace, $request->user(), $run);

        return back()->with('success', 'اجرای حقوق تأیید شد.');
    }

    public function postRun(Request $request, Workspace $workspace, int $run, PostPayrollRunToLedger $service): RedirectResponse
    {
        $service->execute($workspace, $request->user(), $run, $request->only('chart_accounts'));

        return back()->with('success', 'سند حقوق در دفترکل مشترک ثبت شد.');
    }

    public function lockPeriod(Request $request, Workspace $workspace, int $period, LockPayrollPeriod $service): RedirectResponse
    {
        $service->execute($workspace, $request->user(), $period);

        return back()->with('success', 'دوره حقوق قفل و فیش‌ها صادر شدند.');
    }

    public function showSlip(
        Request $request,
        Workspace $workspace,
        int $slip,
        CurrentTenant $currentTenant,
        PayrollAuthorization $authorization,
    ): Response {
        $tenant = $currentTenant->require();
        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['timezone']);
        abort_unless($organization, 404);

        $timezone = filled($organization->timezone)
            ? (string) $organization->timezone
            : (string) config('app.timezone', 'UTC');

        $payrollSlip = PayrollSlip::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($slip)
            ->with([
                'employee:id,employee_code,full_name',
                'contract:id,contract_number,job_title',
                'branch:id,name',
                'costCenter:id,name',
                'run:id,period_id,revision,status',
                'run.period:id,period_code,title',
                'lines:id,slip_id,component_code,line_type,description,quantity,unit_rate,amount,is_employer_cost',
            ])
            ->firstOrFail();

        $authorization->assertBranchAccess(
            $workspace,
            $request->user(),
            'payroll.compensation.view',
            $payrollSlip->branch_id === null ? null : (int) $payrollSlip->branch_id,
        );

        $timeSummary = DB::table('payroll_slip_time_summaries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('slip_id', $payrollSlip->getKey())
            ->first([
                'attendance_minutes',
                'attendance_days',
                'paid_leave_minutes',
                'unpaid_leave_minutes',
                'overtime_minutes',
                'approved_entry_count',
                'period_starts_on',
                'period_ends_on',
                'snapshot_hash',
            ]);

        $correctionRows = DB::table('payroll_run_correction_lines as lines')
            ->join('payroll_run_corrections as corrections', function ($join): void {
                $join->on('corrections.id', '=', 'lines.correction_id')
                    ->on('corrections.tenant_id', '=', 'lines.tenant_id')
                    ->on('corrections.workspace_id', '=', 'lines.workspace_id');
            })
            ->where('lines.tenant_id', $tenant->getKey())
            ->where('lines.workspace_id', $workspace->getKey())
            ->where('lines.original_slip_id', $payrollSlip->getKey())
            ->where('corrections.status', 'posted')
            ->orderBy('corrections.posted_at')
            ->orderBy('lines.id')
            ->get([
                'lines.id',
                'lines.correction_id',
                'lines.correction_type',
                'lines.component_code',
                'lines.description',
                'lines.amount_delta',
                'corrections.reason',
                'corrections.posted_at',
            ]);

        $correctionImpact = [
            'gross' => '0.0000',
            'deductions' => '0.0000',
            'tax' => '0.0000',
            'employeeInsurance' => '0.0000',
            'employerInsurance' => '0.0000',
            'net' => '0.0000',
        ];

        foreach ($correctionRows as $line) {
            $delta = (string) $line->amount_delta;

            switch ((string) $line->correction_type) {
                case 'earning':
                    $correctionImpact['gross'] = Decimal::add($correctionImpact['gross'], $delta);
                    $correctionImpact['net'] = Decimal::add($correctionImpact['net'], $delta);
                    break;

                case 'deduction':
                    $correctionImpact['deductions'] = Decimal::add($correctionImpact['deductions'], $delta);
                    $correctionImpact['net'] = Decimal::add(
                        $correctionImpact['net'],
                        Decimal::multiply($delta, '-1'),
                    );
                    break;

                case 'tax':
                    $correctionImpact['tax'] = Decimal::add($correctionImpact['tax'], $delta);
                    $correctionImpact['net'] = Decimal::add(
                        $correctionImpact['net'],
                        Decimal::multiply($delta, '-1'),
                    );
                    break;

                case 'insurance':
                    $correctionImpact['employeeInsurance'] = Decimal::add(
                        $correctionImpact['employeeInsurance'],
                        $delta,
                    );
                    $correctionImpact['net'] = Decimal::add(
                        $correctionImpact['net'],
                        Decimal::multiply($delta, '-1'),
                    );
                    break;

                case 'employer_insurance':
                    $correctionImpact['employerInsurance'] = Decimal::add(
                        $correctionImpact['employerInsurance'],
                        $delta,
                    );
                    break;
            }
        }

        $correctionLines = $correctionRows->map(static fn (object $line): array => [
            'id' => (int) $line->id,
            'correctionId' => (int) $line->correction_id,
            'type' => (string) $line->correction_type,
            'componentCode' => (string) $line->component_code,
            'description' => (string) $line->description,
            'amountDelta' => (string) $line->amount_delta,
            'reason' => (string) $line->reason,
            'postedAt' => Carbon::parse((string) $line->posted_at, (string) config('app.timezone', 'UTC'))->setTimezone($timezone)->toIso8601String(),
        ]);

        $effectiveTotals = $correctionRows->isEmpty()
            ? null
            : [
                'gross' => Decimal::add((string) $payrollSlip->gross_amount, $correctionImpact['gross']),
                'deductions' => Decimal::add((string) $payrollSlip->deduction_amount, $correctionImpact['deductions']),
                'tax' => Decimal::add((string) $payrollSlip->tax_amount, $correctionImpact['tax']),
                'employeeInsurance' => Decimal::add(
                    (string) $payrollSlip->employee_insurance_amount,
                    $correctionImpact['employeeInsurance'],
                ),
                'employerInsurance' => Decimal::add(
                    (string) $payrollSlip->employer_insurance_amount,
                    $correctionImpact['employerInsurance'],
                ),
                'net' => Decimal::add((string) $payrollSlip->net_amount, $correctionImpact['net']),
            ];

        $calculationSnapshot = DB::table('payroll_slip_calculation_snapshots')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('slip_id', $payrollSlip->getKey())
            ->first(['snapshot_version', 'snapshot_hash', 'captured_at']);

        return Inertia::render('workspaces/payroll/slips/show', [
            'workspace' => [
                'id' => (int) $workspace->getKey(),
                'name' => $workspace->name,
                'timezone' => $timezone,
            ],
            'slip' => [
                'id' => (int) $payrollSlip->getKey(),
                'employeeCode' => $payrollSlip->employee?->employee_code,
                'employeeName' => $payrollSlip->employee?->full_name,
                'contractNumber' => $payrollSlip->contract?->contract_number,
                'jobTitle' => $payrollSlip->contract?->job_title,
                'branch' => $payrollSlip->branch?->name,
                'costCenter' => $payrollSlip->costCenter?->name,
                'periodCode' => $payrollSlip->run?->period?->period_code,
                'revision' => (int) ($payrollSlip->run?->revision ?? 0),
                'status' => $payrollSlip->status,
                'currency' => $payrollSlip->currency,
                'gross' => (string) $payrollSlip->gross_amount,
                'deductions' => (string) $payrollSlip->deduction_amount,
                'tax' => (string) $payrollSlip->tax_amount,
                'employeeInsurance' => (string) $payrollSlip->employee_insurance_amount,
                'employerInsurance' => (string) $payrollSlip->employer_insurance_amount,
                'net' => (string) $payrollSlip->net_amount,
                'effectiveTotals' => $effectiveTotals,
                'correctionLines' => $correctionLines,
                'issuedAt' => $payrollSlip->issued_at?->toIso8601String(),
                'calculationSnapshot' => $calculationSnapshot === null ? null : [
                    'version' => (string) $calculationSnapshot->snapshot_version,
                    'hash' => (string) $calculationSnapshot->snapshot_hash,
                    'capturedAt' => Carbon::parse((string) $calculationSnapshot->captured_at, (string) config('app.timezone', 'UTC'))->toIso8601String(),
                ],
                'timeSummary' => $timeSummary === null ? null : [
                    'attendanceMinutes' => (int) $timeSummary->attendance_minutes,
                    'attendanceDays' => (int) $timeSummary->attendance_days,
                    'paidLeaveMinutes' => (int) $timeSummary->paid_leave_minutes,
                    'unpaidLeaveMinutes' => (int) $timeSummary->unpaid_leave_minutes,
                    'overtimeMinutes' => (int) $timeSummary->overtime_minutes,
                    'approvedEntryCount' => (int) $timeSummary->approved_entry_count,
                    'periodStartsOn' => (string) $timeSummary->period_starts_on,
                    'periodEndsOn' => (string) $timeSummary->period_ends_on,
                    'snapshotHash' => (string) $timeSummary->snapshot_hash,
                ],
                'lines' => $payrollSlip->lines->map(fn ($line): array => [
                    'code' => $line->component_code,
                    'type' => $line->line_type,
                    'description' => $line->description,
                    'quantity' => (string) $line->quantity,
                    'unitRate' => (string) $line->unit_rate,
                    'amount' => (string) $line->amount,
                    'employerCost' => (bool) $line->is_employer_cost,
                ]),
            ],
        ]);

    }

    public function downloadCalculationSnapshot(
        Request $request,
        Workspace $workspace,
        int $slip,
        CurrentTenant $currentTenant,
        PayrollAuthorization $authorization,
    ): StreamedResponse {
        $tenant = $currentTenant->require();
        $payrollSlip = PayrollSlip::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($slip)
            ->firstOrFail();

        $authorization->assertBranchAccess(
            $workspace,
            $request->user(),
            'payroll.compensation.view',
            $payrollSlip->branch_id === null ? null : (int) $payrollSlip->branch_id,
        );

        $record = DB::table('payroll_slip_calculation_snapshots')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('slip_id', $payrollSlip->getKey())
            ->first([
                'snapshot_version',
                'snapshot_ciphertext',
                'snapshot_hash',
                'captured_at',
                'run_id',
                'employee_id',
                'contract_id',
                'branch_id',
                'period_id',
            ]);

        abort_unless($record, 404);

        try {
            $snapshotJson = Crypt::decryptString((string) $record->snapshot_ciphertext);
            $actualHash = hash('sha256', $snapshotJson);
            $snapshot = json_decode($snapshotJson, true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            abort(409, 'Snapshot محاسبه قابل اعتبارسنجی نیست.');
        }

        if (! hash_equals((string) $record->snapshot_hash, $actualHash)
            || ! is_array($snapshot)
            || ($snapshot['schema'] ?? null) !== (string) $record->snapshot_version
            || (int) ($snapshot['scope']['slip_id'] ?? 0) !== (int) $payrollSlip->getKey()
            || (int) ($snapshot['scope']['run_id'] ?? 0) !== (int) $record->run_id
            || (int) ($snapshot['scope']['employee_id'] ?? 0) !== (int) $record->employee_id
            || (int) ($snapshot['scope']['contract_id'] ?? 0) !== (int) $record->contract_id
            || (int) ($snapshot['scope']['period_id'] ?? 0) !== (int) $record->period_id) {
            abort(409, 'یکپارچگی یا محدوده Snapshot محاسبه معتبر نیست.');
        }

        $capturedAt = str_replace([':', ' '], ['-', '_'], (string) $record->captured_at);
        $filename = 'payroll-calculation-'.$payrollSlip->getKey().'-'.$capturedAt.'.json';

        return response()->streamDownload(
            static function () use ($snapshotJson): void {
                echo $snapshotJson;
            },
            $filename,
            [
                'Content-Type' => 'application/json; charset=UTF-8',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }
}
