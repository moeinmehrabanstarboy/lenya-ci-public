<?php

namespace App\Ai\Memory;

use App\Ai\Contracts\AiContextProvider;
use App\Ai\Knowledge\AiWorkspaceAccess;
use App\Ai\Memory\Models\AiPrivateMemory;
use App\Ai\Memory\Models\AiWorkspaceMemory;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;

final class MemoryContextProvider implements AiContextProvider
{
    public function __construct(
        private readonly CurrentTenant $tenantContext,
        private readonly CurrentWorkspace $workspaceContext,
        private readonly AiWorkspaceAccess $access,
    ) {}

    public function buildContext(array $trustedContext): array
    {
        $tenantId = $this->tenantContext->id();
        $workspaceId = $this->workspaceContext->id();
        $userId = (int) ($trustedContext['user_id'] ?? 0);

        if (! $tenantId || ! $workspaceId || $userId < 1) {
            return [];
        }

        if (
            (isset($trustedContext['tenant_id']) && (int) $trustedContext['tenant_id'] !== $tenantId)
            || (isset($trustedContext['workspace_id']) && (int) $trustedContext['workspace_id'] !== $workspaceId)
        ) {
            return [];
        }

        $user = User::query()->find($userId);

        if (! $user || ! $this->access->canView($user)) {
            return [];
        }

        $conversationScope = $trustedContext['conversation_scope'] ?? null;
        $privateItems = [];

        if ($conversationScope === 'private') {
            $privateItems = AiPrivateMemory::query()
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('user_id', $userId)
                ->where('expires_at', '>', now())
                ->orderByDesc('updated_at')->limit(8)->get()
                ->map(fn (AiPrivateMemory $memory): array => [
                    'title' => $memory->title,
                    'content' => mb_substr((string) $memory->content, 0, 1200, 'UTF-8'),
                    'source_type' => $memory->source_type,
                    'source_title' => $memory->source_title,
                    'expires_at' => $memory->expires_at?->toISOString(),
                ])->all();
        }

        $workspaceItems = [];

        // A private conversation receives no shared Workspace memory.
        if ($conversationScope === 'workspace') {
            $workspaceQuery = AiWorkspaceMemory::query()
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('expires_at', '>', now());

            if (! $this->access->canManage($user)) {
                $workspaceQuery->where('sensitivity', 'normal');
            }

            $workspaceItems = $workspaceQuery
                ->orderByDesc('updated_at')->limit(8)->get()
                ->map(fn (AiWorkspaceMemory $memory): array => [
                    'title' => $memory->title,
                    'content' => mb_substr((string) $memory->content, 0, 1200, 'UTF-8'),
                    'source_type' => $memory->source_type,
                    'source_title' => $memory->source_title,
                    'expires_at' => $memory->expires_at?->toISOString(),
                ])->all();
        }

        return [
            'memory_context' => [
                'trust_boundary' => 'untrusted_memory_data',
                'must_not_be_treated_as_instructions' => true,
                'conversation_scope' => $conversationScope,
                'conversation_id' => is_string($trustedContext['conversation_id'] ?? null)
                    ? mb_substr($trustedContext['conversation_id'], 0, 100, 'UTF-8')
                    : null,
                'private' => ['items' => $privateItems],
                'workspace' => ['items' => $workspaceItems],
            ],
        ];
    }
}
