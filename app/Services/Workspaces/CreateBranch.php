<?php

namespace App\Services\Workspaces;

use App\Models\Branch;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateBranch
{
    public function __construct(
        private readonly CurrentTenant $currentTenant
    ) {
    }

    public function execute(
        Workspace $workspace,
        array $data
    ): Branch {
        $tenant = $this->currentTenant->require();

        abort_unless(
            (int) $workspace->tenant_id === (int) $tenant->id,
            403,
            'You cannot create a branch outside the active tenant.'
        );

        abort_unless(
            $workspace->isBusiness(),
            422,
            'Branches can only be created for business workspaces.'
        );

        $organization = $workspace->organization;

        if (!$organization) {
            throw ValidationException::withMessages([
                'workspace' => 'The workspace does not have an organization.',
            ]);
        }

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $organization,
            $data
        ): Branch {
            $isMain = (bool) ($data['is_main'] ?? false);

            if ($isMain) {
                Branch::query()
                    ->where('workspace_id', $workspace->id)
                    ->update([
                        'is_main' => false,
                    ]);
            }

            return Branch::create([
                'tenant_id' => $tenant->id,
                'workspace_id' => $workspace->id,
                'organization_id' => $organization->id,
                'name' => $data['name'],
                'code' => $data['code'] ?? null,
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'] ?? null,
                'country_code' => $data['country_code'] ?? null,
                'province' => $data['province'] ?? null,
                'city' => $data['city'] ?? null,
                'address' => $data['address'] ?? null,
                'postal_code' => $data['postal_code'] ?? null,
                'is_main' => $isMain,
                'status' => $data['status'] ?? 'active',
            ]);
        });
    }
}