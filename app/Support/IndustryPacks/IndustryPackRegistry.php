<?php

namespace App\Support\IndustryPacks;

use App\Support\Workspaces\WorkspaceProfileCatalog;
use InvalidArgumentException;

final class IndustryPackRegistry
{
    /** @var array<string, IndustryPackManifest>|null */
    private ?array $manifests = null;

    /**
     * Return the server-owned manifests mapped from the legacy profile catalogue.
     *
     * @return array<string, IndustryPackManifest>
     */
    public function all(): array
    {
        if ($this->manifests !== null) {
            return $this->manifests;
        }

        $manifests = [];
        $version = (string) config('industry-packs.pack_version', '1.0.0');
        $minimumPlatformVersion = (string) config('industry-packs.minimum_platform_version', '1.0.0');

        foreach (WorkspaceProfileCatalog::all() as $profileId => $profile) {
            $modules = array_values($profile['modules'] ?? []);
            // Branch management is optional for single-location businesses;
            // every other existing profile capability remains required.
            $optionalModules = in_array('branches', $modules, true) ? ['branches'] : [];
            $requiredModules = array_values(array_diff($modules, $optionalModules));
            $primaryModule = (string) ($profile['primary_module'] ?? '');
            $contributions = IndustryPackContributionCatalog::forModules($modules);
            $settingsSchema = match ($profile['workflow_domain'] ?? null) {
                'distribution' => 'distribution.operations',
                'food_retail' => 'food_retail.traceability',
                'bakery_grains' => 'bakery_grains.production',
                'auto_service' => 'auto_service.operations',
                'sports_facility' => 'sports_facility.operations',
                'beauty_clinic' => 'beauty_clinic.appointments',
                'wood_mdf' => 'wood_mdf.production',
                'recycling' => 'recycling.traceability',
                'hair_salon' => 'hair_salon.appointments',
                'property_agency' => 'property_agency.pipeline',
                'medical_practice' => 'medical_practice.administrative_appointments',
                'car_wash' => 'car_wash.operations',
                'after_sales' => 'after_sales.operations',
                'stone_processing' => 'stone_processing.operations',
                'print_service' => 'print_service.operations',
                'hvac_service' => 'hvac_service.operations',
                'catering_service' => 'catering_service.operations',
                'general_manufacturing' => 'general_manufacturing.production',
                'contracting_projects' => 'contracting_projects.workflow',
                'insurance_agency' => 'insurance_agency.administration',
                'insurance_agency' => 'insurance_agency.policies',
                default => in_array('rental', $modules, true)
                    ? 'rental.operations'
                    : 'workspace.reporting_preferences',
            };

            $manifest = IndustryPackManifest::fromArray([
                'id' => $profileId,
                'profile_id' => $profileId,
                'version' => $version,
                'name' => (string) $profile['name'],
                'name_en' => (string) $profile['name_en'],
                'family' => (string) $profile['family'],
                'description' => (string) $profile['description'],
                'required_modules' => $requiredModules,
                'optional_modules' => $optionalModules,
                'dependencies' => [],
                'capabilities' => array_map(
                    static fn (string $module): string => 'module.'.$module,
                    $modules,
                ),
                'routes' => $contributions['routes'],
                'navigation' => $contributions['navigation'],
                'dashboard' => $primaryModule !== '' ? 'module.'.$primaryModule : null,
                'permissions' => $contributions['permissions'],
                'roles' => $contributions['roles'],
                'role_permissions' => $contributions['role_permissions'],
                'reports' => $contributions['reports'],
                'settings_schema' => $settingsSchema,
                'onboarding_guide' => 'workspace.setup',
                'min_platform_version' => $minimumPlatformVersion,
                'status' => $profileId === 'commercial.legacy' ? 'compatibility' : 'active',
            ]);

            $manifests[$manifest->id()] = $manifest;
        }

        $this->assertDependenciesResolve($manifests);

        return $this->manifests = $manifests;
    }

    public function find(string $packId): ?IndustryPackManifest
    {
        return $this->all()[$packId] ?? null;
    }

    public function forProfile(string $profileId): IndustryPackManifest
    {
        $manifest = $this->find($profileId);

        if ($manifest === null) {
            throw new InvalidArgumentException('No industry pack is registered for the selected Workspace profile.');
        }

        return $manifest;
    }

    /**
     * Validate the complete dependency graph and reject missing packs or cycles.
     *
     * @param  array<string, IndustryPackManifest>  $manifests
     */
    private function assertDependenciesResolve(array $manifests): void
    {
        $visiting = [];
        $visited = [];

        $visit = function (string $packId) use (&$visit, &$visiting, &$visited, $manifests): void {
            if (isset($visited[$packId])) {
                return;
            }

            if (isset($visiting[$packId])) {
                throw new InvalidArgumentException('Industry pack dependencies contain a cycle.');
            }

            $manifest = $manifests[$packId] ?? null;

            if (! $manifest) {
                throw new InvalidArgumentException('Industry pack dependency references an unknown pack.');
            }

            $visiting[$packId] = true;

            foreach ($manifest->dependencies() as $dependency) {
                $dependencyManifest = $manifests[$dependency['id']] ?? null;

                if (! $dependencyManifest
                    || ! IndustryPackManifest::dependencyAllowsVersion(
                        $dependency,
                        $dependencyManifest->version(),
                    )) {
                    throw new InvalidArgumentException('Industry pack dependency version is missing or incompatible.');
                }

                $visit($dependency['id']);
            }

            unset($visiting[$packId]);
            $visited[$packId] = true;
        };

        foreach (array_keys($manifests) as $packId) {
            $visit($packId);
        }
    }
}
