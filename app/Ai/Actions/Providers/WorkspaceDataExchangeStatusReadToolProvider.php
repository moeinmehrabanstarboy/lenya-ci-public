<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\DataExchange\ReadWorkspaceDataExchangeStatus;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;

final class WorkspaceDataExchangeStatusReadToolProvider implements ExecutableAiToolProvider
{
    private const KEY = 'data.exchange.status.read';

    public function __construct(
        private readonly ReadWorkspaceDataExchangeStatus $status,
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

        return [[
            'key' => self::KEY,
            'version' => '1.0.0',
            'title' => 'خواندن وضعیت Import و Export',
            'description' => 'Read the latest bounded import/export job states and row counters in an authorized business Workspace. Requires operations.view and a workspace-wide role. File names, private paths, source rows, column mappings, error messages, identifiers and download URLs are not returned. This read tool cannot upload, map, validate, confirm, create, download or delete an import/export.',
            'operation' => 'read',
            'permissions' => ['operations.view'],
            'allowed_roles' => ['owner', 'admin', 'manager'],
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
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10],
                ],
            ],
            'output_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => [
                    'workspace_name',
                    'imports_total',
                    'imports_returned',
                    'imports_truncated',
                    'imports',
                    'exports_total',
                    'exports_returned',
                    'exports_truncated',
                    'exports',
                ],
                'properties' => [
                    'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                    'imports_total' => ['type' => 'integer', 'minimum' => 0],
                    'imports_returned' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10],
                    'imports_truncated' => ['type' => 'boolean'],
                    'imports' => [
                        'type' => 'array',
                        'maxItems' => 10,
                        'items' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => [
                                'resource', 'format', 'status', 'rows_total', 'rows_valid',
                                'rows_imported', 'rows_rejected', 'rows_skipped', 'created_at', 'completed_at',
                            ],
                            'properties' => [
                                'resource' => ['type' => 'string', 'maxLength' => 80],
                                'format' => ['type' => 'string', 'maxLength' => 12],
                                'status' => ['type' => 'string', 'maxLength' => 32],
                                'rows_total' => ['type' => 'integer', 'minimum' => 0],
                                'rows_valid' => ['type' => 'integer', 'minimum' => 0],
                                'rows_imported' => ['type' => 'integer', 'minimum' => 0],
                                'rows_rejected' => ['type' => 'integer', 'minimum' => 0],
                                'rows_skipped' => ['type' => 'integer', 'minimum' => 0],
                                'created_at' => ['type' => 'string', 'maxLength' => 40],
                                'completed_at' => ['type' => 'string', 'maxLength' => 40],
                            ],
                        ],
                    ],
                    'exports_total' => ['type' => 'integer', 'minimum' => 0],
                    'exports_returned' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10],
                    'exports_truncated' => ['type' => 'boolean'],
                    'exports' => [
                        'type' => 'array',
                        'maxItems' => 10,
                        'items' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['resource', 'format', 'status', 'rows_exported', 'created_at', 'completed_at'],
                            'properties' => [
                                'resource' => ['type' => 'string', 'maxLength' => 80],
                                'format' => ['type' => 'string', 'maxLength' => 12],
                                'status' => ['type' => 'string', 'maxLength' => 32],
                                'rows_exported' => ['type' => 'integer', 'minimum' => 0],
                                'created_at' => ['type' => 'string', 'maxLength' => 40],
                                'completed_at' => ['type' => 'string', 'maxLength' => 40],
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
        if ($toolKey !== self::KEY) {
            throw new AuthorizationException('The requested data-exchange read tool is unavailable.');
        }

        [, , $workspace] = $this->workspaceScopeOrFail($trustedContext);

        return $this->status->execute($workspace, $trustedContext['user'], $arguments);
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        throw new AuthorizationException('Data-exchange status readers cannot execute write operations.');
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
