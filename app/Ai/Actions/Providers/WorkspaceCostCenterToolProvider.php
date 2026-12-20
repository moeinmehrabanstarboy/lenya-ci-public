<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Models\Branch;
use App\Models\CostCenter;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\CreateCostCenter;
use App\Services\Financial\ListWorkspaceCostCenters;
use App\Services\Financial\SetFinancialReferenceStatus;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

final class WorkspaceCostCenterToolProvider implements ExecutableAiToolProvider
{
    private const READ_KEY = 'finance.cost_centers.read';
    private const CREATE_KEY = 'finance.cost_center.create';
    private const UPDATE_KEY = 'finance.cost_center.update';
    private const STATUS_KEY = 'finance.cost_center.status.set';

    public function __construct(
        private readonly ListWorkspaceCostCenters $costCenters,
        private readonly CreateCostCenter $createCostCenter,
        private readonly SetFinancialReferenceStatus $referenceStatus,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly CurrentTenant $currentTenant,
        private readonly CurrentWorkspace $currentWorkspace,
    ) {}

    /** @param array<string, mixed> $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext = []): array
    {
        if ($trustedContext !== [] && $this->workspaceScope($trustedContext) === null) {
            return [];
        }

        return [
            [
                'key' => self::READ_KEY,
                'version' => '1.0.0',
                'title' => 'فهرست مراکز هزینه',
                'description' => 'Read up to 50 cost centers visible to the active financial user. Shared Workspace centers and branch centers assigned to the user are included. Selector and revision values are model-only follow-up arguments and must never be shown. Requires finance.view.',
                'operation' => 'read',
                'permissions' => ['finance.view'],
                'scope' => 'workspace',
                'sensitivity' => 'financial_read',
                'risk' => 'low',
                'requires_approval' => false,
                'timeout_ms' => 10_000,
                'rate_limit_per_minute' => 8,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [
                        'search' => ['type' => 'string', 'maxLength' => 100],
                        'is_active' => ['type' => 'boolean'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'total', 'returned', 'truncated', 'cost_centers'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'returned' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 50],
                        'truncated' => ['type' => 'boolean'],
                        'cost_centers' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['selector_id', 'code', 'name', 'branch_name', 'is_active', 'expected_revision'],
                                'properties' => [
                                    'selector_id' => ['type' => 'integer', 'minimum' => 1],
                                    'code' => ['type' => 'string', 'maxLength' => 64],
                                    'name' => ['type' => 'string', 'maxLength' => 160],
                                    'branch_name' => ['type' => 'string', 'maxLength' => 160],
                                    'is_active' => ['type' => 'boolean'],
                                    'expected_revision' => ['type' => 'string', 'pattern' => '/^[a-f0-9]{64}$/', 'maxLength' => 64],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            $this->writeDefinition(
                self::CREATE_KEY,
                'ایجاد مرکز هزینه',
                'Create a branch-scoped or shared cost center after explicit approval. The existing CreateCostCenter service rechecks finance.manage, active Tenant/Workspace membership, plan entitlement, branch access and audit. No caller-supplied code is accepted.',
                [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'branch_id' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
                ['type' => 'string', 'maxLength' => 160],
            ),
            $this->updateDefinition(),
            $this->statusDefinition(),
        ];
    }

    /** @param array<string, mixed> $inputSchema
     * @param array<string, mixed> $subjectSchema
     * @return array<string, mixed>
     */
    private function writeDefinition(
        string $key,
        string $title,
        string $description,
        array $inputSchema,
        array $subjectSchema,
    ): array {
        return [
            'key' => $key,
            'version' => '1.0.0',
            'title' => $title,
            'description' => $description,
            'risk' => 'medium',
            'operation' => 'write',
            'permissions' => ['finance.manage'],
            'scope' => 'workspace',
            'sensitivity' => 'financial',
            'requires_approval' => true,
            'timeout_ms' => 15_000,
            'rate_limit_per_minute' => 5,
            'idempotency' => 'required',
            'input_schema' => $inputSchema,
            'preview_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['operation', 'workspace_name', 'subject_name', 'summary'],
                'properties' => [
                    'operation' => ['type' => 'string', 'maxLength' => 100],
                    'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                    'subject_name' => $subjectSchema,
                    'summary' => ['type' => 'string', 'maxLength' => 400],
                ],
            ],
            'output_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['name', 'code', 'is_active', 'status'],
                'properties' => [
                    'name' => ['type' => 'string', 'maxLength' => 160],
                    'code' => ['type' => 'string', 'maxLength' => 64],
                    'branch_name' => ['type' => 'string', 'maxLength' => 160],
                    'is_active' => ['type' => 'boolean'],
                    'status' => ['type' => 'string', 'enum' => ['created', 'updated', 'activated', 'deactivated']],
                ],
            ],
        ];
    }


    /** @return array<string, mixed> */
    private function updateDefinition(): array
    {
        return $this->writeDefinition(
            self::UPDATE_KEY,
            'تغییر نام مرکز هزینه',
            'Rename one cost center in the authenticated active business Workspace after explicit approval. Requires the exact selector and content-bound revision from finance.cost_centers.read. The domain service rechecks finance.manage, branch assignment and the current revision under row lock and records an audit event. This action changes only the display name; it never changes the cost-center code, branch, balances, transactions or ledger entries.',
            [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['cost_center_id', 'expected_revision', 'name'],
                'properties' => [
                    'cost_center_id' => ['type' => 'integer', 'minimum' => 1],
                    'expected_revision' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}
    {
        return $this->writeDefinition(
            self::STATUS_KEY,
            'تغییر وضعیت مرکز هزینه',
            'Activate or deactivate one authorized cost center after explicit approval. The action requires its exact selector and revision from finance.cost_centers.read; branch access and the current revision are checked again by the domain service. No delete operation is exposed.',
            [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['cost_center_id', 'expected_revision', 'is_active'],
                'properties' => [
                    'cost_center_id' => ['type' => 'integer', 'minimum' => 1],
                    'expected_revision' => ['type' => 'string', 'pattern' => '/^[a-f0-9]{64}$/', 'maxLength' => 64],
                    'is_active' => ['type' => 'boolean'],
                ],
            ],
            ['type' => 'string', 'maxLength' => 160],
        );
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->workspaceScopeOrFail($trustedContext);

        if ($toolKey === self::READ_KEY) {
            return $this->costCenters->execute($workspace, $actor, $arguments);
        }

        $this->authorization->assertCanManage($workspace, $tenant, $actor, true);

        if ($toolKey === self::CREATE_KEY) {
            $branchId = isset($arguments['branch_id']) ? (int) $arguments['branch_id'] : null;
            $this->authorization->assertCanAccessBranch($workspace, $tenant, $actor, $branchId);

            $branchName = 'مرکز مشترک';
            if ($branchId !== null) {
                $branch = Branch::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('status', 'active')
                    ->whereKey($branchId)
                    ->first();

                if (! $branch) {
                    throw ValidationException::withMessages([
                        'branch_id' => 'شعبه فعال و متعلق به این فضای کاری انتخاب کنید.',
                    ]);
                }

                $branchName = (string) $branch->name;
            }

            return [
                'operation' => self::CREATE_KEY,
                'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
                'subject_name' => mb_substr(trim((string) $arguments['name']), 0, 160, 'UTF-8'),
                'summary' => mb_substr(
                    'ایجاد مرکز هزینه «'.trim((string) $arguments['name']).'» در محدوده '.$branchName.'؛ کد به‌صورت خودکار تولید می‌شود.',
                    0,
                    400,
                    'UTF-8',
                ),
            ];
        }


        if ($toolKey === self::UPDATE_KEY) {
            $center = CostCenter::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey((int) $arguments['cost_center_id'])
                ->firstOrFail();

            $this->authorization->assertCanAccessBranch(
                $workspace,
                $tenant,
                $actor,
                $center->branch_id === null ? null : (int) $center->branch_id,
            );

            $revision = SetFinancialReferenceStatus::costCenterRevisionFingerprint($center);
            if (! hash_equals($revision, (string) $arguments['expected_revision'])) {
                throw ValidationException::withMessages([
                    'expected_revision' => 'اطلاعات مرکز هزینه تغییر کرده است؛ فهرست را دوباره بخوانید.',
                ]);
            }

            $name = trim((string) $arguments['name']);
            if ($name === '' || mb_strlen($name, 'UTF-8') > 120) {
                throw ValidationException::withMessages([
                    'name' => 'نام مرکز هزینه باید بین ۱ تا ۱۲۰ نویسه باشد.',
                ]);
            }

            $branchName = $center->branch?->name ?? 'مرکز مشترک';

            return [
                'operation' => self::UPDATE_KEY,
                'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
                'subject_name' => mb_substr($name, 0, 160, 'UTF-8'),
                'summary' => mb_substr(
                    'تغییر نام مرکز هزینه «'.$center->name.'» به «'.$name.'» در '.$branchName.'؛ کد، شعبه و اطلاعات مالی تغییر نمی‌کنند.',
                    0,
                    400,
                    'UTF-8',
                ),
            ];
        }


        if ($toolKey === self::UPDATE_KEY) {
            $tenant = $trustedContext['tenant'];
            $center = CostCenter::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey((int) $arguments['cost_center_id'])
                ->firstOrFail();

            $updated = $this->referenceStatus->renameCostCenter(
                $workspace,
                $center,
                $actor,
                (string) $arguments['name'],
                (string) $arguments['expected_revision'],
            );

            return [
                'name' => mb_substr((string) $updated->name, 0, 160, 'UTF-8'),
                'code' => mb_substr((string) $updated->code, 0, 64, 'UTF-8'),
                'branch_name' => mb_substr((string) ($updated->branch?->name ?? 'مرکز مشترک'), 0, 160, 'UTF-8'),
                'is_active' => (bool) $updated->is_active,
                'status' => 'updated',
            ];
        }

        if ($toolKey === self::STATUS_KEY) {
            $center = CostCenter::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey((int) $arguments['cost_center_id'])
                ->firstOrFail();

            $this->authorization->assertCanAccessBranch(
                $workspace,
                $tenant,
                $actor,
                $center->branch_id === null ? null : (int) $center->branch_id,
            );

            $revision = SetFinancialReferenceStatus::costCenterRevisionFingerprint($center);
            if (! hash_equals($revision, (string) $arguments['expected_revision'])) {
                throw ValidationException::withMessages([
                    'expected_revision' => 'اطلاعات مرکز هزینه تغییر کرده است؛ فهرست را دوباره بخوانید.',
                ]);
            }

            $branchName = $center->branch?->name ?? 'مرکز مشترک';
            $requested = (bool) $arguments['is_active'];

            return [
                'operation' => self::STATUS_KEY,
                'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
                'subject_name' => mb_substr((string) $center->name, 0, 160, 'UTF-8'),
                'summary' => mb_substr(
                    'تغییر وضعیت مرکز هزینه «'.$center->name.'» در '.$branchName.' از '.($center->is_active ? 'فعال' : 'غیرفعال').' به '.($requested ? 'فعال' : 'غیرفعال').'.',
                    0,
                    400,
                    'UTF-8',
                ),
            ];
        }

        throw new AuthorizationException('The requested cost-center tool is unavailable.');
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);

        if ($toolKey === self::CREATE_KEY) {
            $center = $this->createCostCenter->execute(
                $workspace,
                $actor,
                trim((string) $arguments['name']),
                isset($arguments['branch_id']) ? (int) $arguments['branch_id'] : null,
            );

            return [
                'name' => mb_substr((string) $center->name, 0, 160, 'UTF-8'),
                'code' => mb_substr((string) $center->code, 0, 64, 'UTF-8'),
                'branch_name' => mb_substr((string) ($center->branch?->name ?? 'مرکز مشترک'), 0, 160, 'UTF-8'),
                'is_active' => (bool) $center->is_active,
                'status' => 'created',
            ];
        }

        if ($toolKey === self::STATUS_KEY) {
            $tenant = $trustedContext['tenant'];
            $center = CostCenter::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey((int) $arguments['cost_center_id'])
                ->firstOrFail();

            $updated = $this->referenceStatus->setCostCenterStatus(
                $workspace,
                $center,
                $actor,
                (bool) $arguments['is_active'],
                (string) $arguments['expected_revision'],
            );

            return [
                'name' => mb_substr((string) $updated->name, 0, 160, 'UTF-8'),
                'code' => mb_substr((string) $updated->code, 0, 64, 'UTF-8'),
                'branch_name' => mb_substr((string) ($updated->branch?->name ?? 'مرکز مشترک'), 0, 160, 'UTF-8'),
                'is_active' => (bool) $updated->is_active,
                'status' => $updated->is_active ? 'activated' : 'deactivated',
            ];
        }

        throw new AuthorizationException('The requested cost-center write is unavailable.');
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

        return [$actor, $tenant, $workspace];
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
, 'maxLength' => 64],
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                ],
            ],
            ['type' => 'string', 'maxLength' => 160],
        );
    }

    /** @return array<string, mixed> */
    private function statusDefinition(): array
    {
        return $this->writeDefinition(
            self::STATUS_KEY,
            'تغییر وضعیت مرکز هزینه',
            'Activate or deactivate one authorized cost center after explicit approval. The action requires its exact selector and revision from finance.cost_centers.read; branch access and the current revision are checked again by the domain service. No delete operation is exposed.',
            [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['cost_center_id', 'expected_revision', 'is_active'],
                'properties' => [
                    'cost_center_id' => ['type' => 'integer', 'minimum' => 1],
                    'expected_revision' => ['type' => 'string', 'pattern' => '/^[a-f0-9]{64}$/', 'maxLength' => 64],
                    'is_active' => ['type' => 'boolean'],
                ],
            ],
            ['type' => 'string', 'maxLength' => 160],
        );
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->workspaceScopeOrFail($trustedContext);

        if ($toolKey === self::READ_KEY) {
            return $this->costCenters->execute($workspace, $actor, $arguments);
        }

        $this->authorization->assertCanManage($workspace, $tenant, $actor, true);

        if ($toolKey === self::CREATE_KEY) {
            $branchId = isset($arguments['branch_id']) ? (int) $arguments['branch_id'] : null;
            $this->authorization->assertCanAccessBranch($workspace, $tenant, $actor, $branchId);

            $branchName = 'مرکز مشترک';
            if ($branchId !== null) {
                $branch = Branch::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('status', 'active')
                    ->whereKey($branchId)
                    ->first();

                if (! $branch) {
                    throw ValidationException::withMessages([
                        'branch_id' => 'شعبه فعال و متعلق به این فضای کاری انتخاب کنید.',
                    ]);
                }

                $branchName = (string) $branch->name;
            }

            return [
                'operation' => self::CREATE_KEY,
                'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
                'subject_name' => mb_substr(trim((string) $arguments['name']), 0, 160, 'UTF-8'),
                'summary' => mb_substr(
                    'ایجاد مرکز هزینه «'.trim((string) $arguments['name']).'» در محدوده '.$branchName.'؛ کد به‌صورت خودکار تولید می‌شود.',
                    0,
                    400,
                    'UTF-8',
                ),
            ];
        }

        if ($toolKey === self::STATUS_KEY) {
            $center = CostCenter::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey((int) $arguments['cost_center_id'])
                ->firstOrFail();

            $this->authorization->assertCanAccessBranch(
                $workspace,
                $tenant,
                $actor,
                $center->branch_id === null ? null : (int) $center->branch_id,
            );

            $revision = SetFinancialReferenceStatus::costCenterRevisionFingerprint($center);
            if (! hash_equals($revision, (string) $arguments['expected_revision'])) {
                throw ValidationException::withMessages([
                    'expected_revision' => 'اطلاعات مرکز هزینه تغییر کرده است؛ فهرست را دوباره بخوانید.',
                ]);
            }

            $branchName = $center->branch?->name ?? 'مرکز مشترک';
            $requested = (bool) $arguments['is_active'];

            return [
                'operation' => self::STATUS_KEY,
                'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
                'subject_name' => mb_substr((string) $center->name, 0, 160, 'UTF-8'),
                'summary' => mb_substr(
                    'تغییر وضعیت مرکز هزینه «'.$center->name.'» در '.$branchName.' از '.($center->is_active ? 'فعال' : 'غیرفعال').' به '.($requested ? 'فعال' : 'غیرفعال').'.',
                    0,
                    400,
                    'UTF-8',
                ),
            ];
        }

        throw new AuthorizationException('The requested cost-center tool is unavailable.');
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);

        if ($toolKey === self::CREATE_KEY) {
            $center = $this->createCostCenter->execute(
                $workspace,
                $actor,
                trim((string) $arguments['name']),
                isset($arguments['branch_id']) ? (int) $arguments['branch_id'] : null,
            );

            return [
                'name' => mb_substr((string) $center->name, 0, 160, 'UTF-8'),
                'code' => mb_substr((string) $center->code, 0, 64, 'UTF-8'),
                'branch_name' => mb_substr((string) ($center->branch?->name ?? 'مرکز مشترک'), 0, 160, 'UTF-8'),
                'is_active' => (bool) $center->is_active,
                'status' => 'created',
            ];
        }

        if ($toolKey === self::STATUS_KEY) {
            $tenant = $trustedContext['tenant'];
            $center = CostCenter::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey((int) $arguments['cost_center_id'])
                ->firstOrFail();

            $updated = $this->referenceStatus->setCostCenterStatus(
                $workspace,
                $center,
                $actor,
                (bool) $arguments['is_active'],
                (string) $arguments['expected_revision'],
            );

            return [
                'name' => mb_substr((string) $updated->name, 0, 160, 'UTF-8'),
                'code' => mb_substr((string) $updated->code, 0, 64, 'UTF-8'),
                'branch_name' => mb_substr((string) ($updated->branch?->name ?? 'مرکز مشترک'), 0, 160, 'UTF-8'),
                'is_active' => (bool) $updated->is_active,
                'status' => $updated->is_active ? 'activated' : 'deactivated',
            ];
        }

        throw new AuthorizationException('The requested cost-center write is unavailable.');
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

        return [$actor, $tenant, $workspace];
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
