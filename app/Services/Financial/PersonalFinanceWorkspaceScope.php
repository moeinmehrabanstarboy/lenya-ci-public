<?php

namespace App\Services\Financial;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class PersonalFinanceWorkspaceScope
{
    /**
     * Personal finance aggregates the personal workspace and business
     * workspaces where the same user has an active owner membership.
     *
     * @return array{workspaceIds: list<int>, workspaces: list<array{id:int,name:string,type:string}>, nameById: array<int,string>}
     */
    public function resolve(Tenant $tenant, User $actor): array
    {
        $accountIsEnabled = DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists();
        $hasActiveTenantMembership = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists();

        if (! $accountIsEnabled || ! $hasActiveTenantMembership) {
            throw new AuthorizationException(
                'عضویت فعال در Tenant برای مشاهده اطلاعات مالی شخصی لازم است.',
            );
        }

        $personal = $tenant->personalWorkspace()->firstOrFail();

        $businesses = DB::table('workspaces')
            ->join('workspace_user as memberships', function ($join): void {
                $join->on('memberships.workspace_id', '=', 'workspaces.id')
                    ->on('memberships.tenant_id', '=', 'workspaces.tenant_id');
            })
            ->where('workspaces.tenant_id', $tenant->getKey())
            ->join('tenant_user as tenant_memberships', function ($join): void {
                $join->on('tenant_memberships.tenant_id', '=', 'workspaces.tenant_id')
                    ->on('tenant_memberships.user_id', '=', 'memberships.user_id');
            })
            ->where('tenant_memberships.status', 'active')
            ->where('workspaces.type', 'business')
            ->where('memberships.user_id', $actor->getKey())
            ->where('memberships.status', 'active')
            ->where('memberships.role', 'owner')
            ->orderBy('workspaces.name')
            ->get(['workspaces.id', 'workspaces.name']);

        $workspaces = [[
            'id' => (int) $personal->getKey(),
            'name' => (string) $personal->name,
            'type' => 'personal',
        ]];

        foreach ($businesses as $business) {
            $workspaces[] = [
                'id' => (int) $business->id,
                'name' => (string) $business->name,
                'type' => 'business',
            ];
        }

        $nameById = [];
        foreach ($workspaces as $workspace) {
            $nameById[$workspace['id']] = $workspace['name'];
        }

        return [
            'workspaceIds' => array_values(array_unique(array_column($workspaces, 'id'))),
            'workspaces' => $workspaces,
            'nameById' => $nameById,
        ];
    }
}
