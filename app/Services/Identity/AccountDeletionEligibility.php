<?php

namespace App\Services\Identity;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class AccountDeletionEligibility
{
    /**
     * Return stable, non-sensitive reason codes explaining why an account
     * cannot be physically removed without orphaning Tenant/Workspace history.
     *
     * @return array<string, bool>
     */
    public function blockers(User $user): array
    {
        $userId = (int) $user->getKey();

        return [
            'account_disabled' => $user->disabled_at !== null,
            'tenant_membership_history' => DB::table('tenant_user')
                ->where('user_id', $userId)
                ->exists(),
            'workspace_membership_history' => DB::table('workspace_user')
                ->where('user_id', $userId)
                ->exists(),
            'branch_membership_history' => DB::table('branch_memberships')
                ->where('user_id', $userId)
                ->exists(),
            'tenant_ownership_or_creation' => DB::table('tenants')
                ->where(static function ($query) use ($userId): void {
                    $query->where('created_by', $userId)
                        ->orWhere('personal_owner_id', $userId);
                })
                ->exists(),
        ];
    }

    public function isEligible(User $user): bool
    {
        foreach ($this->blockers($user) as $blocked) {
            if ($blocked) {
                return false;
            }
        }

        return true;
    }
}
