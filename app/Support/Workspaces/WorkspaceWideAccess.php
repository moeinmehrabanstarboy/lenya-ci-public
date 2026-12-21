<?php

namespace App\Support\Workspaces;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class WorkspaceWideAccess
{
    /**
     * Prevent branch-assigned users from reading or changing workspace-wide
     * resources that do not yet have a reliable branch ownership relation.
     */
    public function assert(
        int $tenantId,
        int $workspaceId,
        int $userId,
        string $role,
        bool $forWrite = false,
    ): void {
        if (in_array($role, ['owner', 'admin', 'manager'], true)) {
            return;
        }

        $assignmentQuery = DB::table('branch_memberships as memberships')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'memberships.branch_id')
                    ->on('branches.tenant_id', '=', 'memberships.tenant_id')
                    ->on('branches.workspace_id', '=', 'memberships.workspace_id');
            })
            ->where('memberships.tenant_id', $tenantId)
            ->where('memberships.workspace_id', $workspaceId)
            ->where('memberships.user_id', $userId)
            ->where('memberships.status', 'active')
            ->where('branches.status', 'active');

        if ($forWrite && DB::transactionLevel() > 0) {
            $assignmentQuery->lockForUpdate();
        }

        $hasActiveBranchAssignment = $assignmentQuery->first() !== null;

        if ($hasActiveBranchAssignment) {
            throw new AuthorizationException(
                'این قابلیت داده‌های کل فضای کاری را پوشش می‌دهد و برای اعضای محدود به شعبه هنوز قابل استفاده نیست.'
            );
        }
    }
}
