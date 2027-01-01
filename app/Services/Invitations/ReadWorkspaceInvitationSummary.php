<?php

namespace App\Services\Invitations;

use App\Models\Tenant;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;

final class ReadWorkspaceInvitationSummary
{
    /** @return array{total: int, pending: int, accepted: int, revoked: int, declined: int, expired: int} */
    public function execute(Tenant $tenant, Workspace $workspace): array
    {
        $now = now();

        $summary = DB::table('workspace_invitations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(CASE WHEN accepted_at IS NULL AND revoked_at IS NULL AND declined_at IS NULL AND expires_at > ? THEN 1 END) AS pending', [$now])
            ->selectRaw('COUNT(CASE WHEN accepted_at IS NOT NULL THEN 1 END) AS accepted')
            ->selectRaw('COUNT(CASE WHEN revoked_at IS NOT NULL THEN 1 END) AS revoked')
            ->selectRaw('COUNT(CASE WHEN declined_at IS NOT NULL THEN 1 END) AS declined')
            ->selectRaw('COUNT(CASE WHEN accepted_at IS NULL AND revoked_at IS NULL AND declined_at IS NULL AND expires_at <= ? THEN 1 END) AS expired', [$now])
            ->first();

        return [
            'total' => max(0, (int) ($summary->total ?? 0)),
            'pending' => max(0, (int) ($summary->pending ?? 0)),
            'accepted' => max(0, (int) ($summary->accepted ?? 0)),
            'revoked' => max(0, (int) ($summary->revoked ?? 0)),
            'declined' => max(0, (int) ($summary->declined ?? 0)),
            'expired' => max(0, (int) ($summary->expired ?? 0)),
        ];
    }
}
