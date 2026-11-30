<?php

namespace App\Services\Workspaces;

use App\Models\Organization;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Support\Facades\DB;

class UpdateOrganization
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
    ) {
    }

    public function execute(
        Organization $organization,
        User $user,
        array $data
    ): Organization {
        $tenant = $this->currentTenant->require();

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
            $tenant,
            $user,
            $updates,
        ): Organization {
            $workspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($organization->workspace_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage(
                $workspace,
                $tenant,
                $user
                $user,
                true,
            );

            $lockedOrganization = Organization::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey($organization->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $lockedOrganization->fill($updates);
            $changedFields = array_keys($lockedOrganization->getDirty());

            if ($changedFields === []) {
                return $lockedOrganization;
            }

            $lockedOrganization->save();

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $user,
                'workspace.organization.updated',
                (int) $lockedOrganization->getKey(),
                ['changed_fields' => $changedFields],
            );

            return $lockedOrganization->refresh();
        });
    }
}
