<?php

namespace App\Services\Workspaces;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class ReadWorkspaceOwnershipTransferSummary
{
    public function __construct(
        private readonly WorkspaceAuthorization $authorization,
    ) {}

    /** @return array{total: int, pending: int, accepted: int, declined: int, cancelled: int, expired: int, pending_expiring_24h: int} */
    public function execute(Tenant $tenant, Workspace $workspace, User $actor): array
    {
        $this->authorization->assertCanManage(
            $workspace,
            $tenant,
            $actor,
            false,
            'workspace.manage',
        );

        $membership = $workspace->users()
            ->whereKey($actor->getKey())
            ->wherePivot('tenant_id', $tenant->getKey())
            ->wherePivot('status', 'active')
            ->first();

        if (! $membership || $membership->pivot->role !== 'owner') {
            throw new AuthorizationException('Only the active Workspace owner can view ownership transfer status.');
        }

        $now = now();
        $summary = DB::table('workspace_ownership_transfers')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(CASE WHEN status = ? AND expires_at > ? THEN 1 END) AS pending', ['pending', $now])
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) AS accepted', ['accepted'])
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) AS declined', ['declined'])
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) AS cancelled', ['cancelled'])
            ->selectRaw('COUNT(CASE WHEN status = ? OR (status = ? AND expires_at <= ?) THEN 1 END) AS expired', ['expired', 'pending', $now])
            ->selectRaw(
                'COUNT(CASE WHEN status = ? AND expires_at > ? AND expires_at <= ? THEN 1 END) AS pending_expiring_24h',
                ['pending', $now, $now->copy()->addHours(24)],
            )
            ->first();

        return [
            'total' => max(0, (int) ($summary->total ?? 0)),
            'pending' => max(0, (int) ($summary->pending ?? 0)),
            'accepted' => max(0, (int) ($summary->accepted ?? 0)),
            'declined' => max(0, (int) ($summary->declined ?? 0)),
            'cancelled' => max(0, (int) ($summary->cancelled ?? 0)),
            'expired' => max(0, (int) ($summary->expired ?? 0)),
            'pending_expiring_24h' => max(0, (int) ($summary->pending_expiring_24h ?? 0)),
        ];
    }
}
