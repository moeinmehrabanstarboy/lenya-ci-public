<?php

namespace App\Services\Workspaces;

use App\Models\Organization;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;

final class ReadWorkspaceOrganizationSummary
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceAuthorization $authorization,
    ) {}

    /** @return array{name: string, business_type: string, country_code: string, timezone: string, currency: string, status: string} */
    public function execute(Workspace $workspace, User $actor): array
    {
        $tenant = $this->currentTenant->require();

        $this->authorization->assertCanManage($workspace, $tenant, $actor);

        $organization = Organization::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->firstOrFail();

        return [
            'name' => (string) $organization->name,
            'business_type' => (string) $organization->business_type,
            'country_code' => (string) $organization->country_code,
            'timezone' => (string) $organization->timezone,
            'currency' => (string) $organization->currency,
            'status' => (string) $organization->status,
        ];
    }
}
