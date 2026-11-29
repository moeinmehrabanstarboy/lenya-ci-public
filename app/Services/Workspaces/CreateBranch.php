<?php

namespace App\Services\Workspaces;

use App\Models\Branch;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateBranch
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceAuthorization $authorization
    ) {
    }

    public function execute(
        Workspace $workspace,
        User $user,
        array $data
    ): Branch {
        $tenant = $this->currentTenant->require();

        $this->authorization->assertCanManage(
            $workspace,
            $tenant,
            $user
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
                    ->update(['is_main' => false]);
            }

            return Branch::create([
                'tenant_id' => $tenant->id,
                'workspace_id' => $workspace->id,
                'organization_id' => $organization->id,
                'name' => $data['name'],
                'code' => $data['code'],
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'] ?? null,
                'country_code' => $data['country_code'] ?? 'IR',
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