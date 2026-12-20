<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Integrations\ApiTokenService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;

final class WorkspaceApiTokenStatusReadToolProvider implements ExecutableAiToolProvider
{
    private const KEY = 'integrations.api_tokens.status.summary.read';

    public function __construct(
        private readonly ApiTokenService $tokens,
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
            'title' => 'خلاصه چرخه عمر توکن‌های API',
            'description' => 'Read aggregate API-token lifecycle counts for the active Workspace. Owner/admin only, requires operations.view. Returns counts only and never exposes token names, prefixes, scopes, one-time secrets, hashes, IDs or creator details. This read tool cannot issue, reveal, rotate or revoke tokens.',
            'operation' => 'read',
            'permissions' => ['operations.view'],
            'allowed_roles' => ['owner', 'admin'],
            'scope' => 'workspace',
            'sensitivity' => 'security_metadata',
            'risk' => 'low',
            'requires_approval' => false,
            'timeout_ms' => 10_000,
            'rate_limit_per_minute' => 4,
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
                'required' => [
                    'workspace_name',
                    'total_tokens',
                    'active_tokens',
                    'revoked_tokens',
                    'expired_tokens',
                    'expiring_within_30_days',
                    'recently_used_tokens',
                    'created_within_30_days',
                ],
                'properties' => [
                    'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                    'total_tokens' => ['type' => 'integer', 'minimum' => 0],
                    'active_tokens' => ['type' => 'integer', 'minimum' => 0],
                    'revoked_tokens' => ['type' => 'integer', 'minimum' => 0],
                    'expired_tokens' => ['type' => 'integer', 'minimum' => 0],
                    'expiring_within_30_days' => ['type' => 'integer', 'minimum' => 0],
                    'recently_used_tokens' => ['type' => 'integer', 'minimum' => 0],
                    'created_within_30_days' => ['type' => 'integer', 'minimum' => 0],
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
            throw new AuthorizationException('The requested API-token status tool is unavailable.');
        }

        [, , $workspace] = $this->workspaceScopeOrFail($trustedContext);

        return $this->tokens->assistantStatusSummary(
            (int) $workspace->getKey(),
            $trustedContext['user'],
        );
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        throw new AuthorizationException('API-token status readers cannot execute write operations.');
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
