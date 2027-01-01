<?php

namespace App\Ai\Core\Gateway;

use App\Models\AiConversation;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ConversationAccess
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly CurrentWorkspace $currentWorkspace,
        private readonly WorkspacePermission $permissions,
    ) {}

    public function currentTenantId(): ?int
    {
        return $this->currentTenant->id();
    }

    public function currentWorkspaceFor(User $user): ?Workspace
    {
        if (! $this->accountIsEnabled($user)) {
            return null;
        }

        $tenantId = $this->currentTenant->id();
        $workspace = $this->currentWorkspace->get();

        if (
            ! $tenantId
            || ! $workspace
            || (int) $workspace->tenant_id !== $tenantId
            || $workspace->isArchived()
        ) {
            return null;
        }

        $isTenantMember = DB::table('tenant_user')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $user->getKey())
            ->where('status', 'active')
            ->exists();

        if (! $isTenantMember) {
            return null;
        }

        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $user->getKey())
            ->where('status', 'active')
            ->first(['role']);

        if (
            ! $membership
            || ! $this->permissions->allows(
                (string) $membership->role,
                'workspace.view',
                (int) $workspace->getKey(),
            )
        ) {
            return null;
        }

        return $workspace;
    }

    public function queryFor(User $user): Builder
    {
        if (! $this->accountIsEnabled($user)) {
            return AiConversation::query()->whereRaw('1 = 0');
        }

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

    private function accountIsEnabled(User $user): bool
    {
        return DB::table('users')
            ->where('id', $user->getKey())
            ->whereNull('disabled_at')
            ->exists();
    }

    public function findFor(User $user, int|string $conversationId): AiConversation
    {
        return $this->queryFor($user)->findOrFail($conversationId);
    }
}
