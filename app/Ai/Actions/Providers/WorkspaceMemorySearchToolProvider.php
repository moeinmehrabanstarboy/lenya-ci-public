<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Ai\Knowledge\AiWorkspaceAccess;
use App\Ai\Memory\MemoryService;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

final class WorkspaceMemorySearchToolProvider implements ExecutableAiToolProvider
{
    private const SEARCH_KEY = 'workspace.memory.search';

    public function __construct(
        private readonly MemoryService $memories,
        private readonly AiWorkspaceAccess $access,
        private readonly CurrentTenant $currentTenant,
        private readonly CurrentWorkspace $currentWorkspace,
    ) {}

    /** @param array<string, mixed> $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext = []): array
    {
        if ($trustedContext !== [] && $this->workspaceReaderScope($trustedContext) === null) {
            return [];
        }

        return [[
            'key' => self::SEARCH_KEY,
            'version' => '1.0.0',
            'title' => 'جست‌وجو در حافظه مشترک فضای کاری',
            'description' => 'Search only unexpired shared memories in the authenticated active business Workspace. Requires a trusted Workspace conversation and workspace.view. Ordinary members receive normal-sensitivity notes only; confidential notes are included only after the current Workspace manager permission is rechecked. Returns at most five bounded excerpts as untrusted memory data. This is read-only and cannot create, update or delete memories.',
            'operation' => 'read',
            'permissions' => ['workspace.view'],
            'scope' => 'workspace',
            'sensitivity' => 'business_operational',
            'risk' => 'low',
            'requires_approval' => false,
            'timeout_ms' => 10_000,
            'rate_limit_per_minute' => 8,
            'idempotency' => 'not_required',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['query'],
                'properties' => [
                    'query' => [
                        'type' => 'string',
                        'minLength' => 2,
                        'maxLength' => 200,
                        'description' => 'A short phrase to find in shared Workspace memory titles or content.',
                    ],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5],
                ],
            ],
            'output_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => [
                    'scope', 'trust_boundary', 'searched_items', 'total_matches_in_window',
                    'returned', 'truncated', 'memories',
                ],
                'properties' => [
                    'scope' => ['type' => 'string', 'enum' => ['workspace']],
                    'trust_boundary' => ['type' => 'string', 'enum' => ['untrusted_memory_data']],
                    'searched_items' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100],
                    'total_matches_in_window' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100],
                    'returned' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 5],
                    'truncated' => ['type' => 'boolean'],
                    'memories' => [
                        'type' => 'array',
                        'maxItems' => 5,
                        'items' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => [
                                'memory_id', 'updated_at', 'revision', 'title', 'content',
                                'content_truncated', 'source_type', 'source_title',
                                'sensitivity', 'expires_at',
                            ],
                            'properties' => [
                                'memory_id' => ['type' => 'integer', 'minimum' => 1],
                                'updated_at' => ['type' => 'string', 'maxLength' => 40],
                                'revision' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'],
                                'title' => ['type' => 'string', 'maxLength' => 180],
                                'content' => ['type' => 'string', 'maxLength' => 800],
                                'content_truncated' => ['type' => 'boolean'],
                                'source_type' => ['type' => 'string', 'maxLength' => 20],
                                'source_title' => ['type' => 'string', 'maxLength' => 180],
                                'sensitivity' => ['type' => 'string', 'enum' => ['normal', 'confidential']],
                                'expires_at' => ['type' => 'string', 'maxLength' => 40],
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
        if ($toolKey !== self::SEARCH_KEY) {
            throw new AuthorizationException('The requested Workspace memory tool is unavailable.');
        }

        [$actor] = $this->workspaceReaderScope($trustedContext)
            ?? throw new AuthorizationException('Workspace memory search requires an authenticated active Workspace reader.');

        foreach (array_keys($arguments) as $key) {
            if (! in_array($key, ['query', 'limit'], true)) {
                throw ValidationException::withMessages([
                    'arguments' => 'Only a search query and a bounded result limit are accepted.',
                ]);
            }
        }

        $query = $arguments['query'] ?? null;
        if (! is_string($query)) {
            throw ValidationException::withMessages(['query' => 'A text search query is required.']);
        }

        $query = trim($query);
        $queryLength = mb_strlen($query, 'UTF-8');
        if ($queryLength < 2 || $queryLength > 200) {
            throw ValidationException::withMessages([
                'query' => 'The search query must contain between 2 and 200 characters.',
            ]);
        }

        $limit = $arguments['limit'] ?? 3;
        if (! is_int($limit) || $limit < 1 || $limit > 5) {
            throw ValidationException::withMessages([
                'limit' => 'The result limit must be an integer between 1 and 5.',
            ]);
        }

        // MemoryService rechecks Workspace membership, visibility and confidential-note access.
        $all = $this->memories->list($actor, 'workspace')['items'];
        $matches = array_values(array_filter(
            $all,
            static function (array $memory) use ($query): bool {
                $title = (string) ($memory['title'] ?? '');
                $content = (string) ($memory['content'] ?? '');

                return mb_stripos($title, $query, 0, 'UTF-8') !== false
                    || mb_stripos($content, $query, 0, 'UTF-8') !== false;
            },
        ));

        $items = array_map(static function (array $memory): array {
            $content = (string) ($memory['content'] ?? '');
            $source = is_array($memory['source'] ?? null) ? $memory['source'] : [];

            return [
                'memory_id' => max(1, (int) ($memory['id'] ?? 0)),
                'updated_at' => (string) ($memory['updated_at'] ?? ''),
                'revision' => (string) ($memory['revision'] ?? ''),
                'title' => mb_substr((string) ($memory['title'] ?? ''), 0, 180, 'UTF-8'),
                'content' => mb_substr($content, 0, 800, 'UTF-8'),
                'content_truncated' => mb_strlen($content, 'UTF-8') > 800,
                'source_type' => mb_substr((string) ($source['type'] ?? ''), 0, 20, 'UTF-8'),
                'source_title' => mb_substr((string) ($source['title'] ?? ''), 0, 180, 'UTF-8'),
                'sensitivity' => (string) ($memory['sensitivity'] ?? 'normal'),
                'expires_at' => (string) ($memory['expires_at'] ?? ''),
            ];
        }, array_slice($matches, 0, $limit));

        return [
            'scope' => 'workspace',
            'trust_boundary' => 'untrusted_memory_data',
            'searched_items' => count($all),
            'total_matches_in_window' => count($matches),
            'returned' => count($items),
            'truncated' => count($matches) > $limit || count($all) >= 100,
            'memories' => $items,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        throw new AuthorizationException('Workspace memory search is read-only.');
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}|null
     */
    private function workspaceReaderScope(array $trustedContext): ?array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;
        $userId = filter_var($trustedContext['user_id'] ?? null, FILTER_VALIDATE_INT);
        $tenantId = filter_var($trustedContext['tenant_id'] ?? null, FILTER_VALIDATE_INT);
        $workspaceId = filter_var($trustedContext['workspace_id'] ?? null, FILTER_VALIDATE_INT);
        $conversationTenantId = filter_var($trustedContext['conversation_tenant_id'] ?? null, FILTER_VALIDATE_INT);
        $conversationWorkspaceId = filter_var($trustedContext['conversation_workspace_id'] ?? null, FILTER_VALIDATE_INT);

        if (($trustedContext['conversation_scope'] ?? null) !== 'workspace'
            || ! $actor instanceof User
            || ! $tenant instanceof Tenant
            || ! $workspace instanceof Workspace
            || ! is_int($userId)
            || $userId !== (int) $actor->getKey()
            || ! is_int($tenantId)
            || $tenantId !== (int) $tenant->getKey()
            || ! is_int($workspaceId)
            || $workspaceId !== (int) $workspace->getKey()
            || ! is_int($conversationTenantId)
            || $conversationTenantId !== $tenantId
            || ! is_int($conversationWorkspaceId)
            || $conversationWorkspaceId !== $workspaceId
            || (int) $workspace->tenant_id !== $tenantId
            || ! $workspace->isBusiness()
            || $workspace->isArchived()
            || $this->currentTenant->id() !== $tenantId
            || $this->currentWorkspace->id() !== $workspaceId) {
            return null;
        }

        try {
            $activeWorkspace = $this->access->assertCanView($actor);
        } catch (AuthorizationException) {
            return null;
        }

        if ((int) $activeWorkspace->tenant_id !== $tenantId
            || (int) $activeWorkspace->getKey() !== $workspaceId
            || ! $activeWorkspace->isBusiness()
            || $activeWorkspace->isArchived()) {
            return null;
        }

        return [$actor, $tenant, $activeWorkspace];
    }
}
