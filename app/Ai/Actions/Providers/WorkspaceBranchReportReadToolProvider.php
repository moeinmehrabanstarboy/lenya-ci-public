<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Workspaces\BuildOrganizationBranchReport;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use App\Support\Workspaces\WorkspacePermission;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WorkspaceBranchReportReadToolProvider implements ExecutableAiToolProvider
{
    private const KEY = 'workspace.branch.reports.read';

    public function __construct(
        private readonly BuildOrganizationBranchReport $reports,
        private readonly CurrentTenant $currentTenant,
        private readonly CurrentWorkspace $currentWorkspace,
        private readonly WorkspacePermission $permissions,
    ) {}

    /** @param array<string, mixed> $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext = []): array
    {
        if ($trustedContext !== [] && ! $this->canSeeBranchReport($trustedContext)) {
            return [];
        }

        return [[
            'key' => self::KEY,
            'version' => '1.0.0',
            'title' => 'گزارش تجمیعی عملکرد شعب',
            'description' => 'Read a bounded operational summary for branches the current user is authorized to report on. Uses the existing organization branch report service, which independently enforces tenant, workspace, organization and branch-manager scope. Financial aggregates appear only when finance.view is granted. No branch contact/address data, staff identities, customer records, transaction rows or internal IDs are returned.',
            'operation' => 'read',
            'permissions' => ['branches.view'],
            'scope' => 'workspace',
            'sensitivity' => 'business_operational',
            'risk' => 'low',
            'requires_approval' => false,
            'timeout_ms' => 20_000,
            'rate_limit_per_minute' => 6,
            'idempotency' => 'not_required',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => [],
                'properties' => [
                    'from' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
                    'to' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
                    'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                ],
            ],
            'output_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => [
                    'workspace_name', 'organization_name', 'from', 'to',
                    'total_branches', 'active_branches', 'inactive_branches', 'active_staff',
                    'sales_count', 'purchase_orders', 'restaurant_orders', 'gaming_sessions',
                    'inventory_movements', 'incoming_transfers', 'outgoing_transfers',
                    'transfers', 'branches', 'branches_returned', 'truncated',
                ],
                'properties' => [
                    'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                    'organization_name' => ['type' => 'string', 'maxLength' => 180],
                    'from' => ['type' => 'string', 'format' => 'date'],
                    'to' => ['type' => 'string', 'format' => 'date'],
                    'total_branches' => ['type' => 'integer', 'minimum' => 0],
                    'active_branches' => ['type' => 'integer', 'minimum' => 0],
                    'inactive_branches' => ['type' => 'integer', 'minimum' => 0],
                    'active_staff' => ['type' => 'integer', 'minimum' => 0],
                    'sales_count' => ['type' => 'integer', 'minimum' => 0],
                    'purchase_orders' => ['type' => 'integer', 'minimum' => 0],
                    'restaurant_orders' => ['type' => 'integer', 'minimum' => 0],
                    'gaming_sessions' => ['type' => 'integer', 'minimum' => 0],
                    'inventory_movements' => ['type' => 'integer', 'minimum' => 0],
                    'incoming_transfers' => ['type' => 'integer', 'minimum' => 0],
                    'outgoing_transfers' => ['type' => 'integer', 'minimum' => 0],
                    'transfers' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['total', 'completed', 'in_progress', 'rejected', 'cancelled'],
                        'properties' => [
                            'total' => ['type' => 'integer', 'minimum' => 0],
                            'completed' => ['type' => 'integer', 'minimum' => 0],
                            'in_progress' => ['type' => 'integer', 'minimum' => 0],
                            'rejected' => ['type' => 'integer', 'minimum' => 0],
                            'cancelled' => ['type' => 'integer', 'minimum' => 0],
                        ],
                    ],
                    'branches' => [
                        'type' => 'array',
                        'maxItems' => 50,
                        'items' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => [
                                'name', 'status', 'active_staff', 'sales_count', 'purchase_orders',
                                'restaurant_orders', 'gaming_sessions', 'inventory_movements',
                                'incoming_transfers', 'outgoing_transfers',
                            ],
                            'properties' => [
                                'name' => ['type' => 'string', 'maxLength' => 180],
                                'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                                'active_staff' => ['type' => 'integer', 'minimum' => 0],
                                'sales_count' => ['type' => 'integer', 'minimum' => 0],
                                'purchase_orders' => ['type' => 'integer', 'minimum' => 0],
                                'restaurant_orders' => ['type' => 'integer', 'minimum' => 0],
                                'gaming_sessions' => ['type' => 'integer', 'minimum' => 0],
                                'inventory_movements' => ['type' => 'integer', 'minimum' => 0],
                                'incoming_transfers' => ['type' => 'integer', 'minimum' => 0],
                                'outgoing_transfers' => ['type' => 'integer', 'minimum' => 0],
                                'sales_by_currency' => [
                                    'type' => 'array',
                                    'maxItems' => 20,
                                    'items' => [
                                        'type' => 'object',
                                        'additionalProperties' => false,
                                        'required' => ['currency', 'count', 'amount'],
                                        'properties' => [
                                            'currency' => ['type' => 'string', 'maxLength' => 3],
                                            'count' => ['type' => 'integer', 'minimum' => 0],
                                            'amount' => ['type' => 'string', 'maxLength' => 40],
                                        ],
                                    ],
                                ],
                                'financial_by_currency' => [
                                    'type' => 'array',
                                    'maxItems' => 20,
                                    'items' => [
                                        'type' => 'object',
                                        'additionalProperties' => false,
                                        'required' => ['currency', 'income', 'expense', 'net'],
                                        'properties' => [
                                            'currency' => ['type' => 'string', 'maxLength' => 3],
                                            'income' => ['type' => 'string', 'maxLength' => 40],
                                            'expense' => ['type' => 'string', 'maxLength' => 40],
                                            'net' => ['type' => 'string', 'maxLength' => 40],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'branches_returned' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 50],
                    'truncated' => ['type' => 'boolean'],
                    'sales_by_currency' => [
                        'type' => 'array',
                        'maxItems' => 20,
                        'items' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['currency', 'count', 'amount'],
                            'properties' => [
                                'currency' => ['type' => 'string', 'maxLength' => 3],
                                'count' => ['type' => 'integer', 'minimum' => 0],
                                'amount' => ['type' => 'string', 'maxLength' => 40],
                            ],
                        ],
                    ],
                    'financial_by_currency' => [
                        'type' => 'array',
                        'maxItems' => 20,
                        'items' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['currency', 'income', 'expense', 'net'],
                            'properties' => [
                                'currency' => ['type' => 'string', 'maxLength' => 3],
                                'income' => ['type' => 'string', 'maxLength' => 40],
                                'expense' => ['type' => 'string', 'maxLength' => 40],
                                'net' => ['type' => 'string', 'maxLength' => 40],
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
        if ($toolKey !== self::KEY) {
            throw new AuthorizationException('The requested branch report tool is unavailable.');
        }

        [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        [$from, $to] = $this->period($arguments);

        $filters = [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'per_page' => 50,
        ];
        if (isset($arguments['status'])) {
            $filters['status'] = $arguments['status'];
        }

        $report = $this->reports->execute($workspace, $actor, $filters);
        $summary = $report['summary'];
        $canViewFinancials = ($report['canViewFinancials'] ?? false) === true;
        $branchesPaginator = $report['branches'];
        $branchItems = [];

        foreach ($branchesPaginator->items() as $branch) {
            $metrics = (array) ($branch->metrics ?? []);
            $item = [
                'name' => mb_substr((string) ($branch->name ?? ''), 0, 180, 'UTF-8'),
                'status' => in_array(($branch->status ?? null), ['active', 'inactive'], true)
                    ? (string) $branch->status
                    : 'inactive',
                'active_staff' => max(0, (int) ($metrics['uniqueStaff'] ?? 0)),
                'sales_count' => max(0, (int) ($metrics['salesCount'] ?? 0)),
                'purchase_orders' => max(0, (int) ($metrics['purchaseOrders'] ?? 0)),
                'restaurant_orders' => max(0, (int) ($metrics['restaurantOrders'] ?? 0)),
                'gaming_sessions' => max(0, (int) ($metrics['gamingSessions'] ?? 0)),
                'inventory_movements' => max(0, (int) ($metrics['inventoryMovements'] ?? 0)),
                'incoming_transfers' => max(0, (int) ($metrics['incomingTransfers'] ?? 0)),
                'outgoing_transfers' => max(0, (int) ($metrics['outgoingTransfers'] ?? 0)),
            ];

            if ($canViewFinancials) {
                $item['sales_by_currency'] = collect($metrics['sales'] ?? [])
                    ->map(static fn (array $row): array => [
                        'currency' => strtoupper(mb_substr((string) ($row['currency'] ?? ''), 0, 3, 'UTF-8')),
                        'count' => max(0, (int) ($row['count'] ?? 0)),
                        'amount' => (string) ($row['amount'] ?? '0'),
                    ])->values()->all();
                $item['financial_by_currency'] = collect($metrics['financial'] ?? [])
                    ->map(static fn (array $row): array => [
                        'currency' => strtoupper(mb_substr((string) ($row['currency'] ?? ''), 0, 3, 'UTF-8')),
                        'income' => (string) ($row['income'] ?? '0'),
                        'expense' => (string) ($row['expense'] ?? '0'),
                        'net' => (string) ($row['net'] ?? '0'),
                    ])->values()->all();
            }

            $branchItems[] = $item;
        }

        $result = [
            'workspace_name' => mb_substr((string) ($report['workspace']['name'] ?? ''), 0, 180, 'UTF-8'),
            'organization_name' => mb_substr((string) ($report['organization']['name'] ?? ''), 0, 180, 'UTF-8'),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'total_branches' => max(0, (int) ($summary['totalBranches'] ?? 0)),
            'active_branches' => max(0, (int) ($summary['activeBranches'] ?? 0)),
            'inactive_branches' => max(0, (int) ($summary['inactiveBranches'] ?? 0)),
            'active_staff' => max(0, (int) ($summary['activeStaff'] ?? 0)),
            'sales_count' => max(0, (int) ($summary['salesCount'] ?? 0)),
            'purchase_orders' => max(0, (int) ($summary['purchaseOrders'] ?? 0)),
            'restaurant_orders' => max(0, (int) ($summary['restaurantOrders'] ?? 0)),
            'gaming_sessions' => max(0, (int) ($summary['gamingSessions'] ?? 0)),
            'inventory_movements' => max(0, (int) ($summary['inventoryMovements'] ?? 0)),
            'incoming_transfers' => max(0, (int) ($summary['incomingTransfers'] ?? 0)),
            'outgoing_transfers' => max(0, (int) ($summary['outgoingTransfers'] ?? 0)),
            'transfers' => [
                'total' => max(0, (int) ($summary['transfers']['total'] ?? 0)),
                'completed' => max(0, (int) ($summary['transfers']['completed'] ?? 0)),
                'in_progress' => max(0, (int) ($summary['transfers']['inProgress'] ?? 0)),
                'rejected' => max(0, (int) ($summary['transfers']['rejected'] ?? 0)),
                'cancelled' => max(0, (int) ($summary['transfers']['cancelled'] ?? 0)),
            ],
            'branches' => $branchItems,
            'branches_returned' => count($branchItems),
            'truncated' => $branchesPaginator->total() > count($branchItems),
        ];

        if ($canViewFinancials) {
            $result['sales_by_currency'] = collect($summary['salesByCurrency'] ?? [])
                ->map(static fn (array $row): array => [
                    'currency' => strtoupper(mb_substr((string) ($row['currency'] ?? ''), 0, 3, 'UTF-8')),
                    'count' => max(0, (int) ($row['count'] ?? 0)),
                    'amount' => (string) ($row['amount'] ?? '0'),
                ])->values()->all();
            $result['financial_by_currency'] = collect($summary['financialByCurrency'] ?? [])
                ->map(static fn (array $row): array => [
                    'currency' => strtoupper(mb_substr((string) ($row['currency'] ?? ''), 0, 3, 'UTF-8')),
                    'income' => (string) ($row['income'] ?? '0'),
                    'expense' => (string) ($row['expense'] ?? '0'),
                    'net' => (string) ($row['net'] ?? '0'),
                ])->values()->all();
        }

        return $result;
    }

    /** @param array<string, mixed> $arguments
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function period(array $arguments): array
    {
        $toRaw = $arguments['to'] ?? now()->toDateString();
        $fromRaw = $arguments['from'] ?? now()->subDays(29)->toDateString();

        $from = $this->strictDate($fromRaw, 'from');
        $to = $this->strictDate($toRaw, 'to');

        if ($from->greaterThan($to)) {
            throw ValidationException::withMessages([
                'to' => 'تاریخ پایان گزارش شعب باید برابر یا بعد از تاریخ شروع باشد.',
            ]);
        }

        if ($from->diffInDays($to) > 92) {
            throw ValidationException::withMessages([
                'to' => 'بازه گزارش شعب نمی‌تواند بیشتر از ۹۳ روز باشد.',
            ]);
        }

        return [$from, $to];
    }

    private function strictDate(mixed $value, string $field): CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw ValidationException::withMessages([
                $field => 'تاریخ باید با قالب YYYY-MM-DD ارسال شود.',
            ]);
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            $date = null;
        }

        if (! $date || $date->format('Y-m-d') !== $value) {
            throw ValidationException::withMessages([
                $field => 'تاریخ گزارش معتبر نیست.',
            ]);
        }

        return $date;
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}|null
     */
    private function workspaceScope(array $trustedContext): ?array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (($trustedContext['conversation_scope'] ?? null) !== 'workspace'
            || ! $actor instanceof User
            || ! $tenant instanceof Tenant
            || ! $workspace instanceof Workspace
            || ! $workspace->isBusiness()
            || $workspace->isArchived()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || $this->currentTenant->id() !== (int) $tenant->getKey()
            || $this->currentWorkspace->id() !== (int) $workspace->getKey()) {
            return null;
        }

        if (! DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->exists()) {
            return null;
        }

        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first();

        if (! $membership) {
            return null;
        }

        return [$actor, $tenant, $workspace, (string) $membership->role];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function workspaceScopeOrFail(array $trustedContext): array
    {
        return $this->workspaceScope($trustedContext)
            ?? throw new AuthorizationException('A trusted active business Workspace is required.');
    }

    /** @param array<string, mixed> $trustedContext */
    private function canSeeBranchReport(array $trustedContext): bool
    {
        $scope = $this->workspaceScope($trustedContext);
        if ($scope === null) {
            return false;
        }

        [$actor, $tenant, $workspace] = $scope;
        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['id']);

        if (! $organization) {
            return false;
        }

        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first();

        if ($membership && $this->permissions->allows((string) $membership->role, 'reports.view', (int) $workspace->getKey())) {
            return true;
        }

        return DB::table('branch_memberships as memberships')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'memberships.branch_id')
                    ->on('branches.tenant_id', '=', 'memberships.tenant_id')
                    ->on('branches.workspace_id', '=', 'memberships.workspace_id');
            })
            ->where('memberships.tenant_id', $tenant->getKey())
            ->where('memberships.workspace_id', $workspace->getKey())
            ->where('memberships.user_id', $actor->getKey())
            ->where('memberships.status', 'active')
            ->whereIn('memberships.role', ['branch_manager', 'organization_manager'])
            ->where('branches.organization_id', $organization->id)
            ->exists();
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function workspaceScopeOrFail(array $trustedContext): array
    {
        return $this->workspaceScope($trustedContext)
            ?? throw new AuthorizationException('A trusted active business Workspace is required.');
    }
}
