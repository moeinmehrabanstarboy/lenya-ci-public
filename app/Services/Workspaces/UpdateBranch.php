<?php

namespace App\Services\Workspaces;

use App\Models\Branch;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Support\Facades\DB;

class UpdateBranch
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceAuthorization $authorization
    ) {
    }

    public function execute(
        Branch $branch,
        User $user,
        array $data
    ): Branch {
        $tenant = $this->currentTenant->require();

        abort_unless(
            (int) $branch->tenant_id === (int) $tenant->id,
            403,
            'You cannot modify a branch outside the active tenant.'
        );

        return DB::transaction(function () use (
            $branch,
            $tenant,
            $user,
            $data
        ): Branch {
            $workspace = Workspace::query()
                ->findOrFail($branch->workspace_id);

            $this->authorization->assertCanManage(
                $workspace,
                $tenant,
                $user
            );

            abort_unless(
                (int) $branch->organization_id === (int) $workspace->organization?->id,
                403,
                'Branch organization does not match its workspace.'
            );

            $allowedFields = [
                'name',
                'code',
                'phone',
                'email',
                'country_code',
                'province',
                'city',
                'address',
                'postal_code',
                'status',
                'is_main',
            ];

            $updates = array_intersect_key(
                $data,
                array_flip($allowedFields)
            );

            if (array_key_exists('is_main', $updates)) {
                $updates['is_main'] = (bool) $updates['is_main'];
            }

            if (($updates['is_main'] ?? false) === true) {
                Branch::query()
                    ->where('workspace_id', $workspace->id)
                    ->whereKeyNot($branch->id)
                    ->update(['is_main' => false]);
            }

            $branch->fill($updates);
            $branch->save();

            return $branch->refresh();
        });
    }
}