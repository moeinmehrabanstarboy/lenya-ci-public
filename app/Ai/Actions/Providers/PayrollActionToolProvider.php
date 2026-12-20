<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Http\Controllers\Workspaces\WorkspacePayrollReportController;
use App\Models\PayrollComponent;
use App\Models\PayrollContract;
use App\Models\PayrollEmployee;
use App\Models\PayrollPeriod;
use App\Models\PayrollRun;
use App\Models\PayrollSlip;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Payroll\PayrollAuthorization;
use App\Services\Payroll\PayrollTimeEntryService;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PayrollActionToolProvider implements ExecutableAiToolProvider
{
    public function __construct(
        private readonly PayrollTimeEntryService $timeEntries,
        private readonly WorkspacePayrollReportController $payrollReportController,
        private readonly PayrollAuthorization $payrollAuthorization,
        private readonly CurrentTenant $tenantContext,
        private readonly CurrentWorkspace $workspaceContext,
    ) {}

    /** @param array<string, mixed> $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext = []): array
    {
        if ($trustedContext !== [] && $this->workspaceScope($trustedContext) === null) {
            return [];
        }

        return [[
            'key' => 'payroll.time_entry.create',
            'version' => '1.0.0',
            'title' => 'ثبت ورودی کارکرد حقوق',
            'description' => 'Submit an attendance, leave, absence or overtime entry in a draft payroll period. Employee, period, date, branch access and calculated-run restrictions are revalidated by PayrollTimeEntryService. This does not approve the entry or calculate payroll.',
            'risk' => 'medium',
            'operation' => 'write',
            'permissions' => ['payroll.manage'],
            'scope' => 'workspace',
            'sensitivity' => 'payroll_sensitive',
            'requires_approval' => true,
            'timeout_ms' => 15_000,
            'rate_limit_per_minute' => 5,
            'idempotency' => 'required',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['period_id', 'employee_id', 'entry_type', 'entry_date', 'minutes'],
                'properties' => [
                    'period_id' => ['type' => 'integer', 'minimum' => 1],
                    'employee_id' => ['type' => 'integer', 'minimum' => 1],
                    'entry_type' => ['type' => 'string', 'enum' => ['attendance', 'leave', 'absence', 'overtime']],
                    'entry_date' => ['type' => 'string', 'format' => 'date'],
                    'minutes' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1440],
                    'leave_type' => ['type' => 'string', 'enum' => ['annual', 'sick', 'unpaid', 'other']],
                    'is_paid' => ['type' => 'boolean'],
                    'note' => ['type' => 'string', 'maxLength' => 2000],
                ],
            ],
            'preview_schema' => $this->previewSchema(),
            'output_schema' => $this->outputSchema(),
        ], [
            'key' => 'workspace.payroll.components.read',
            'version' => '1.0.0',
            'description' => 'Read the active payroll component directory for the authorized workspace and assigned branches. Expose only component code, label, earning/deduction type and branch label. Never return default amounts, employee data, formulas or payroll calculation details.',
            'operation' => 'read',
            'permissions' => ['payroll.view'],
            'scope' => 'workspace',
            'sensitivity' => 'payroll_operational',
            'requires_approval' => false,
            'timeout_ms' => 10_000,
            'rate_limit_per_minute' => 10,
            'idempotency' => 'not_required',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => [],
                'properties' => [],
            ],
            'output_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['total', 'truncated', 'components'],
                'properties' => [
                    'total' => ['type' => 'integer', 'minimum' => 0],
                    'truncated' => ['type' => 'boolean'],
                    'components' => [
                        'type' => 'array',
                        'maxItems' => 100,
                        'items' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['selector_id', 'code', 'name', 'line_type', 'branch_name'],
                            'properties' => [
                                'selector_id' => ['type' => 'integer', 'minimum' => 1],
                                'code' => ['type' => 'string', 'maxLength' => 48],
                                'name' => ['type' => 'string', 'maxLength' => 140],
                                'line_type' => ['type' => 'string', 'enum' => ['earning', 'deduction']],
                                'branch_name' => ['type' => 'string', 'maxLength' => 150],
                            ],
                        ],
                    ],
                ],
            ],
        ], [
            'key' => 'workspace.payroll.periods.read',
            'version' => '1.0.0',
            'title' => 'فهرست دوره‌های حقوق',
            'description' => 'Read a bounded list of workspace payroll periods with their date range, pay frequency, payable date, status, lock timestamp and count of runs visible to the current branch scope. Requires payroll.view. Periods are workspace-level operational metadata; run counts are filtered to assigned branches. Never return compensation values, employee identities or internal database IDs.',
            'operation' => 'read',
            'permissions' => ['payroll.view'],
            'scope' => 'workspace',
            'sensitivity' => 'payroll_operational',
            'requires_approval' => false,
            'timeout_ms' => 10_000,
            'rate_limit_per_minute' => 10,
            'idempotency' => 'not_required',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => [],
                'properties' => [],
            ],
            'output_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['total', 'truncated', 'periods'],
                'properties' => [
                    'total' => ['type' => 'integer', 'minimum' => 0],
                    'truncated' => ['type' => 'boolean'],
                    'periods' => [
                        'type' => 'array',
                        'maxItems' => 100,
                        'items' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => [
                                'period_code', 'title', 'starts_on', 'ends_on',
                                'pay_frequency', 'payable_on', 'status', 'runs_count', 'locked_at',
                            ],
                            'properties' => [
                                'period_code' => ['type' => 'string', 'maxLength' => 40],
                                'title' => ['type' => 'string', 'maxLength' => 120],
                                'starts_on' => ['type' => 'string', 'maxLength' => 10],
                                'ends_on' => ['type' => 'string', 'maxLength' => 10],
                                'pay_frequency' => ['type' => 'string', 'maxLength' => 16],
                                'payable_on' => ['type' => 'string', 'maxLength' => 10],
                                'status' => ['type' => 'string', 'maxLength' => 16],
                                'runs_count' => ['type' => 'integer', 'minimum' => 0],
                                'locked_at' => ['type' => 'string', 'maxLength' => 40],
                            ],
                        ],
                    ],
                ],
            ],
        ], [
            'key' => 'workspace.payroll.runs.read',
            'version' => '1.0.0',
            'title' => 'گزارش اجرای دوره‌های حقوق',
            'description' => 'Read up to 100 recent payroll run summaries in the active Workspace and authorized Payroll branches. Requires payroll.compensation.view. Return currency-separated run totals, employee count, period and branch labels, status and timestamps only. Never return employee identities, calculation hashes, idempotency values, journal IDs, private snapshots or write/approval controls.',
            'operation' => 'read',
            'permissions' => ['payroll.compensation.view'],
            'scope' => 'workspace',
            'sensitivity' => 'payroll_sensitive',
            'requires_approval' => false,
            'timeout_ms' => 12_000,
            'rate_limit_per_minute' => 8,
            'idempotency' => 'not_required',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => [],
                'properties' => [],
            ],
            'output_schema' => $this->payrollRunsOutputSchema(),
        ], [
            'key' => 'workspace.payroll.finalized.report.read',
            'version' => '1.0.0',
            'title' => 'گزارش تجمیعی نهایی حقوق',
            'description' => 'Read the existing finalized Payroll report for issued payslips in locked runs and locked periods. Requires payroll.compensation.view and the exact Payroll branch scope. Reuses the report page’s Decimal-safe aggregation and posted-correction treatment. Return grouped totals per currency, never employee identities, full slip details, correction reasons, internal IDs, calculation snapshots or journal links.',
            'operation' => 'read',
            'permissions' => ['payroll.compensation.view'],
            'scope' => 'workspace',
            'sensitivity' => 'payroll_sensitive',
            'requires_approval' => false,
            'timeout_ms' => 15_000,
            'rate_limit_per_minute' => 6,
            'idempotency' => 'not_required',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['from', 'to'],
                'properties' => [
                    'from' => ['type' => 'string', 'format' => 'date'],
                    'to' => ['type' => 'string', 'format' => 'date'],
                    'group_by' => ['type' => 'string', 'enum' => ['workspace', 'branch', 'cost_center']],
                ],
            ],
            'output_schema' => $this->finalizedPayrollReportOutputSchema(),
        ], [
            'key' => 'workspace.payroll.employees.read',
            'version' => '1.0.0',
            'title' => 'فهرست کارکنان',
            'description' => 'Read a bounded directory of employees in the active Workspace and only the branches authorized by PayrollAuthorization. Return employee code, name, employment status, hire/termination dates and branch/cost-center labels. Never return salary, national identity numbers, contact data or internal database IDs.',
            'operation' => 'read',
            'permissions' => ['payroll.view'],
            'scope' => 'workspace',
            'sensitivity' => 'payroll_operational',
            'requires_approval' => false,
            'timeout_ms' => 10_000,
            'rate_limit_per_minute' => 10,
            'idempotency' => 'not_required',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => [],
                'properties' => [],
            ],
            'output_schema' => $this->employeeDirectoryOutputSchema(),
        ], [
            'key' => 'workspace.payroll.employee.slips.read',
            'version' => '1.0.0',
            'title' => 'فیش‌ها و مبالغ حقوق کارکن',
            'description' => 'Read a bounded list of one employee’s payroll slips by employee_code. Requires payroll.compensation.view and the exact authorized Payroll branch scope. Include original amounts, currency-separated effective totals after posted corrections, bounded payslip lines and aggregate attendance minutes. Never return calculation snapshots, hashes, correction reasons, employee contact/identity data, journal IDs or internal row IDs.',
            'operation' => 'read',
            'permissions' => ['payroll.compensation.view'],
            'scope' => 'workspace',
            'sensitivity' => 'payroll_sensitive',
            'requires_approval' => false,
            'timeout_ms' => 12_000,
            'rate_limit_per_minute' => 8,
            'idempotency' => 'not_required',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['employee_code'],
                'properties' => [
                    'employee_code' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 48],
                ],
            ],
            'output_schema' => $this->employeeSlipsOutputSchema(),
        ], [
            'key' => 'workspace.payroll.employee.details.read',
            'version' => '1.0.0',
            'title' => 'جزئیات کارکن و قراردادها',
            'description' => 'Read one employee and bounded contract history using the exact employee_code returned by workspace.payroll.employees.read. The employee must belong to this Tenant/Workspace and an authorized branch. Base fields require payroll.view; optional compensation requires payroll.compensation.view; optional contact details require payroll.manage. Never return a full national identity number, internal IDs, payroll calculation snapshots or journal links.',
            'operation' => 'read',
            'permissions' => ['payroll.view'],
            'scope' => 'workspace',
            'sensitivity' => 'payroll_sensitive',
            'requires_approval' => false,
            'timeout_ms' => 10_000,
            'rate_limit_per_minute' => 10,
            'idempotency' => 'not_required',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['employee_code'],
                'properties' => [
                    'employee_code' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 48],
                ],
            ],
            'output_schema' => $this->employeeDetailsOutputSchema(),
        ], [
            'key' => 'workspace.payroll.time.entries.read',
            'version' => '1.0.0',
            'title' => 'جزئیات ثبت کارکرد کارکنان',
            'description' => 'Read up to 100 recent payroll time-entry summaries using PayrollTimeEntryService and the reader’s exact payroll branch scope. Requires payroll.view. Return employee code/name, branch label, entry type/date, minutes, leave classification/pay status, entry status and source only. Never return private entry/reviewer notes, internal IDs, contact data or compensation amounts.',
            'operation' => 'read',
            'permissions' => ['payroll.view'],
            'scope' => 'workspace',
            'sensitivity' => 'payroll_operational',
            'requires_approval' => false,
            'timeout_ms' => 15_000,
            'rate_limit_per_minute' => 8,
            'idempotency' => 'not_required',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => [],
                'properties' => [],
            ],
            'output_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['workspace_name', 'sampled_entries', 'truncated', 'entries'],
                'properties' => [
                    'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                    'sampled_entries' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 250],
                    'truncated' => ['type' => 'boolean'],
                    'entries' => [
                        'type' => 'array',
                        'maxItems' => 100,
                        'items' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => [
                                'employee_code', 'employee_name', 'branch_name', 'entry_type',
                                'entry_date', 'minutes', 'leave_type', 'leave_pay_status',
                                'status', 'source', 'reviewed_at',
                            ],
                            'properties' => [
                                'employee_code' => ['type' => 'string', 'maxLength' => 48],
                                'employee_name' => ['type' => 'string', 'maxLength' => 180],
                                'branch_name' => ['type' => 'string', 'maxLength' => 150],
                                'entry_type' => ['type' => 'string', 'enum' => ['attendance', 'leave', 'absence', 'overtime']],
                                'entry_date' => ['type' => 'string', 'maxLength' => 10],
                                'minutes' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1440],
                                'leave_type' => ['type' => 'string', 'maxLength' => 24],
                                'leave_pay_status' => ['type' => 'string', 'enum' => ['paid', 'unpaid', 'not_applicable']],
                                'status' => ['type' => 'string', 'maxLength' => 16],
                                'source' => ['type' => 'string', 'maxLength' => 16],
                                'reviewed_at' => ['type' => 'string', 'maxLength' => 40],
                            ],
                        ],
                    ],
                ],
            ],
        ]];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        if ($toolKey === 'workspace.payroll.time.entries.read') {
            if ($arguments !== []) {
                throw ValidationException::withMessages(['arguments' => 'Payroll time-entry reads do not accept custom filters.']);
            }

            return $this->previewTimeEntries($trustedContext);
        }

        if ($toolKey === 'workspace.payroll.components.read') {
            if ($arguments !== []) {
                throw ValidationException::withMessages(['arguments' => 'Payroll component reads do not accept custom filters.']);
            }

            return $this->previewComponents($trustedContext);
        }

        if ($toolKey === 'workspace.payroll.periods.read') {
            if ($arguments !== []) {
                throw ValidationException::withMessages(['arguments' => 'Payroll period reads do not accept custom filters.']);
            }

            return $this->previewPeriods($trustedContext);
        }

        if ($toolKey === 'workspace.payroll.runs.read') {
            if ($arguments !== []) {
                throw ValidationException::withMessages(['arguments' => 'Payroll run reads do not accept custom filters.']);
            }

            return $this->previewPayrollRuns($trustedContext);
        }

        if ($toolKey === 'workspace.payroll.finalized.report.read') {
            $allowed = ['from', 'to', 'group_by'];
            foreach (array_keys($arguments) as $key) {
                if (! is_string($key) || ! in_array($key, $allowed, true)) {
                    throw ValidationException::withMessages([
                        'arguments' => 'Only start date, end date and report grouping are supported.',
                    ]);
                }
            }

            [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);

            return $this->payrollReportController->assistantData(
                $workspace,
                $actor,
                $arguments,
                $this->tenantContext,
                $this->payrollAuthorization,
            );
        }

        if ($toolKey === 'workspace.payroll.employees.read') {
            if ($arguments !== []) {
                throw ValidationException::withMessages(['arguments' => 'Employee directory reads do not accept custom filters.']);
            }

            return $this->previewEmployeeDirectory($trustedContext);
        }

        if ($toolKey === 'workspace.payroll.employee.details.read') {
            $employeeCode = $arguments['employee_code'] ?? null;
            if (array_keys($arguments) !== ['employee_code']
                || ! is_string($employeeCode)
                || trim($employeeCode) === ''
                || mb_strlen(trim($employeeCode)) > 48) {
                throw ValidationException::withMessages(['employee_code' => 'یک کد پرسنلی معتبر لازم است.']);
            }

            return $this->previewEmployeeDetails(trim($employeeCode), $trustedContext);
        }

        if ($toolKey === 'workspace.payroll.employee.slips.read') {
            $employeeCode = $arguments['employee_code'] ?? null;
            if (array_keys($arguments) !== ['employee_code']
                || ! is_string($employeeCode)
                || trim($employeeCode) === ''
                || mb_strlen(trim($employeeCode)) > 48) {
                throw ValidationException::withMessages(['employee_code' => 'یک کد پرسنلی معتبر لازم است.']);
            }

            return $this->previewEmployeeSlips(trim($employeeCode), $trustedContext);
        }

        if ($toolKey !== 'payroll.time_entry.create') {
            throw new AuthorizationException('The requested payroll action is unavailable.');
        }

        [, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $type = (string) $arguments['entry_type'];
        $date = (string) $arguments['entry_date'];
        $minutes = (int) $arguments['minutes'];
        if (! in_array($type, ['attendance', 'leave', 'absence', 'overtime'], true)
            || $date === '' || $minutes < 1 || $minutes > 1440) {
            throw ValidationException::withMessages(['entry' => 'مشخصات ورودی کارکرد معتبر نیست.']);
        }

        return [
            'operation' => $toolKey,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => 'پرسنل شماره '.(int) $arguments['employee_id'].' — '.$date,
            'summary' => 'ثبت '.$type.' برای دوره حقوق شماره '.(int) $arguments['period_id'].' به مدت '.$minutes.' دقیقه',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        if ($toolKey !== 'payroll.time_entry.create') {
            throw new AuthorizationException('The requested payroll action is unavailable.');
        }

        [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $publicId = $trustedContext['action_public_id'] ?? null;
        if (! is_string($publicId) || preg_match('/^[0-9a-f-]{36}$/i', $publicId) !== 1) {
            throw new AuthorizationException('A trusted action identity is required for payroll execution.');
        }

        $id = $this->timeEntries->create($workspace, $actor, [
            ...$arguments,
            'idempotency_key' => 'ai-action:'.$publicId,
        ]);

        return [
            'record_id' => (int) $id,
            'name' => 'ورودی کارکرد شماره '.(int) $id,
            'kind' => 'time_entry',
            'status' => 'submitted',
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function previewPeriods(array $trustedContext): array
    {
        [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $branchScope = $this->payrollAuthorization->branchScope(
            $workspace,
            $actor,
            'payroll.view',
        );

        $query = PayrollPeriod::query()
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->withCount(['runs' => fn ($runs) => $runs
                ->when($branchScope !== null, fn ($scopedRuns) => $scopedRuns->whereIn('branch_id', $branchScope))]);

        $total = (clone $query)->count();
        $periods = $query
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->limit(101)
            ->get([
                'id', 'tenant_id', 'workspace_id', 'period_code', 'title',
                'starts_on', 'ends_on', 'pay_frequency', 'payable_on', 'status', 'locked_at',
            ])
            ->take(100)
            ->map(static fn (PayrollPeriod $period): array => [
                'period_code' => (string) $period->period_code,
                'title' => mb_substr((string) $period->title, 0, 120, 'UTF-8'),
                'starts_on' => $period->starts_on?->toDateString() ?? '',
                'ends_on' => $period->ends_on?->toDateString() ?? '',
                'pay_frequency' => (string) $period->pay_frequency,
                'payable_on' => $period->payable_on?->toDateString() ?? '',
                'status' => (string) $period->status,
                'runs_count' => (int) $period->runs_count,
                'locked_at' => $period->locked_at?->toIso8601String() ?? '',
            ])
            ->values()
            ->all();

        return [
            'total' => $total,
            'truncated' => $total > count($periods),
            'periods' => $periods,
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function previewPayrollRuns(array $trustedContext): array
    {
        [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $branchScope = $this->payrollAuthorization->branchScope(
            $workspace,
            $actor,
            'payroll.compensation.view',
        );

        $query = PayrollRun::query()
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->when($branchScope !== null, fn ($builder) => $builder->whereIn('branch_id', $branchScope))
            ->with([
                'period' => fn ($periods) => $periods
                    ->where('tenant_id', $workspace->tenant_id)
                    ->where('workspace_id', $workspace->getKey())
                    ->select('id', 'tenant_id', 'workspace_id', 'period_code', 'title'),
                'branch' => fn ($branches) => $branches
                    ->where('tenant_id', $workspace->tenant_id)
                    ->where('workspace_id', $workspace->getKey())
                    ->select('id', 'tenant_id', 'workspace_id', 'name'),
            ]);

        $total = (clone $query)->count();
        $runs = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(101)
            ->get([
                'id', 'tenant_id', 'workspace_id', 'period_id', 'branch_id',
                'status', 'currency', 'employee_count', 'gross_total',
                'deduction_total', 'tax_total', 'employee_insurance_total',
                'employer_insurance_total', 'net_total', 'created_at', 'locked_at',
            ])
            ->take(100)
            ->map(static fn (PayrollRun $run): array => [
                'period_code' => (string) ($run->period?->period_code ?? ''),
                'period_title' => mb_substr((string) ($run->period?->title ?? ''), 0, 120, 'UTF-8'),
                'branch_name' => mb_substr((string) ($run->branch?->name ?? 'همه شعب'), 0, 150, 'UTF-8'),
                'status' => (string) $run->status,
                'currency' => strtoupper((string) $run->currency),
                'employee_count' => (int) $run->employee_count,
                'gross_total' => (string) $run->gross_total,
                'deduction_total' => (string) $run->deduction_total,
                'tax_total' => (string) $run->tax_total,
                'employee_insurance_total' => (string) $run->employee_insurance_total,
                'employer_insurance_total' => (string) $run->employer_insurance_total,
                'net_total' => (string) $run->net_total,
                'created_at' => $run->created_at?->toIso8601String() ?? '',
                'locked_at' => $run->locked_at?->toIso8601String() ?? '',
            ])
            ->values()
            ->all();

        return [
            'total' => $total,
            'truncated' => $total > count($runs),
            'runs' => $runs,
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function previewEmployeeSlips(string $employeeCode, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $branchScope = $this->payrollAuthorization->branchScope(
            $workspace,
            $actor,
            'payroll.compensation.view',
        );

        $employee = PayrollEmployee::query()
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->where('employee_code', $employeeCode)
            ->when($branchScope !== null, fn ($builder) => $builder->whereIn('branch_id', $branchScope))
            ->firstOrFail(['id', 'employee_code']);

        $slipsQuery = PayrollSlip::query()
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->where('employee_id', $employee->getKey())
            ->when($branchScope !== null, fn ($builder) => $builder->whereIn('branch_id', $branchScope))
            ->whereHas('run', fn ($run) => $run->whereIn('status', ['calculated', 'approved', 'posted', 'locked']))
            ->with([
                'run:id,tenant_id,workspace_id,period_id,revision,status',
                'run.period:id,tenant_id,workspace_id,period_code,title,starts_on,ends_on',
                'contract:id,contract_number,job_title',
            ]);

        $total = (clone $slipsQuery)->count();
        $slips = $slipsQuery
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(21)
            ->get([
                'id', 'tenant_id', 'workspace_id', 'run_id', 'employee_id',
                'contract_id', 'branch_id', 'currency', 'gross_amount',
                'deduction_amount', 'tax_amount', 'employee_insurance_amount',
                'employer_insurance_amount', 'net_amount', 'status', 'issued_at', 'created_at',
            ])
            ->take(20);

        $items = $slips->map(function (PayrollSlip $slip) use ($workspace): array {
            $impactRows = DB::table('payroll_run_correction_lines as lines')
                ->join('payroll_run_corrections as corrections', function ($join): void {
                    $join->on('corrections.id', '=', 'lines.correction_id')
                        ->on('corrections.tenant_id', '=', 'lines.tenant_id')
                        ->on('corrections.workspace_id', '=', 'lines.workspace_id');
                })
                ->where('lines.tenant_id', $workspace->tenant_id)
                ->where('lines.workspace_id', $workspace->getKey())
                ->where('lines.original_slip_id', $slip->getKey())
                ->where('corrections.status', 'posted')
                ->select('lines.correction_type')
                ->selectRaw('SUM(lines.amount_delta) AS amount')
                ->groupBy('lines.correction_type')
                ->get()
                ->keyBy('correction_type');

            $impact = static fn (string $type): string => (string) ($impactRows->get($type)->amount ?? '0.0000');
            $earning = $impact('earning');
            $deduction = $impact('deduction');
            $tax = $impact('tax');
            $employeeInsurance = $impact('insurance');
            $employerInsurance = $impact('employer_insurance');

            $effectiveNet = Decimal::add((string) $slip->net_amount, $earning);
            foreach ([$deduction, $tax, $employeeInsurance] as $decrease) {
                $effectiveNet = Decimal::add($effectiveNet, Decimal::multiply($decrease, '-1'));
            }

            $lineQuery = DB::table('payroll_slip_lines')
                ->where('tenant_id', $workspace->tenant_id)
                ->where('workspace_id', $workspace->getKey())
                ->where('slip_id', $slip->getKey());
            $linesTotal = (clone $lineQuery)->count();
            $lines = $lineQuery
                ->orderBy('display_order')
                ->orderBy('id')
                ->limit(51)
                ->get([
                    'component_code', 'line_type', 'description',
                    'quantity', 'unit_rate', 'amount', 'is_employer_cost',
                ])
                ->take(50)
                ->map(static fn (object $line): array => [
                    'component_code' => (string) $line->component_code,
                    'line_type' => (string) $line->line_type,
                    'description' => mb_substr((string) $line->description, 0, 180, 'UTF-8'),
                    'quantity' => (string) $line->quantity,
                    'unit_rate' => (string) $line->unit_rate,
                    'amount' => (string) $line->amount,
                    'is_employer_cost' => (bool) $line->is_employer_cost,
                ])
                ->values()
                ->all();

            $timeSummary = DB::table('payroll_slip_time_summaries')
                ->where('tenant_id', $workspace->tenant_id)
                ->where('workspace_id', $workspace->getKey())
                ->where('slip_id', $slip->getKey())
                ->first([
                    'attendance_minutes', 'attendance_days', 'paid_leave_minutes',
                    'unpaid_leave_minutes', 'overtime_minutes', 'approved_entry_count',
                ]);

            return [
                'period_code' => (string) ($slip->run?->period?->period_code ?? ''),
                'period_title' => mb_substr((string) ($slip->run?->period?->title ?? ''), 0, 120, 'UTF-8'),
                'period_starts_on' => $slip->run?->period?->starts_on?->toDateString() ?? '',
                'period_ends_on' => $slip->run?->period?->ends_on?->toDateString() ?? '',
                'contract_number' => (string) ($slip->contract?->contract_number ?? ''),
                'job_title' => mb_substr((string) ($slip->contract?->job_title ?? ''), 0, 140, 'UTF-8'),
                'revision' => max(0, (int) ($slip->run?->revision ?? 0)),
                'run_status' => (string) ($slip->run?->status ?? ''),
                'slip_status' => (string) $slip->status,
                'currency' => strtoupper((string) $slip->currency),
                'gross_amount' => (string) $slip->gross_amount,
                'deduction_amount' => (string) $slip->deduction_amount,
                'tax_amount' => (string) $slip->tax_amount,
                'employee_insurance_amount' => (string) $slip->employee_insurance_amount,
                'employer_insurance_amount' => (string) $slip->employer_insurance_amount,
                'net_amount' => (string) $slip->net_amount,
                'effective_totals' => [
                    'gross_amount' => Decimal::add((string) $slip->gross_amount, $earning),
                    'deduction_amount' => Decimal::add((string) $slip->deduction_amount, $deduction),
                    'tax_amount' => Decimal::add((string) $slip->tax_amount, $tax),
                    'employee_insurance_amount' => Decimal::add((string) $slip->employee_insurance_amount, $employeeInsurance),
                    'employer_insurance_amount' => Decimal::add((string) $slip->employer_insurance_amount, $employerInsurance),
                    'net_amount' => $effectiveNet,
                ],
                'adjustments' => [
                    'earning' => $earning,
                    'deduction' => $deduction,
                    'tax' => $tax,
                    'employee_insurance' => $employeeInsurance,
                    'employer_insurance' => $employerInsurance,
                ],
                'issued_at' => $slip->issued_at?->toIso8601String() ?? '',
                'lines_total' => $linesTotal,
                'lines_truncated' => $linesTotal > count($lines),
                'lines' => $lines,
                'time_summary' => [
                    'attendance_minutes' => (int) ($timeSummary->attendance_minutes ?? 0),
                    'attendance_days' => (string) ($timeSummary->attendance_days ?? '0'),
                    'paid_leave_minutes' => (int) ($timeSummary->paid_leave_minutes ?? 0),
                    'unpaid_leave_minutes' => (int) ($timeSummary->unpaid_leave_minutes ?? 0),
                    'overtime_minutes' => (int) ($timeSummary->overtime_minutes ?? 0),
                    'approved_entry_count' => (int) ($timeSummary->approved_entry_count ?? 0),
                ],
            ];
        })->values()->all();

        return [
            'employee_code' => (string) $employee->employee_code,
            'total' => $total,
            'truncated' => $total > count($items),
            'slips' => $items,
        ];
    }

    /** @return array<string, mixed> */
    private function employeeSlipsOutputSchema(): array
    {
        $totals = [
            'gross_amount' => ['type' => 'string', 'maxLength' => 40],
            'deduction_amount' => ['type' => 'string', 'maxLength' => 40],
            'tax_amount' => ['type' => 'string', 'maxLength' => 40],
            'employee_insurance_amount' => ['type' => 'string', 'maxLength' => 40],
            'employer_insurance_amount' => ['type' => 'string', 'maxLength' => 40],
            'net_amount' => ['type' => 'string', 'maxLength' => 40],
        ];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['employee_code', 'total', 'truncated', 'slips'],
            'properties' => [
                'employee_code' => ['type' => 'string', 'maxLength' => 48],
                'total' => ['type' => 'integer', 'minimum' => 0],
                'truncated' => ['type' => 'boolean'],
                'slips' => [
                    'type' => 'array',
                    'maxItems' => 20,
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => [
                            'period_code', 'period_title', 'period_starts_on', 'period_ends_on',
                            'contract_number', 'job_title', 'revision', 'run_status', 'slip_status',
                            'currency', 'gross_amount', 'deduction_amount', 'tax_amount',
                            'employee_insurance_amount', 'employer_insurance_amount', 'net_amount',
                            'effective_totals', 'adjustments', 'issued_at', 'lines_total',
                            'lines_truncated', 'lines', 'time_summary',
                        ],
                        'properties' => [
                            'period_code' => ['type' => 'string', 'maxLength' => 40],
                            'period_title' => ['type' => 'string', 'maxLength' => 120],
                            'period_starts_on' => ['type' => 'string', 'maxLength' => 10],
                            'period_ends_on' => ['type' => 'string', 'maxLength' => 10],
                            'contract_number' => ['type' => 'string', 'maxLength' => 64],
                            'job_title' => ['type' => 'string', 'maxLength' => 140],
                            'revision' => ['type' => 'integer', 'minimum' => 0],
                            'run_status' => ['type' => 'string', 'maxLength' => 16],
                            'slip_status' => ['type' => 'string', 'maxLength' => 16],
                            'currency' => ['type' => 'string', 'maxLength' => 3],
                            ...$totals,
                            'effective_totals' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => array_keys($totals),
                                'properties' => $totals,
                            ],
                            'adjustments' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['earning', 'deduction', 'tax', 'employee_insurance', 'employer_insurance'],
                                'properties' => [
                                    'earning' => ['type' => 'string', 'maxLength' => 40],
                                    'deduction' => ['type' => 'string', 'maxLength' => 40],
                                    'tax' => ['type' => 'string', 'maxLength' => 40],
                                    'employee_insurance' => ['type' => 'string', 'maxLength' => 40],
                                    'employer_insurance' => ['type' => 'string', 'maxLength' => 40],
                                ],
                            ],
                            'issued_at' => ['type' => 'string', 'maxLength' => 40],
                            'lines_total' => ['type' => 'integer', 'minimum' => 0],
                            'lines_truncated' => ['type' => 'boolean'],
                            'lines' => [
                                'type' => 'array',
                                'maxItems' => 50,
                                'items' => [
                                    'type' => 'object',
                                    'additionalProperties' => false,
                                    'required' => ['component_code', 'line_type', 'description', 'quantity', 'unit_rate', 'amount', 'is_employer_cost'],
                                    'properties' => [
                                        'component_code' => ['type' => 'string', 'maxLength' => 48],
                                        'line_type' => ['type' => 'string', 'maxLength' => 24],
                                        'description' => ['type' => 'string', 'maxLength' => 180],
                                        'quantity' => ['type' => 'string', 'maxLength' => 40],
                                        'unit_rate' => ['type' => 'string', 'maxLength' => 40],
                                        'amount' => ['type' => 'string', 'maxLength' => 40],
                                        'is_employer_cost' => ['type' => 'boolean'],
                                    ],
                                ],
                            ],
                            'time_summary' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => [
                                    'attendance_minutes', 'attendance_days', 'paid_leave_minutes',
                                    'unpaid_leave_minutes', 'overtime_minutes', 'approved_entry_count',
                                ],
                                'properties' => [
                                    'attendance_minutes' => ['type' => 'integer', 'minimum' => 0],
                                    'attendance_days' => ['type' => 'string', 'maxLength' => 40],
                                    'paid_leave_minutes' => ['type' => 'integer', 'minimum' => 0],
                                    'unpaid_leave_minutes' => ['type' => 'integer', 'minimum' => 0],
                                    'overtime_minutes' => ['type' => 'integer', 'minimum' => 0],
                                    'approved_entry_count' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function previewEmployeeDirectory(array $trustedContext): array
    {
        [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $branchScope = $this->payrollAuthorization->branchScope(
            $workspace,
            $actor,
            'payroll.view',
        );

        $query = PayrollEmployee::query()
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->when($branchScope !== null, fn ($builder) => $builder->whereIn('branch_id', $branchScope));

        $total = (clone $query)->count();
        $employees = $query
            ->with(['branch:id,name', 'costCenter:id,name'])
            ->orderBy('employee_code')
            ->limit(101)
            ->get([
                'id', 'tenant_id', 'workspace_id', 'branch_id', 'cost_center_id',
                'employee_code', 'full_name', 'hired_at', 'terminated_at', 'employment_status',
            ])
            ->take(100)
            ->map(static fn (PayrollEmployee $employee): array => [
                'employee_code' => (string) $employee->employee_code,
                'name' => mb_substr((string) $employee->full_name, 0, 180, 'UTF-8'),
                'employment_status' => (string) $employee->employment_status,
                'hired_at' => $employee->hired_at?->toDateString() ?? '',
                'terminated_at' => $employee->terminated_at?->toDateString() ?? '',
                'branch_name' => mb_substr((string) ($employee->branch?->name ?? 'بدون شعبه'), 0, 150, 'UTF-8'),
                'cost_center_name' => mb_substr((string) ($employee->costCenter?->name ?? ''), 0, 150, 'UTF-8'),
            ])
            ->values()
            ->all();

        return [
            'total' => $total,
            'truncated' => $total > count($employees),
            'employees' => $employees,
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function previewEmployeeDetails(string $employeeCode, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $branchScope = $this->payrollAuthorization->branchScope(
            $workspace,
            $actor,
            'payroll.view',
        );

        $employee = PayrollEmployee::query()
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->where('employee_code', $employeeCode)
            ->when($branchScope !== null, fn ($builder) => $builder->whereIn('branch_id', $branchScope))
            ->with(['branch:id,name', 'costCenter:id,name'])
            ->firstOrFail([
                'id', 'tenant_id', 'workspace_id', 'branch_id', 'cost_center_id',
                'employee_code', 'full_name', 'hired_at', 'terminated_at', 'employment_status',
            ]);

        $contractsQuery = PayrollContract::query()
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->where('employee_id', $employee->getKey())
            ->when($branchScope !== null, fn ($builder) => $builder->whereIn('branch_id', $branchScope));

        $contractsTotal = (clone $contractsQuery)->count();
        $contracts = $contractsQuery
            ->with('branch:id,name')
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->limit(41)
            ->get([
                'id', 'tenant_id', 'workspace_id', 'employee_id', 'branch_id',
                'contract_number', 'employment_type', 'job_title', 'department_name',
                'starts_on', 'ends_on', 'status',
            ])
            ->take(40)
            ->map(static fn (PayrollContract $contract): array => [
                'contract_number' => (string) $contract->contract_number,
                'employment_type' => (string) $contract->employment_type,
                'job_title' => mb_substr((string) $contract->job_title, 0, 140, 'UTF-8'),
                'department_name' => mb_substr((string) ($contract->department_name ?? ''), 0, 140, 'UTF-8'),
                'starts_on' => $contract->starts_on?->toDateString() ?? '',
                'ends_on' => $contract->ends_on?->toDateString() ?? '',
                'status' => (string) $contract->status,
                'branch_name' => mb_substr((string) ($contract->branch?->name ?? 'بدون شعبه'), 0, 150, 'UTF-8'),
            ])
            ->values()
            ->all();

        $result = [
            'employee' => [
                'employee_code' => (string) $employee->employee_code,
                'name' => mb_substr((string) $employee->full_name, 0, 180, 'UTF-8'),
                'employment_status' => (string) $employee->employment_status,
                'hired_at' => $employee->hired_at?->toDateString() ?? '',
                'terminated_at' => $employee->terminated_at?->toDateString() ?? '',
                'branch_name' => mb_substr((string) ($employee->branch?->name ?? 'بدون شعبه'), 0, 150, 'UTF-8'),
                'cost_center_name' => mb_substr((string) ($employee->costCenter?->name ?? ''), 0, 150, 'UTF-8'),
            ],
            'contracts_total' => $contractsTotal,
            'contracts_truncated' => $contractsTotal > count($contracts),
            'contracts' => $contracts,
        ];

        // Compensation is an independent permission and branch scope. Do not
        // infer it from payroll.view or from the ability to manage employee data.
        try {
            $compensationScope = $this->payrollAuthorization->branchScope(
                $workspace,
                $actor,
                'payroll.compensation.view',
            );
            $employeeBranchId = $employee->branch_id === null ? null : (int) $employee->branch_id;
            if ($compensationScope === null
                || ($employeeBranchId !== null && in_array($employeeBranchId, $compensationScope, true))) {
                $compensationQuery = PayrollContract::query()
                    ->where('tenant_id', $workspace->tenant_id)
                    ->where('workspace_id', $workspace->getKey())
                    ->where('employee_id', $employee->getKey())
                    ->when($compensationScope !== null, fn ($builder) => $builder->whereIn('branch_id', $compensationScope));

                $result['compensation'] = [
                    'contracts' => $compensationQuery
                        ->orderByDesc('starts_on')
                        ->orderByDesc('id')
                        ->limit(40)
                        ->get(['contract_number', 'pay_frequency', 'base_salary', 'currency', 'weekly_working_hours'])
                        ->map(static fn (PayrollContract $contract): array => [
                            'contract_number' => (string) $contract->contract_number,
                            'pay_frequency' => (string) $contract->pay_frequency,
                            'base_salary' => (string) $contract->base_salary,
                            'currency' => strtoupper((string) $contract->currency),
                            'weekly_working_hours' => $contract->weekly_working_hours === null
                                ? ''
                                : (string) $contract->weekly_working_hours,
                        ])
                        ->values()
                        ->all(),
                ];
            }
        } catch (AuthorizationException) {
            // Compensation remains absent without payroll.compensation.view.
        }

        // Personal contact details require payroll.manage and the exact same
        // branch scope; the full national identity number is never returned.
        try {
            $personalScope = $this->payrollAuthorization->branchScope(
                $workspace,
                $actor,
                'payroll.manage',
            );
            $employeeBranchId = $employee->branch_id === null ? null : (int) $employee->branch_id;
            if ($personalScope === null
                || ($employeeBranchId !== null && in_array($employeeBranchId, $personalScope, true))) {
                $personal = PayrollEmployee::query()
                    ->where('tenant_id', $workspace->tenant_id)
                    ->where('workspace_id', $workspace->getKey())
                    ->whereKey($employee->getKey())
                    ->first(['id', 'national_id', 'mobile_phone', 'work_email', 'birth_date']);

                $result['personal'] = [
                    'has_national_id' => filled($personal?->national_id),
                    'mobile_phone' => mb_substr((string) ($personal?->mobile_phone ?? ''), 0, 64, 'UTF-8'),
                    'work_email' => mb_substr((string) ($personal?->work_email ?? ''), 0, 180, 'UTF-8'),
                    'birth_date' => $personal?->birth_date?->toDateString() ?? '',
                ];
            }
        } catch (AuthorizationException) {
            // Contact details remain absent without payroll.manage.
        }

        return $result;
    }

    /** @return array<string, mixed> */
    private function payrollRunsOutputSchema(): array
    {
        $totals = [
            'gross_total' => ['type' => 'string', 'maxLength' => 40],
            'deduction_total' => ['type' => 'string', 'maxLength' => 40],
            'tax_total' => ['type' => 'string', 'maxLength' => 40],
            'employee_insurance_total' => ['type' => 'string', 'maxLength' => 40],
            'employer_insurance_total' => ['type' => 'string', 'maxLength' => 40],
            'net_total' => ['type' => 'string', 'maxLength' => 40],
        ];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => [
                'total', 'truncated', 'runs',
            ],
            'properties' => [
                'total' => ['type' => 'integer', 'minimum' => 0],
                'truncated' => ['type' => 'boolean'],
                'runs' => [
                    'type' => 'array',
                    'maxItems' => 100,
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => [
                            'period_code', 'period_title', 'branch_name', 'status', 'currency',
                            'employee_count', ...array_keys($totals), 'created_at', 'locked_at',
                        ],
                        'properties' => [
                            'period_code' => ['type' => 'string', 'maxLength' => 40],
                            'period_title' => ['type' => 'string', 'maxLength' => 120],
                            'branch_name' => ['type' => 'string', 'maxLength' => 150],
                            'status' => ['type' => 'string', 'maxLength' => 20],
                            'currency' => ['type' => 'string', 'maxLength' => 3],
                            'employee_count' => ['type' => 'integer', 'minimum' => 0],
                            ...$totals,
                            'created_at' => ['type' => 'string', 'maxLength' => 40],
                            'locked_at' => ['type' => 'string', 'maxLength' => 40],
                        ],
                    ],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function finalizedPayrollReportOutputSchema(): array
    {
        $totals = [
            'currency' => ['type' => 'string', 'maxLength' => 3],
            'slip_count' => ['type' => 'integer', 'minimum' => 0],
            'employee_count' => ['type' => 'integer', 'minimum' => 0],
            'gross_total' => ['type' => 'string', 'maxLength' => 40],
            'deduction_total' => ['type' => 'string', 'maxLength' => 40],
            'tax_total' => ['type' => 'string', 'maxLength' => 40],
            'employee_insurance_total' => ['type' => 'string', 'maxLength' => 40],
            'employer_insurance_total' => ['type' => 'string', 'maxLength' => 40],
            'net_total' => ['type' => 'string', 'maxLength' => 40],
        ];

        $row = [
            'dimension_type' => ['type' => 'string', 'enum' => ['workspace', 'branch', 'cost_center']],
            'dimension_name' => ['type' => 'string', 'maxLength' => 150],
            ...$totals,
        ];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => [
                'from', 'to', 'group_by', 'rows_total', 'rows_truncated', 'rows',
                'currency_totals_total', 'currency_totals_truncated', 'currency_totals',
                'finalized_only', 'posted_corrections_included',
            ],
            'properties' => [
                'from' => ['type' => 'string', 'maxLength' => 10],
                'to' => ['type' => 'string', 'maxLength' => 10],
                'group_by' => ['type' => 'string', 'enum' => ['workspace', 'branch', 'cost_center']],
                'rows_total' => ['type' => 'integer', 'minimum' => 0],
                'rows_truncated' => ['type' => 'boolean'],
                'rows' => [
                    'type' => 'array',
                    'maxItems' => 100,
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => array_merge(['dimension_type', 'dimension_name'], array_keys($totals)),
                        'properties' => $row,
                    ],
                ],
                'currency_totals_total' => ['type' => 'integer', 'minimum' => 0],
                'currency_totals_truncated' => ['type' => 'boolean'],
                'currency_totals' => [
                    'type' => 'array',
                    'maxItems' => 20,
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => array_keys($totals),
                        'properties' => $totals,
                    ],
                ],
                'finalized_only' => ['type' => 'boolean', 'enum' => [true]],
                'posted_corrections_included' => ['type' => 'boolean', 'enum' => [true]],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function employeeDirectoryOutputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['total', 'truncated', 'employees'],
            'properties' => [
                'total' => ['type' => 'integer', 'minimum' => 0],
                'truncated' => ['type' => 'boolean'],
                'employees' => [
                    'type' => 'array',
                    'maxItems' => 100,
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => [
                            'employee_code', 'name', 'employment_status', 'hired_at',
                            'terminated_at', 'branch_name', 'cost_center_name',
                        ],
                        'properties' => [
                            'employee_code' => ['type' => 'string', 'maxLength' => 48],
                            'name' => ['type' => 'string', 'maxLength' => 180],
                            'employment_status' => ['type' => 'string', 'maxLength' => 20],
                            'hired_at' => ['type' => 'string', 'maxLength' => 10],
                            'terminated_at' => ['type' => 'string', 'maxLength' => 10],
                            'branch_name' => ['type' => 'string', 'maxLength' => 150],
                            'cost_center_name' => ['type' => 'string', 'maxLength' => 150],
                        ],
                    ],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function employeeDetailsOutputSchema(): array
    {
        $contractProperties = [
            'contract_number' => ['type' => 'string', 'maxLength' => 64],
            'employment_type' => ['type' => 'string', 'maxLength' => 24],
            'job_title' => ['type' => 'string', 'maxLength' => 140],
            'department_name' => ['type' => 'string', 'maxLength' => 140],
            'starts_on' => ['type' => 'string', 'maxLength' => 10],
            'ends_on' => ['type' => 'string', 'maxLength' => 10],
            'status' => ['type' => 'string', 'maxLength' => 20],
            'branch_name' => ['type' => 'string', 'maxLength' => 150],
        ];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['employee', 'contracts_total', 'contracts_truncated', 'contracts'],
            'properties' => [
                'employee' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [
                        'employee_code', 'name', 'employment_status', 'hired_at',
                        'terminated_at', 'branch_name', 'cost_center_name',
                    ],
                    'properties' => [
                        'employee_code' => ['type' => 'string', 'maxLength' => 48],
                        'name' => ['type' => 'string', 'maxLength' => 180],
                        'employment_status' => ['type' => 'string', 'maxLength' => 20],
                        'hired_at' => ['type' => 'string', 'maxLength' => 10],
                        'terminated_at' => ['type' => 'string', 'maxLength' => 10],
                        'branch_name' => ['type' => 'string', 'maxLength' => 150],
                        'cost_center_name' => ['type' => 'string', 'maxLength' => 150],
                    ],
                ],
                'contracts_total' => ['type' => 'integer', 'minimum' => 0],
                'contracts_truncated' => ['type' => 'boolean'],
                'contracts' => [
                    'type' => 'array',
                    'maxItems' => 40,
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => array_keys($contractProperties),
                        'properties' => $contractProperties,
                    ],
                ],
                'compensation' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['contracts'],
                    'properties' => [
                        'contracts' => [
                            'type' => 'array',
                            'maxItems' => 40,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['contract_number', 'pay_frequency', 'base_salary', 'currency', 'weekly_working_hours'],
                                'properties' => [
                                    'contract_number' => ['type' => 'string', 'maxLength' => 64],
                                    'pay_frequency' => ['type' => 'string', 'maxLength' => 16],
                                    'base_salary' => ['type' => 'string', 'maxLength' => 40],
                                    'currency' => ['type' => 'string', 'maxLength' => 3],
                                    'weekly_working_hours' => ['type' => 'string', 'maxLength' => 40],
                                ],
                            ],
                        ],
                    ],
                ],
                'personal' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['has_national_id', 'mobile_phone', 'work_email', 'birth_date'],
                    'properties' => [
                        'has_national_id' => ['type' => 'boolean'],
                        'mobile_phone' => ['type' => 'string', 'maxLength' => 64],
                        'work_email' => ['type' => 'string', 'maxLength' => 180],
                        'birth_date' => ['type' => 'string', 'maxLength' => 10],
                    ],
                ],
            ],
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function previewComponents(array $trustedContext): array
    {
        [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $branchScope = $this->payrollAuthorization->branchScope(
            $workspace,
            $actor,
            'payroll.view',
        );

        $query = PayrollComponent::query()
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->where('is_active', true)
            ->when($branchScope !== null, fn ($builder) => $builder->where(function ($scope) use ($branchScope): void {
                $scope->whereNull('branch_id')->orWhereIn('branch_id', $branchScope);
            }));

        $total = (clone $query)->count();
        $components = $query
            ->with('branch:id,name')
            ->orderBy('display_order')
            ->orderBy('name')
            ->limit(101)
            ->get(['id', 'tenant_id', 'workspace_id', 'branch_id', 'code', 'name', 'line_type'])
            ->take(100)
            ->map(static fn (PayrollComponent $component): array => [
                'selector_id' => (int) $component->getKey(),
                'code' => (string) $component->code,
                'name' => mb_substr((string) $component->name, 0, 140, 'UTF-8'),
                'line_type' => (string) $component->line_type,
                'branch_name' => mb_substr((string) ($component->branch?->name ?? 'همه شعب'), 0, 150, 'UTF-8'),
            ])
            ->values()
            ->all();

        return [
            'total' => $total,
            'truncated' => $total > count($components),
            'components' => $components,
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function previewTimeEntries(array $trustedContext): array
    {
        [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $data = $this->timeEntries->pageData($workspace, $actor);
        $sourceEntries = array_values(is_array($data['entries'] ?? null) ? $data['entries'] : []);
        $sample = array_slice($sourceEntries, 0, 100);

        $entries = array_map(static function (array $entry): array {
            $paid = $entry['isPaid'] ?? null;

            return [
                'employee_code' => mb_substr(trim((string) ($entry['employeeCode'] ?? '')), 0, 48, 'UTF-8'),
                'employee_name' => mb_substr(trim((string) ($entry['employeeName'] ?? '')), 0, 180, 'UTF-8'),
                'branch_name' => mb_substr(trim((string) ($entry['branchName'] ?? '')), 0, 150, 'UTF-8'),
                'entry_type' => (string) ($entry['type'] ?? 'attendance'),
                'entry_date' => mb_substr((string) ($entry['date'] ?? ''), 0, 10, 'UTF-8'),
                'minutes' => max(1, min(1440, (int) ($entry['minutes'] ?? 1))),
                'leave_type' => mb_substr(trim((string) ($entry['leaveType'] ?? '')), 0, 24, 'UTF-8'),
                'leave_pay_status' => $paid === null ? 'not_applicable' : ($paid ? 'paid' : 'unpaid'),
                'status' => mb_substr(trim((string) ($entry['status'] ?? '')), 0, 16, 'UTF-8'),
                'source' => mb_substr(trim((string) ($entry['source'] ?? '')), 0, 16, 'UTF-8'),
                'reviewed_at' => mb_substr(trim((string) ($entry['reviewedAt'] ?? '')), 0, 40, 'UTF-8'),
            ];
        }, $sample);

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'sampled_entries' => count($sourceEntries),
            'truncated' => count($sourceEntries) > count($entries) || count($sourceEntries) >= 250,
            'entries' => $entries,
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}|null
     */
    private function workspaceScope(array $trustedContext): ?array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (
            ($trustedContext['conversation_scope'] ?? null) !== 'workspace'
            || ! $actor instanceof User
            || ! $tenant instanceof Tenant
            || ! $workspace instanceof Workspace
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || $this->tenantContext->id() !== (int) $tenant->getKey()
            || $this->workspaceContext->id() !== (int) $workspace->getKey()
            || ! $workspace->isBusiness()
            || $workspace->isArchived()
        ) {
            return null;
        }

        return [$actor, $tenant, $workspace];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function workspaceScopeOrFail(array $trustedContext): array
    {
        return $this->workspaceScope($trustedContext)
            ?? throw new AuthorizationException('A trusted active business workspace is required.');
    }

    /** @return array<string, mixed> */
    private function previewSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['operation', 'workspace_name', 'subject_name', 'summary'],
            'properties' => [
                'operation' => ['type' => 'string', 'maxLength' => 100],
                'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                'subject_name' => ['type' => 'string', 'maxLength' => 180],
                'summary' => ['type' => 'string', 'maxLength' => 400],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function outputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['record_id', 'name', 'kind', 'status'],
            'properties' => [
                'record_id' => ['type' => 'integer', 'minimum' => 1],
                'name' => ['type' => 'string', 'maxLength' => 180],
                'kind' => ['type' => 'string', 'enum' => ['time_entry']],
                'status' => ['type' => 'string', 'enum' => ['submitted']],
            ],
        ];
    }
}
