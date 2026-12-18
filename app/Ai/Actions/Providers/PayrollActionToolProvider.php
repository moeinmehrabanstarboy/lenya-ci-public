<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Models\PayrollComponent;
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
