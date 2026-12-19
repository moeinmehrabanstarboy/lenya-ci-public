<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\CostCenter;
use App\Models\Tenant;
use App\Models\Workspace;
use App\Models\User;
use App\Services\Payroll\PayrollAuthorization;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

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
        [$rows, $currencyTotals] = $this->aggregateReport(
            $this->baseQuery($tenant, $workspace, $branchScope, $filters),
            $tenant,
            $workspace,
            $groupBy,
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
     * Return the finalized, currency-separated report data for an authorized
     * assistant reader. This intentionally reuses the same base query and
     * Decimal-safe aggregation as the Payroll report page.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function assistantData(
        Workspace $workspace,
        User $actor,
        array $filters,
        CurrentTenant $currentTenant,
        PayrollAuthorization $authorization,
    ): array {
        foreach (array_keys($filters) as $key) {
            if (! is_string($key) || ! in_array($key, ['from', 'to', 'group_by'], true)) {
                throw ValidationException::withMessages([
                    'filters' => 'Only a bounded date range and report grouping are supported.',
                ]);
            }
        }

        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;
        $groupBy = $filters['group_by'] ?? 'branch';

        if (! is_string($from) || ! is_string($to) || ! in_array($groupBy, ['workspace', 'branch', 'cost_center'], true)) {
            throw ValidationException::withMessages([
                'filters' => 'A valid start date, end date and report grouping are required.',
            ]);
        }

        try {
            $fromDate = CarbonImmutable::createFromFormat('!Y-m-d', $from);
            $toDate = CarbonImmutable::createFromFormat('!Y-m-d', $to);
        } catch (\Throwable) {
            $fromDate = null;
            $toDate = null;
        }

        // At most 93 calendar days inclusive (a 92-day date difference).
        if (
            ! $fromDate
            || ! $toDate
            || $fromDate->format('Y-m-d') !== $from
            || $toDate->format('Y-m-d') !== $to
            || $toDate->lessThan($fromDate)
            || $fromDate->diffInDays($toDate) > 92
        ) {
            throw ValidationException::withMessages([
                'from' => 'The finalized Payroll report range must be valid, ordered and no longer than 93 days.',
            ]);
        }

        $tenant = $currentTenant->require();
        $branchScope = $authorization->branchScope(
            $workspace,
            $actor,
            'payroll.compensation.view',
        );

        $query = $this->baseQuery($tenant, $workspace, $branchScope, [
            'from' => $from,
            'to' => $to,
        ]);
        [$rows, $currencyTotals] = $this->aggregateReport(
            $query,
            $tenant,
            $workspace,
            $groupBy,
        );

        $amountFields = [
            'grossTotal' => 'gross_total',
            'deductionTotal' => 'deduction_total',
            'taxTotal' => 'tax_total',
            'employeeInsuranceTotal' => 'employee_insurance_total',
            'employerInsuranceTotal' => 'employer_insurance_total',
            'netTotal' => 'net_total',
        ];

        $mapAmounts = static function (array $row) use ($amountFields): array {
            $result = [
                'currency' => strtoupper((string) ($row['currency'] ?? '')),
                'slip_count' => (int) ($row['slipCount'] ?? 0),
                'employee_count' => (int) ($row['employeeCount'] ?? 0),
            ];

            foreach ($amountFields as $source => $target) {
                $result[$target] = (string) ($row[$source] ?? '0.0000');
            }

            return $result;
        };

        $mappedRows = array_map(
            static fn (array $row): array => [
                'dimension_type' => (string) ($row['dimensionType'] ?? ''),
                'dimension_name' => mb_substr((string) ($row['dimensionName'] ?? ''), 0, 150, 'UTF-8'),
                ...$mapAmounts($row),
            ],
            $rows,
        );
        $mappedCurrencyTotals = array_map($mapAmounts, $currencyTotals);

        $boundedRows = array_slice($mappedRows, 0, 100);
        $boundedCurrencyTotals = array_slice($mappedCurrencyTotals, 0, 20);

        return [
            'from' => $from,
            'to' => $to,
            'group_by' => $groupBy,
            'rows_total' => count($mappedRows),
            'rows_truncated' => count($mappedRows) > count($boundedRows),
            'rows' => $boundedRows,
            'currency_totals_total' => count($mappedCurrencyTotals),
            'currency_totals_truncated' => count($mappedCurrencyTotals) > count($boundedCurrencyTotals),
            'currency_totals' => $boundedCurrencyTotals,
            'finalized_only' => true,
            'posted_corrections_included' => true,
        ];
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
     * Aggregate issued slips and posted correction lines with integer-backed
     * Decimal arithmetic. SQLite stores DECIMAL-affinity values as floating
     * point in many cases, so SQL SUM can return binary artifacts such as
     * 0.30000000000000004. Read in bounded slip batches and calculate exact
     * four-place totals in PHP instead.
     *
     * @return array{list<array<string, int|string|null>>, list<array<string, int|string>>}
     */
    private function aggregateReport(
        Builder $query,
        Tenant $tenant,
        Workspace $workspace,
        string $groupBy,
    ): array {
        if ($groupBy === 'cost_center') {
            $query->leftJoin('cost_centers as centers', function ($join): void {
                $join->on('centers.id', '=', 'slips.cost_center_id')
                    ->on('centers.tenant_id', '=', 'slips.tenant_id')
                    ->on('centers.workspace_id', '=', 'slips.workspace_id');
            });
        } elseif ($groupBy === 'branch') {
            $query->leftJoin('branches as branches', function ($join): void {
                $join->on('branches.id', '=', 'slips.branch_id')
                    ->on('branches.tenant_id', '=', 'slips.tenant_id')
                    ->on('branches.workspace_id', '=', 'slips.workspace_id');
            });
        }

        $query->select([
            'slips.id as id',
            'slips.employee_id',
            'slips.currency',
            'slips.gross_amount',
            'slips.deduction_amount',
            'slips.tax_amount',
            'slips.employee_insurance_amount',
            'slips.employer_insurance_amount',
            'slips.net_amount',
        ]);

        if ($groupBy === 'workspace') {
            $query
                ->selectRaw('? as dimension_type', ['workspace'])
                ->selectRaw('? as dimension_id', [(int) $workspace->getKey()])
                ->selectRaw('? as dimension_name', [$workspace->name]);
        } elseif ($groupBy === 'cost_center') {
            $query
                ->selectRaw('? as dimension_type', ['cost_center'])
                ->addSelect('centers.id as dimension_id')
                ->selectRaw('COALESCE(centers.name, ?) as dimension_name', ['بدون مرکز هزینه']);
        } else {
            $query
                ->selectRaw('? as dimension_type', ['branch'])
                ->addSelect('branches.id as dimension_id')
                ->selectRaw('COALESCE(branches.name, ?) as dimension_name', ['بدون شعبه']);
        }

        $groupTotals = [];
        $currencyTotals = [];

        $query->chunkById(500, function ($slips) use (
            $tenant,
            $workspace,
            &$groupTotals,
            &$currencyTotals,
        ): void {
            $slipIds = $slips->pluck('id')->map(static fn ($id): int => (int) $id)->all();
            if ($slipIds === []) {
                return;
            }

            $correctionImpacts = [];
            $correctionLines = DB::table('payroll_run_correction_lines as lines')
                ->join('payroll_run_corrections as corrections', function ($join): void {
                    $join->on('corrections.id', '=', 'lines.correction_id')
                        ->on('corrections.tenant_id', '=', 'lines.tenant_id')
                        ->on('corrections.workspace_id', '=', 'lines.workspace_id');
                })
                ->where('corrections.tenant_id', $tenant->getKey())
                ->where('corrections.workspace_id', $workspace->getKey())
                ->where('corrections.status', 'posted')
                ->whereIn('lines.original_slip_id', $slipIds)
                ->orderBy('lines.id')
                ->get([
                    'lines.original_slip_id',
                    'lines.correction_type',
                    'lines.amount_delta',
                ]);

            foreach ($correctionLines as $line) {
                $slipId = (int) $line->original_slip_id;
                $impact = $correctionImpacts[$slipId] ?? [
                    'gross_delta' => '0.0000',
                    'deduction_delta' => '0.0000',
                    'tax_delta' => '0.0000',
                    'employee_insurance_delta' => '0.0000',
                    'employer_insurance_delta' => '0.0000',
                    'net_delta' => '0.0000',
                ];
                $amount = (string) $line->amount_delta;

                switch ((string) $line->correction_type) {
                    case 'earning':
                        $impact['gross_delta'] = Decimal::add($impact['gross_delta'], $amount);
                        $impact['net_delta'] = Decimal::add($impact['net_delta'], $amount);
                        break;

                    case 'deduction':
                        $impact['deduction_delta'] = Decimal::add($impact['deduction_delta'], $amount);
                        $impact['net_delta'] = Decimal::add(
                            $impact['net_delta'],
                            Decimal::multiply($amount, '-1'),
                        );
                        break;

                    case 'tax':
                        $impact['tax_delta'] = Decimal::add($impact['tax_delta'], $amount);
                        $impact['net_delta'] = Decimal::add(
                            $impact['net_delta'],
                            Decimal::multiply($amount, '-1'),
                        );
                        break;

                    case 'insurance':
                        $impact['employee_insurance_delta'] = Decimal::add(
                            $impact['employee_insurance_delta'],
                            $amount,
                        );
                        $impact['net_delta'] = Decimal::add(
                            $impact['net_delta'],
                            Decimal::multiply($amount, '-1'),
                        );
                        break;

                    case 'employer_insurance':
                        $impact['employer_insurance_delta'] = Decimal::add(
                            $impact['employer_insurance_delta'],
                            $amount,
                        );
                        break;
                }

                $correctionImpacts[$slipId] = $impact;
            }

            foreach ($slips as $slip) {
                $slipId = (int) $slip->id;
                $currency = strtoupper((string) $slip->currency);
                $dimensionType = (string) $slip->dimension_type;
                $dimensionId = $slip->dimension_id === null ? null : (int) $slip->dimension_id;
                $dimensionName = (string) $slip->dimension_name;
                $impact = $correctionImpacts[$slipId] ?? [
                    'gross_delta' => '0.0000',
                    'deduction_delta' => '0.0000',
                    'tax_delta' => '0.0000',
                    'employee_insurance_delta' => '0.0000',
                    'employer_insurance_delta' => '0.0000',
                    'net_delta' => '0.0000',
                ];

                $amounts = [
                    'grossTotal' => Decimal::add((string) $slip->gross_amount, $impact['gross_delta']),
                    'deductionTotal' => Decimal::add((string) $slip->deduction_amount, $impact['deduction_delta']),
                    'taxTotal' => Decimal::add((string) $slip->tax_amount, $impact['tax_delta']),
                    'employeeInsuranceTotal' => Decimal::add(
                        (string) $slip->employee_insurance_amount,
                        $impact['employee_insurance_delta'],
                    ),
                    'employerInsuranceTotal' => Decimal::add(
                        (string) $slip->employer_insurance_amount,
                        $impact['employer_insurance_delta'],
                    ),
                    'netTotal' => Decimal::add((string) $slip->net_amount, $impact['net_delta']),
                ];

                $groupKey = $dimensionType.':'.($dimensionId === null ? 'none' : (string) $dimensionId).':'.$currency;
                $groupTotals[$groupKey] ??= [
                    'dimensionType' => $dimensionType,
                    'dimensionId' => $dimensionId,
                    'dimensionName' => $dimensionName,
                    'currency' => $currency,
                    'slipCount' => 0,
                    'employeeIds' => [],
                    ...array_fill_keys(array_keys($amounts), '0.0000'),
                ];
                $groupTotals[$groupKey]['slipCount']++;
                $groupTotals[$groupKey]['employeeIds'][(string) $slip->employee_id] = true;

                $currencyTotals[$currency] ??= [
                    'currency' => $currency,
                    'slipCount' => 0,
                    'employeeIds' => [],
                    ...array_fill_keys(array_keys($amounts), '0.0000'),
                ];
                $currencyTotals[$currency]['slipCount']++;
                $currencyTotals[$currency]['employeeIds'][(string) $slip->employee_id] = true;

                foreach ($amounts as $field => $amount) {
                    $groupTotals[$groupKey][$field] = Decimal::add(
                        $groupTotals[$groupKey][$field],
                        $amount,
                    );
                    $currencyTotals[$currency][$field] = Decimal::add(
                        $currencyTotals[$currency][$field],
                        $amount,
                    );
                }
            }
        }, 'slips.id', 'id');

        // Keep employee IDs only for distinct counting, not in the Inertia payload.
        $rows = array_map(static function (array $row): array {
            $row['employeeCount'] = count($row['employeeIds']);
            unset($row['employeeIds']);

            return $row;
        }, array_values($groupTotals));

        usort($rows, static fn (array $left, array $right): int => [
            $left['currency'],
            $left['dimensionName'],
        ] <=> [
            $right['currency'],
            $right['dimensionName'],
        ]);

        $currencyRows = array_map(static function (array $row): array {
            $row['employeeCount'] = count($row['employeeIds']);
            unset($row['employeeIds']);

            return $row;
        }, array_values($currencyTotals));

        usort($currencyRows, static fn (array $left, array $right): int => $left['currency'] <=> $right['currency']);

        return [$rows, $currencyRows];
    }
}
