<?php

namespace App\Ai\Core\Gateway;

use App\Models\AiConversation;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;

class ConversationAccess
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly CurrentWorkspace $currentWorkspace,
    ) {}

    public function currentTenantId(): ?int
    {
        return $this->currentTenant->id();
    }

    public function currentWorkspaceFor(User $user): ?Workspace
    {
        $tenantId = $this->currentTenant->id();
        $workspace = $this->currentWorkspace->get();

        if (! $tenantId || ! $workspace || (int) $workspace->tenant_id !== $tenantId) {
            return null;
        }

        $isActiveMember = $workspace->users()
            ->where('users.id', $user->getKey())
            ->wherePivot('tenant_id', $tenantId)
            ->wherePivot('status', 'active')
            ->exists();

        return $isActiveMember ? $workspace : null;
    }

    public function queryFor(User $user): Builder
    {
        $workspace = $this->currentWorkspaceFor($user);

        return AiConversation::query()->where(function (Builder $query) use ($user, $workspace): void {
            $query->where('scope', 'private')
                ->where('user_id', $user->getKey());

            if ($workspace) {
                $query->orWhere(function (Builder $workspaceQuery) use ($workspace): void {
                    $workspaceQuery->where('scope', 'workspace')
                        ->where('tenant_id', $workspace->tenant_id)
                        ->where('workspace_id', $workspace->getKey());
                });
            }
        });
    }

    public function findFor(User $user, int|string $conversationId): AiConversation
    {
        return $this->queryFor($user)->findOrFail($conversationId);
    }
}
