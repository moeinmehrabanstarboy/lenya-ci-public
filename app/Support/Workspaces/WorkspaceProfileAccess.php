<?php

namespace App\Support\Workspaces;

use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;

final class WorkspaceProfileAccess
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly EntitlementService $entitlements,
    ) {
    }

    /**
     * Resolve the profile from the persisted Workspace profile, falling back
     * only to the six canonical commercial business types for legacy rows.
     *
     * @return array<string, mixed>
     */
    public function profile(Workspace $workspace): array
    {
        if (! $workspace->isBusiness()) {
            throw new AuthorizationException('This module requires a business workspace.');
        }

        $profileId = $workspace->workspace_profile;

        if (! is_string($profileId) || $profileId === '') {
            $businessType = $workspace->organization()->value('business_type');
            $profileId = WorkspaceProfileCatalog::profileForBusinessType(
                is_string($businessType) ? $businessType : null,
            );
        }

        $profile = WorkspaceProfileCatalog::find($profileId);

        if ($profile === null) {
            throw new AuthorizationException('The workspace profile is not supported.');
        }

        return $profile;
    }

    public function assertFamily(Workspace $workspace, string $family): void
    {
        $profile = $this->profile($workspace);

        if (($profile['family'] ?? null) !== $family) {
            throw new AuthorizationException(
                'The selected workspace profile does not support this activity family.'
            );
        }
    }

    /**
     * Allow a shared route only when at least one explicitly listed module
     * is permitted by both the selected profile and the active subscription.
     *
     * @param  list<string>  $modules
     */
    public function assertSupportsAnyModule(Workspace $workspace, array $modules): void
    {
        foreach ($modules as $module) {
            if (! is_string($module) || $module === '') {
                continue;
            }

            try {
                $this->assertSupportsModule($workspace, $module);

                return;
            } catch (AuthorizationException) {
                // A shared endpoint may serve more than one profile module;
                // continue until one module is licensed by both layers.
            }
        }

        throw new AuthorizationException(
            'The selected workspace profile or subscription does not support this route.'
        );
    }

    public function assertSupportsModule(Workspace $workspace, string $module): void
    {
        $profile = $this->profile($workspace);

        if (! in_array($module, $profile['modules'] ?? [], true)) {
            throw new AuthorizationException(
                'The selected workspace profile does not support this module.'
            );
        }

        if ($this->currentTenant->id() !== (int) $workspace->tenant_id) {
            throw new AuthorizationException(
                'The active Tenant does not match the module workspace.'
            );
        }

        $snapshot = $this->entitlements->snapshotForTenant(
            $this->currentTenant->require(),
        );
        $moduleEntitlement = $snapshot['features']['workspace_modules'] ?? null;

        // Existing legacy plans predate module entitlements. Their established
        // access remains compatible; all new published plans carry an explicit
        // module allow-list and fail closed when it is malformed or excludes
        // the requested module.
        if ($moduleEntitlement === null) {
            return;
        }

        $licensedModules = $moduleEntitlement['modules'] ?? null;

        if (! is_array($licensedModules)
            || ! array_is_list($licensedModules)
            || ! in_array($module, $licensedModules, true)) {
            throw new AuthorizationException(
                'The active subscription does not include this workspace module.'
            );
        }
    }
}
