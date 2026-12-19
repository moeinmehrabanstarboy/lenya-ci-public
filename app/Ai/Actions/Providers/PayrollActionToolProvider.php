<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Models\PayrollComponent;
use App\Models\PayrollContract;
use App\Models\PayrollEmployee;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Payroll\PayrollAuthorization;
use App\Services\Payroll\PayrollTimeEntryService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

final class PayrollActionToolProvider implements ExecutableAiToolProvider
{
    public function __construct(
        private readonly PayrollTimeEntryService $timeEntries,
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
        ]];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        if ($toolKey === 'workspace.payroll.components.read') {
            if ($arguments !== []) {
                throw ValidationException::withMessages(['arguments' => 'Payroll component reads do not accept custom filters.']);
            }

            return $this->previewComponents($trustedContext);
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
            'summary' => 'ثبت '. $type .' برای دوره حقوق شماره '.(int) $arguments['period_id'].' به مدت '.$minutes.' دقیقه',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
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
     *  @return array<string, mixed>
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
