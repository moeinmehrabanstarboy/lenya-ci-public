<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\CostCenter;
use App\Models\FinancialChartAccount;
use App\Models\PayrollContract;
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
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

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
            ->with('employee:id,employee_code,full_name,branch_id')
            ->orderByDesc('starts_on')
            ->limit(100)
            ->get([
                'id', 'tenant_id', 'workspace_id', 'employee_id', 'contract_number',
                'employment_type', 'job_title', 'starts_on', 'ends_on',
                'pay_frequency', 'base_salary', 'currency', 'status', 'branch_id',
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
                'currency' => $workspace->organization?->currency,
            ],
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
            'contracts' => $contracts->map(fn (PayrollContract $contract): array => [
                'id' => (int) $contract->getKey(),
                'employeeId' => (int) $contract->employee_id,
                'employeeCode' => $contract->employee?->employee_code,
                'employeeName' => $contract->employee?->full_name,
                'number' => $contract->contract_number,
                'jobTitle' => $contract->job_title,
                'startsOn' => $contract->starts_on?->toDateString(),
                'endsOn' => $contract->ends_on?->toDateString(),
                'payFrequency' => $contract->pay_frequency,
                'baseSalary' => $canViewCompensation && (
                    $compensationScope === null
                    || in_array(
                        $contract->branch_id === null
                            ? ($contract->employee?->branch_id === null ? null : (int) $contract->employee->branch_id)
                            : (int) $contract->branch_id,
                        $compensationScope,
                        true,
                    )
                ) ? (string) $contract->base_salary : null,
                'currency' => $contract->currency,
                'status' => $contract->status,
            ]),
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
            'runs' => $runs->map(fn (PayrollRun $run): array => [
                'id' => (int) $run->getKey(),
                'periodId' => (int) $run->period_id,
                'periodCode' => $run->period?->period_code,
                'branchId' => $run->branch_id === null ? null : (int) $run->branch_id,
                'revision' => (int) $run->revision,
                'status' => $run->status,
                'currency' => $run->currency,
                'employeeCount' => (int) $run->employee_count,
                'grossTotal' => $canViewCompensation && (
                    $compensationScope === null
                    || ($run->branch_id !== null && in_array((int) $run->branch_id, $compensationScope, true))
                ) ? (string) $run->gross_total : null,
                'deductionTotal' => $canViewCompensation && (
                    $compensationScope === null
                    || ($run->branch_id !== null && in_array((int) $run->branch_id, $compensationScope, true))
                ) ? (string) $run->deduction_total : null,
                'taxTotal' => $canViewCompensation && (
                    $compensationScope === null
                    || ($run->branch_id !== null && in_array((int) $run->branch_id, $compensationScope, true))
                ) ? (string) $run->tax_total : null,
                'employeeInsuranceTotal' => $canViewCompensation && (
                    $compensationScope === null
                    || ($run->branch_id !== null && in_array((int) $run->branch_id, $compensationScope, true))
                ) ? (string) $run->employee_insurance_total : null,
                'employerInsuranceTotal' => $canViewCompensation && (
                    $compensationScope === null
                    || ($run->branch_id !== null && in_array((int) $run->branch_id, $compensationScope, true))
                ) ? (string) $run->employer_insurance_total : null,
                'netTotal' => $canViewCompensation && (
                    $compensationScope === null
                    || ($run->branch_id !== null && in_array((int) $run->branch_id, $compensationScope, true))
                ) ? (string) $run->net_total : null,
                'journalEntryId' => $run->journal_entry_id === null ? null : (int) $run->journal_entry_id,
                'taxRuleVersion' => $run->taxRuleSet?->version,
                'insuranceRuleVersion' => $run->insuranceRuleSet?->version,
                'slips' => $run->slips->map(fn (PayrollSlip $slip): array => [
                    'id' => (int) $slip->getKey(),
                    'employeeCode' => $slip->employee?->employee_code,
                    'employeeName' => $slip->employee?->full_name,
                    'status' => $slip->status,
                ]),
            ]),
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
                'reviewedAt' => $ruleSet->reviewed_at?->toIso8601String(),
            ]),
            'branches' => $branches,
            'costCenters' => $canManage
                ? CostCenter::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('is_active', true)
                    ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope))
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

        return Inertia::render('workspaces/payroll/slips/show', [
            'workspace' => ['id' => (int) $workspace->getKey(), 'name' => $workspace->name],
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
                'issuedAt' => $payrollSlip->issued_at?->toIso8601String(),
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
}
