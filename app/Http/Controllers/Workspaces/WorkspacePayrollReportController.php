<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\CostCenter;
use App\Models\Tenant;
use App\Models\Workspace;
use App\Services\Payroll\PayrollAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use UnexpectedValueException;

final class WorkspacePayrollReportController extends Controller
{
    public function __invoke(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        PayrollAuthorization $authorization,
    ): Response {
        $tenant = $currentTenant->require();
        $branchScope = $authorization->branchScope(
            $workspace,
            $request->user(),
            'payroll.compensation.view',
        );

        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'group_by' => ['nullable', Rule::in(['workspace', 'branch', 'cost_center'])],
            'branch_id' => [
                'nullable',
                'integer',
                Rule::exists('branches', 'id')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('status', 'active'),
            ],
            'cost_center_id' => [
                'nullable',
                'integer',
                Rule::exists('cost_centers', 'id')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('is_active', true),
            ],
        ]);

        if (
            isset($filters['from'], $filters['to'])
            && $filters['from'] > $filters['to']
        ) {
            throw ValidationException::withMessages([
                'to' => 'تاریخ پایان باید بعد از تاریخ شروع باشد.',
            ]);
        }

        $selectedBranchId = isset($filters['branch_id']) ? (int) $filters['branch_id'] : null;
        if (
            $selectedBranchId !== null
            && $branchScope !== null
            && ! in_array($selectedBranchId, $branchScope, true)
        ) {
            throw new AuthorizationException('به گزارش شعبه انتخاب‌شده دسترسی ندارید.');
        }

        $groupBy = $filters['group_by'] ?? 'branch';
        $query = $this->baseQuery($tenant, $workspace, $branchScope, $filters);

        if ($groupBy === 'workspace') {
            $query
                ->selectRaw('? as dimension_type', ['workspace'])
                ->selectRaw('? as dimension_id', [(int) $workspace->getKey()])
                ->selectRaw('? as dimension_name', [$workspace->name])
                ->groupBy('slips.currency');
        } elseif ($groupBy === 'cost_center') {
            $query->leftJoin('cost_centers as centers', function ($join): void {
                $join->on('centers.id', '=', 'slips.cost_center_id')
                    ->on('centers.tenant_id', '=', 'slips.tenant_id')
                    ->on('centers.workspace_id', '=', 'slips.workspace_id');
            })
                ->selectRaw('? as dimension_type', ['cost_center'])
                ->addSelect('centers.id as dimension_id')
                ->selectRaw('COALESCE(centers.name, ?) as dimension_name', ['بدون مرکز هزینه'])
                ->groupBy('centers.id', 'centers.name', 'slips.currency');
        } else {
            $query->leftJoin('branches as branches', function ($join): void {
                $join->on('branches.id', '=', 'slips.branch_id')
                    ->on('branches.tenant_id', '=', 'slips.tenant_id')
                    ->on('branches.workspace_id', '=', 'slips.workspace_id');
            })
                ->selectRaw('? as dimension_type', ['branch'])
                ->addSelect('branches.id as dimension_id')
                ->selectRaw('COALESCE(branches.name, ?) as dimension_name', ['بدون شعبه'])
                ->groupBy('branches.id', 'branches.name', 'slips.currency');
        }

        $rows = $query
            ->addSelect('slips.currency')
            ->selectRaw('COUNT(*) as slip_count')
            ->selectRaw('COUNT(DISTINCT slips.employee_id) as employee_count')
            ->selectRaw('SUM(slips.gross_amount + COALESCE(correction_impacts.gross_delta, 0)) as gross_total')
            ->selectRaw('SUM(slips.deduction_amount + COALESCE(correction_impacts.deduction_delta, 0)) as deduction_total')
            ->selectRaw('SUM(slips.tax_amount + COALESCE(correction_impacts.tax_delta, 0)) as tax_total')
            ->selectRaw('SUM(slips.employee_insurance_amount + COALESCE(correction_impacts.employee_insurance_delta, 0)) as employee_insurance_total')
            ->selectRaw('SUM(slips.employer_insurance_amount + COALESCE(correction_impacts.employer_insurance_delta, 0)) as employer_insurance_total')
            ->selectRaw('SUM(slips.net_amount + COALESCE(correction_impacts.net_delta, 0)) as net_total')
            ->orderBy('slips.currency')
            ->orderBy('dimension_name')
            ->get()
            ->map(fn (object $row): array => [
                'dimensionType' => (string) $row->dimension_type,
                'dimensionId' => $row->dimension_id === null ? null : (int) $row->dimension_id,
                'dimensionName' => (string) $row->dimension_name,
                'currency' => (string) $row->currency,
                'slipCount' => (int) $row->slip_count,
                'employeeCount' => (int) $row->employee_count,
                'grossTotal' => $this->normalizeAggregateAmount($row->gross_total),
                'deductionTotal' => $this->normalizeAggregateAmount($row->deduction_total),
                'taxTotal' => $this->normalizeAggregateAmount($row->tax_total),
                'employeeInsuranceTotal' => $this->normalizeAggregateAmount($row->employee_insurance_total),
                'employerInsuranceTotal' => $this->normalizeAggregateAmount($row->employer_insurance_total),
                'netTotal' => $this->normalizeAggregateAmount($row->net_total),
            ]);

        $currencyTotals = $this->currencyTotals(
            $this->baseQuery($tenant, $workspace, $branchScope, $filters),
        );

        return Inertia::render('workspaces/payroll/reports/index', [
            'workspace' => [
                'id' => (int) $workspace->getKey(),
                'name' => $workspace->name,
                'currency' => $workspace->organization?->currency,
            ],
            'filters' => [
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
                'groupBy' => $groupBy,
                'branchId' => $selectedBranchId,
                'costCenterId' => isset($filters['cost_center_id'])
                    ? (int) $filters['cost_center_id']
                    : null,
            ],
            'branches' => Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active')
                ->when($branchScope !== null, fn ($branches) => $branches->whereIn('id', $branchScope))
                ->orderBy('name')
                ->get(['id', 'name']),
            'costCenters' => CostCenter::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->when($branchScope !== null, function ($centers) use ($branchScope): void {
                    if ($branchScope === []) {
                        $centers->whereRaw('1 = 0');

                        return;
                    }

                    $centers->where(function ($query) use ($branchScope): void {
                        $query->whereNull('branch_id')->orWhereIn('branch_id', $branchScope);
                    });
                })
                ->orderBy('name')
                ->get(['id', 'name', 'branch_id']),
            'rows' => $rows,
            'currencyTotals' => $currencyTotals,
            'finalizedOnly' => true,
            'postedCorrectionsIncluded' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function baseQuery(
        Tenant $tenant,
        Workspace $workspace,
        ?array $branchScope,
        array $filters,
    ): Builder {
        return DB::table('payroll_slips as slips')
            ->join('payroll_runs as runs', function ($join): void {
                $join->on('runs.id', '=', 'slips.run_id')
                    ->on('runs.tenant_id', '=', 'slips.tenant_id')
                    ->on('runs.workspace_id', '=', 'slips.workspace_id');
            })
            ->join('payroll_periods as periods', function ($join): void {
                $join->on('periods.id', '=', 'runs.period_id')
                    ->on('periods.tenant_id', '=', 'runs.tenant_id')
                    ->on('periods.workspace_id', '=', 'runs.workspace_id');
            })
            ->leftJoinSub(
                $this->postedCorrectionImpacts($tenant, $workspace),
                'correction_impacts',
                fn ($join) => $join->on('correction_impacts.slip_id', '=', 'slips.id'),
            )
            ->where('slips.tenant_id', $tenant->getKey())
            ->where('slips.workspace_id', $workspace->getKey())
            ->where('slips.status', 'issued')
            ->whereNotNull('slips.issued_at')
            ->where('runs.status', 'locked')
            ->where('periods.status', 'locked')
            ->when($branchScope !== null, function ($query) use ($branchScope): void {
                if ($branchScope === []) {
                    $query->whereRaw('1 = 0');

                    return;
                }

                $query->whereIn('slips.branch_id', $branchScope);
            })
            ->when(isset($filters['from']), fn ($query) => $query->whereDate('periods.ends_on', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($query) => $query->whereDate('periods.starts_on', '<=', $filters['to']))
            ->when(isset($filters['branch_id']), fn ($query) => $query->where('slips.branch_id', (int) $filters['branch_id']))
            ->when(isset($filters['cost_center_id']), fn ($query) => $query->where('slips.cost_center_id', (int) $filters['cost_center_id']));
    }

    /**
     * Aggregate only posted payroll corrections, with one result row per
     * original slip so report totals do not multiply their base payslip rows.
     */
    private function postedCorrectionImpacts(Tenant $tenant, Workspace $workspace): Builder
    {
        return DB::table('payroll_run_correction_lines as lines')
            ->join('payroll_run_corrections as corrections', function ($join): void {
                $join->on('corrections.id', '=', 'lines.correction_id')
                    ->on('corrections.tenant_id', '=', 'lines.tenant_id')
                    ->on('corrections.workspace_id', '=', 'lines.workspace_id');
            })
            ->where('corrections.tenant_id', $tenant->getKey())
            ->where('corrections.workspace_id', $workspace->getKey())
            ->where('corrections.status', 'posted')
            ->groupBy('lines.original_slip_id')
            ->select('lines.original_slip_id as slip_id')
            ->selectRaw("SUM(CASE WHEN lines.correction_type = 'earning' THEN lines.amount_delta ELSE 0 END) as gross_delta")
            ->selectRaw("SUM(CASE WHEN lines.correction_type = 'deduction' THEN lines.amount_delta ELSE 0 END) as deduction_delta")
            ->selectRaw("SUM(CASE WHEN lines.correction_type = 'tax' THEN lines.amount_delta ELSE 0 END) as tax_delta")
            ->selectRaw("SUM(CASE WHEN lines.correction_type = 'insurance' THEN lines.amount_delta ELSE 0 END) as employee_insurance_delta")
            ->selectRaw("SUM(CASE WHEN lines.correction_type = 'employer_insurance' THEN lines.amount_delta ELSE 0 END) as employer_insurance_delta")
            ->selectRaw("
                SUM(
                    CASE
                        WHEN lines.correction_type = 'earning' THEN lines.amount_delta
                        WHEN lines.correction_type IN ('deduction', 'tax', 'insurance') THEN -lines.amount_delta
                        ELSE 0
                    END
                ) as net_delta
            ");
    }

    private function normalizeAggregateAmount(mixed $value): string
    {
        $raw = trim((string) ($value ?? '0'));

        if (preg_match('/^(-?)([0-9]+)(?:\\.([0-9]+))?$/D', $raw, $matches) !== 1) {
            throw new UnexpectedValueException('The payroll aggregate is not a plain decimal value.');
        }

        $fraction = $matches[3] ?? '';
        if (strlen($fraction) > 4 && trim(substr($fraction, 4), '0') !== '') {
            throw new UnexpectedValueException('The payroll aggregate exceeds the stored currency precision.');
        }

        return ($matches[1] ?? '').$matches[2].'.'.str_pad(substr($fraction, 0, 4), 4, '0');
    }

    private function currencyTotals(Builder $query): array
    {
        return $query
            ->select('slips.currency')
            ->selectRaw('COUNT(*) as slip_count')
            ->selectRaw('COUNT(DISTINCT slips.employee_id) as employee_count')
            ->selectRaw('SUM(slips.gross_amount + COALESCE(correction_impacts.gross_delta, 0)) as gross_total')
            ->selectRaw('SUM(slips.deduction_amount + COALESCE(correction_impacts.deduction_delta, 0)) as deduction_total')
            ->selectRaw('SUM(slips.tax_amount + COALESCE(correction_impacts.tax_delta, 0)) as tax_total')
            ->selectRaw('SUM(slips.employee_insurance_amount + COALESCE(correction_impacts.employee_insurance_delta, 0)) as employee_insurance_total')
            ->selectRaw('SUM(slips.employer_insurance_amount + COALESCE(correction_impacts.employer_insurance_delta, 0)) as employer_insurance_total')
            ->selectRaw('SUM(slips.net_amount + COALESCE(correction_impacts.net_delta, 0)) as net_total')
            ->groupBy('slips.currency')
            ->orderBy('slips.currency')
            ->get()
            ->map(fn (object $row): array => [
                'currency' => (string) $row->currency,
                'slipCount' => (int) $row->slip_count,
                'employeeCount' => (int) $row->employee_count,
                'grossTotal' => $this->normalizeAggregateAmount($row->gross_total),
                'deductionTotal' => $this->normalizeAggregateAmount($row->deduction_total),
                'taxTotal' => $this->normalizeAggregateAmount($row->tax_total),
                'employeeInsuranceTotal' => $this->normalizeAggregateAmount($row->employee_insurance_total),
                'employerInsuranceTotal' => $this->normalizeAggregateAmount($row->employer_insurance_total),
                'netTotal' => $this->normalizeAggregateAmount($row->net_total),
            ])
            ->all();
    }
}
