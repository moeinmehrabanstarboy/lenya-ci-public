<?php

namespace App\Services\Identity;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class AccountDeletionEligibility
{
    /**
     * Physical deletion is limited to accounts with no retained Tenant,
     * Workspace, Branch membership history and no Tenant ownership/creator link.
     */
    public function canPhysicallyDelete(User $user): bool
    {
        $userId = (int) $user->getKey();

        $hasTenantMembershipHistory = DB::table('tenant_user')
            ->where('user_id', $userId)
            ->exists();
        $hasWorkspaceMembershipHistory = DB::table('workspace_user')
            ->where('user_id', $userId)
            ->exists();
        $hasBranchMembershipHistory = DB::table('branch_memberships')
            ->where('user_id', $userId)
            ->exists();
        $ownsOrCreatedTenant = DB::table('tenants')
            ->where(static function ($query) use ($userId): void {
                $query->where('created_by', $userId)
                    ->orWhere('personal_owner_id', $userId);
            })
            ->exists();

        return ! $hasTenantMembershipHistory
            && ! $hasWorkspaceMembershipHistory
            && ! $hasBranchMembershipHistory
            && ! $ownsOrCreatedTenant;
    }
}
