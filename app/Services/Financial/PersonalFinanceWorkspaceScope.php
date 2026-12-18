<?php

namespace App\Services\Financial;

use App\Models\Tenant;
use App\Models\User;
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
        $personal = $tenant->personalWorkspace()->firstOrFail();

        $businesses = DB::table('workspaces')
            ->join('workspace_user as memberships', function ($join): void {
                $join->on('memberships.workspace_id', '=', 'workspaces.id')
                    ->on('memberships.tenant_id', '=', 'workspaces.tenant_id');
            })
            ->where('workspaces.tenant_id', $tenant->getKey())
            ->where('workspaces.type', 'business')
            ->whereNull('workspaces.archived_at')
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
