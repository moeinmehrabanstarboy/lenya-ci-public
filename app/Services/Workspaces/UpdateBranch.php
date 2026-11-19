<?php

namespace App\Services\Workspaces;

use App\Models\Branch;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;

class UpdateBranch
{
    public function __construct(
        private readonly CurrentTenant $currentTenant
    ) {
    }

    public function execute(
        Branch $branch,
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
            $data
        ): Branch {
            $workspace = Workspace::query()
                ->findOrFail($branch->workspace_id);

            abort_unless(
                $workspace->isBusiness(),
                422,
                'Branches can only belong to business workspaces.'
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

            if (($updates['is_main'] ?? false) === true) {
                Branch::query()
                    ->where('workspace_id', $workspace->id)
                    ->whereKeyNot($branch->id)
                    ->update([
                        'is_main' => false,
                    ]);
            }

            $branch->fill($updates);
            $branch->save();

            return $branch->refresh();
        });
    }
}