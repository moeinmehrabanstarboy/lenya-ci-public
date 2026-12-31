<?php

namespace App\Support\Workspaces;

use App\Models\Workspace;
use App\Support\IndustryPacks\IndustryPackRegistry;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class WorkspaceProfileAccess
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly EntitlementService $entitlements,
        private readonly IndustryPackRegistry $industryPacks,
    ) {}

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
        $manifest = $this->industryPacks->forProfile((string) $profile['id']);

        if ($manifest->family() !== $family) {
            throw new AuthorizationException(
                'The selected workspace profile does not support this activity family.'
            );
        }

        $this->assertIndustryPackIsActive($workspace, $profile);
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
        $this->authorizeModule($workspace, $module, true);
    }

    /**
     * Validate the same profile and plan constraints for a pending install or
     * reactivation without requiring the previous installation to be active.
     */
    public function assertSupportsModuleForInstallation(Workspace $workspace, string $module): void
    {
        $this->authorizeModule($workspace, $module, false);
    }

    private function authorizeModule(
        Workspace $workspace,
        string $module,
        bool $requireActiveInstallation,
    ): void
    {
        fwrite(STDERR, '[profile-access] start '.$module.PHP_EOL);
        $profile = $this->profile($workspace);
        fwrite(STDERR, '[profile-access] profile '.$module.' '.$profile['id'].PHP_EOL);

        $manifest = $this->industryPacks->forProfile((string) $profile['id']);
        fwrite(STDERR, '[profile-access] manifest '.$module.PHP_EOL);
        $manifestModules = [
            ...$manifest->requiredModules(),
            ...($manifest->toArray()['optional_modules'] ?? []),
        ];

        if (! in_array($module, $manifestModules, true)) {
            throw new AuthorizationException(
                'The selected workspace profile does not support this module.'
            );
        }

        if ($requireActiveInstallation) {
            $this->assertIndustryPackIsActive($workspace, $profile, $module);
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

        if (! is_array($licensedModules) || ! array_is_list($licensedModules)) {
            throw new AuthorizationException(
                'The active subscription does not include this workspace module.'
            );
        }

        if ($module === 'industry_workflows') {
            // Specialist workflows are the profile-specific UI layer over modules
            // the plan already licenses. Do not require a separate entitlement key
            // that older published plans could not have known about.
            $requiredProfileModules = array_values(array_diff(
                $manifest->requiredModules(),
                ['industry_workflows'],
            ));
            $missingProfileModules = array_values(array_diff($requiredProfileModules, $licensedModules));

            if ($missingProfileModules !== []) {
                throw new AuthorizationException(
                    'The active subscription does not include the required modules for this industry workflow.'
                );
            }

            return;
        }

        if (! in_array($module, $licensedModules, true)) {
            throw new AuthorizationException(
                'The active subscription does not include this workspace module.'
            );
        }
    }

    /**
     * A disabled or unknown installation state blocks new module access.
     * Missing rows remain compatible with workspaces created before the pack
     * engine was deployed or provisioned through a legacy integration.
     *
     * @param  array<string, mixed>  $profile
     */
    private function assertIndustryPackIsActive(
        Workspace $workspace,
        array $profile,
        ?string $module = null,
    ): void
    {
        $manifest = $this->industryPacks->forProfile((string) $profile['id']);

        if (! $manifest->isPlatformCompatible()) {
            throw new AuthorizationException(
                'The installed industry pack requires a newer platform version.'
            );
        }

        if ($this->currentTenant->id() !== (int) $workspace->tenant_id) {
            throw new AuthorizationException(
                'The active Tenant does not match the industry pack Workspace.'
            );
        }

        if (! Schema::hasTable('industry_pack_installations')) {
            return;
        }

        $installation = DB::table('industry_pack_installations')
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->where('pack_id', $profile['id'])
            ->first(['status', 'enabled_modules']);

        if ($installation === null) {
            return;
        }

        if ($installation->status !== 'active') {
            throw new AuthorizationException(
                'The industry pack installed for this Workspace is not active.'
            );
        }

        if ($module !== null && $installation->enabled_modules !== null) {
            $enabledModules = is_string($installation->enabled_modules)
                ? json_decode($installation->enabled_modules, true)
                : $installation->enabled_modules;

            if (! is_array($enabledModules)
                || ! array_is_list($enabledModules)
                || ! in_array($module, $enabledModules, true)) {
                throw new AuthorizationException(
                    'The selected optional module is not enabled for this Workspace.'
                );
            }
        }
    }
}
