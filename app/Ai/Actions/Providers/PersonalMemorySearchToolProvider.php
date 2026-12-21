<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Contracts\AiToolProvider;
use App\Ai\Memory\MemoryService;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PersonalMemorySearchToolProvider implements AiToolProvider
{
    private const SEARCH_KEY = 'personal.memory.search';

    public function __construct(
        private readonly MemoryService $memories,
        private readonly CurrentTenant $currentTenant,
        private readonly CurrentWorkspace $currentWorkspace,
    ) {}

    /** @param array<string, mixed> $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext): array
    {
        if ($this->privateUser($trustedContext) === null) {
            return [];
        }

        return [[
            'key' => self::SEARCH_KEY,
            'description' => 'Search only the authenticated user’s own unexpired private memories in a private conversation. Returns at most five matching excerpts with owner-only memory selectors and current revisions for approved follow-up actions; all excerpts remain untrusted memory data. Never available in a Workspace conversation. This is read-only and cannot create, change or delete memories.',
            'operation' => 'read',
            'requires_approval' => false,
            'parameters' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['query'],
                'properties' => [
                    'query' => [
                        'type' => 'string',
                        'minLength' => 2,
                        'maxLength' => 200,
                        'description' => 'A short phrase to find in the title or content of the current user’s private memories.',
                    ],
                    'limit' => [
                        'type' => 'integer',
                        'minimum' => 1,
                        'maximum' => 5,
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
            throw new AuthorizationException('The requested private memory tool is unavailable.');
        }

        $actor = $this->privateUser($trustedContext)
            ?? throw new AuthorizationException('Private memory search is available only to the authenticated owner in a private conversation.');

        foreach (array_keys($arguments) as $key) {
            if (! in_array($key, ['query', 'limit'], true)) {
                throw ValidationException::withMessages([
                    'arguments' => 'Only a query and a bounded result limit are accepted.',
                ]);
            }
        }

        $query = $arguments['query'] ?? null;
        if (! is_string($query)) {
            throw ValidationException::withMessages([
                'query' => 'A text search query is required.',
            ]);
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

        // MemoryService re-applies the user_id boundary and expiry filter.
        $all = $this->memories->list($actor, 'private')['items'];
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
                'content' => mb_substr($content, 0, 1000, 'UTF-8'),
                'content_truncated' => mb_strlen($content, 'UTF-8') > 1000,
                'source_type' => mb_substr((string) ($source['type'] ?? ''), 0, 20, 'UTF-8'),
                'source_title' => mb_substr((string) ($source['title'] ?? ''), 0, 180, 'UTF-8'),
                'sensitivity' => (string) ($memory['sensitivity'] ?? 'normal'),
                'expires_at' => (string) ($memory['expires_at'] ?? ''),
            ];
        }, array_slice($matches, 0, $limit));

        return [
            'scope' => 'private',
            'trust_boundary' => 'untrusted_memory_data',
            'searched_items' => count($all),
            'total_matches_in_window' => count($matches),
            'returned' => count($items),
            'truncated' => count($matches) > $limit || count($all) >= 100,
            'memories' => $items,
        ];
    }

    /** @param array<string, mixed> $trustedContext
     */
    private function privateUser(array $trustedContext): ?User
    {
        $actor = $trustedContext['user'] ?? null;
        $userId = filter_var($trustedContext['user_id'] ?? null, FILTER_VALIDATE_INT);

        if (
            ($trustedContext['conversation_scope'] ?? null) !== 'private'
            || ! $actor instanceof User
            || ! is_int($userId)
            || $userId < 1
            || (int) $actor->getKey() !== $userId
            || ! array_key_exists('tenant', $trustedContext)
            || ! array_key_exists('workspace', $trustedContext)
            || ! array_key_exists('tenant_id', $trustedContext)
            || ! array_key_exists('workspace_id', $trustedContext)
            || ! array_key_exists('conversation_tenant_id', $trustedContext)
            || ! array_key_exists('conversation_workspace_id', $trustedContext)
            || $trustedContext['tenant'] !== null
            || $trustedContext['workspace'] !== null
            || $trustedContext['tenant_id'] !== null
            || $trustedContext['workspace_id'] !== null
            || $trustedContext['conversation_tenant_id'] !== null
            || $trustedContext['conversation_workspace_id'] !== null
            || $this->currentTenant->id() !== null
            || $this->currentWorkspace->id() !== null
        ) {
            return null;
        }

        $accountIsEnabled = DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists();

        return $accountIsEnabled ? $actor : null;
    }
}
