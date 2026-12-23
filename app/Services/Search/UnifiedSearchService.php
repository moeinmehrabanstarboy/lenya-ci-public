<?php

namespace App\Services\Search;

use App\Ai\Core\Gateway\ConversationAccess;
use App\Models\User;
use App\Services\Docs\DocsCatalog;
use App\Services\Projects\ProjectAccountingService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class UnifiedSearchService
{
    private const PER_TYPE_LIMIT = 5;

    public function __construct(
        private readonly DocsCatalog $docs,
        private readonly CurrentTenant $currentTenant,
        private readonly CurrentWorkspace $currentWorkspace,
        private readonly WorkspacePermission $permissions,
        private readonly ConversationAccess $conversations,
        private readonly ProjectAccountingService $projects,
    ) {}

    /**
     * Search only resources visible through the application's existing access boundaries.
     *
     * @return list<array{type: string, title: string, description: string, href: string}>
     */
    public function search(User $actor, string $search): array
    {
        $tokens = $this->tokens($search);

        if ($tokens === []) {
            return [];
        }

        return array_slice([
            ...$this->searchDocumentation($tokens),
            ...$this->searchProjects($actor, $tokens, $search),
            ...$this->searchPeople($actor, $tokens),
            ...$this->searchConversations($actor, $tokens),
        ], 0, self::PER_TYPE_LIMIT * 5);
    }

    /**
     * @param list<string> $tokens
     * @return list<array{type: string, title: string, description: string, href: string}>
     */
    private function searchDocumentation(array $tokens): array
    {
        $results = [];

        foreach ($this->docs->articles() as $article) {
            $searchable = implode(' ', [
                (string) ($article['title'] ?? ''),
                (string) ($article['excerpt'] ?? ''),
                (string) ($article['category'] ?? ''),
                implode(' ', $article['tags'] ?? []),
                (string) ($article['searchText'] ?? ''),
            ]);

            if (! $this->matches($searchable, $tokens)) {
                continue;
            }

            $results[] = [
                'type' => 'documentation',
                'title' => (string) $article['title'],
                'description' => (string) ($article['excerpt'] ?? ''),
                'href' => route('docs.show', ['slug' => $article['slug']], false),
            ];

            if (count($results) >= self::PER_TYPE_LIMIT) {
                break;
            }
        }

        return $results;
    }

    /**
     * @param list<string> $tokens
     * @return list<array{type: string, title: string, description: string, href: string}>
     */
    private function searchProjects(User $actor, array $tokens, string $search): array
    {
        $workspace = $this->currentWorkspace->get();

        if (! $workspace) {
            return [];
        }

        try {
            $index = $this->projects->searchIndex(
                (int) $workspace->getKey(),
                $actor,
                implode(' ', $tokens),
                self::PER_TYPE_LIMIT,
            );
        } catch (AuthorizationException | HttpExceptionInterface) {
            return [];
        }

        $results = [];

        foreach ($index['projects'] as $project) {
            $results[] = [
                'type' => 'project',
                'title' => $project['title'],
                'description' => $project['code'],
                'href' => route('workspaces.projects.show', [
                    'workspace' => $workspace->getKey(),
                    'project' => $project['id'],
                ], false),
            ];
        }

        foreach ($index['files'] as $file) {
            $results[] = [
                'type' => 'file',
                'title' => $file['original_name'],
                'description' => $file['project_title'],
                'href' => route('workspaces.projects.documents.download', [
                    'workspace' => $workspace->getKey(),
                    'document' => $file['id'],
                ], false),
            ];
        }

        return $results;
    }

    /**
     * @param list<string> $tokens
     * @return list<array{type: string, title: string, description: string, href: string}>
     */
    private function searchPeople(User $actor, array $tokens): array
    {
        $tenant = $this->currentTenant->get();
        $workspace = $this->currentWorkspace->get();

        if (
            ! $tenant
            || ! $workspace
            || ! $workspace->isBusiness()
            || $workspace->isArchived()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
        ) {
            return [];
        }

        $tenantId = (int) $tenant->getKey();
        $workspaceId = (int) $workspace->getKey();
        $actorIsActive = DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists()
            && DB::table('tenant_user')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->exists();

        if (! $actorIsActive) {
            return [];
        }

        $actorMembership = DB::table('workspace_user')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first(['role']);

        if (
            ! $actorMembership
            || ! $this->permissions->allows(
                (string) $actorMembership->role,
                'members.view',
                $workspaceId,
            )
        ) {
            return [];
        }

        $members = $workspace->users()
            ->wherePivot('tenant_id', $tenantId)
            ->wherePivot('status', 'active')
            ->whereNull('users.disabled_at')
            ->whereExists(function ($query) use ($tenantId): void {
                $query->selectRaw('1')
                    ->from('tenant_user')
                    ->whereColumn('tenant_user.user_id', 'users.id')
                    ->where('tenant_user.tenant_id', $tenantId)
                    ->where('tenant_user.status', 'active');
            });

        foreach ($tokens as $token) {
            $members->where(function ($query) use ($token): void {
                $query->where('users.name', 'like', '%'.$token.'%')
                    ->orWhere('users.email', 'like', '%'.$token.'%');
            });
        }

        return $members
            ->orderBy('users.name')
            ->limit(self::PER_TYPE_LIMIT)
            ->get(['users.id', 'users.name'])
            ->map(static fn (User $member): array => [
                'type' => 'person',
                'title' => (string) $member->name,
                'description' => '',
                'href' => route('workspaces.members.index', [
                    'workspace' => $workspaceId,
                ], false),
            ])
            ->all();
    }

    /**
     * @param list<string> $tokens
     * @return list<array{type: string, title: string, description: string, href: string}>
     */
    private function searchConversations(User $actor, array $tokens): array
    {
        $query = $this->conversations->queryFor($actor);

        foreach ($tokens as $token) {
            $query->where('title', 'like', '%'.$token.'%');
        }

        return $query
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->limit(self::PER_TYPE_LIMIT)
            ->get(['id', 'title'])
            ->map(static fn ($conversation): array => [
                'type' => 'conversation',
                'title' => (string) $conversation->title,
                'description' => '',
                'href' => route('ai.ui', [
                    'conversation' => (int) $conversation->getKey(),
                ], false),
            ])
            ->all();
    }

    /**
     * @return list<string>
     */
    private function tokens(string $search): array
    {
        $normalized = $this->normalize($search);

        return array_values(array_filter(
            preg_split('/\s+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [],
            static fn (string $token): bool => $token !== '',
        ));
    }

    /**
     * @param list<string> $tokens
     */
    private function matches(string $haystack, array $tokens): bool
    {
        $normalized = $this->normalize($haystack);

        foreach ($tokens as $token) {
            if (! str_contains($normalized, $token)) {
                return false;
            }
        }

        return true;
    }

    private function normalize(string $value): string
    {
        $value = str_replace(['ي', 'ك'], ['ی', 'ک'], $value);
        $value = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}\x{200B}-\x{200D}\x{FEFF}]/u', '', $value) ?? $value;
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return Str::lower(trim($value));
    }
}
