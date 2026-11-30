<?php

namespace App\Services\Workspaces;

use App\Models\Organization;
use App\Models\User;
use App\Support\Workspaces\WorkspaceAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;

class UpdateOrganization
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceAuthorization $authorization
    ) {
    }

    public function execute(
        Organization $organization,
        User $user,
        array $data
    ): Organization {
        $tenant = $this->currentTenant->require();

        $workspace = $organization->workspace;
        abort_unless($workspace, 404);

        $this->authorization->assertCanManage(
            $workspace,
            $tenant,
            $user
        );

        abort_unless(
            (int) $organization->tenant_id === (int) $tenant->id,
            403,
            'You cannot modify an organization outside the active tenant.'
        );

        $allowedFields = [
            'name',
            'legal_name',
            'business_type',
            'registration_number',
            'tax_id',
            'email',
            'phone',
            'website',
            'country_code',
            'province',
            'city',
            'address',
            'postal_code',
            'timezone',
            'currency',
            'status',
        ];

        $updates = array_intersect_key(
            $data,
            array_flip($allowedFields)
        );

        return DB::transaction(function () use (
            $organization,
            $updates
        ): Organization {
            $organization->fill($updates);
            $organization->save();

            return $organization->refresh();
        });
    }
}