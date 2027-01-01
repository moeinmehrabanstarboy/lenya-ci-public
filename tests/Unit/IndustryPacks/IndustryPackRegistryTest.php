<?php

namespace Tests\Unit\IndustryPacks;

use App\Support\IndustryPacks\IndustryPackManifest;
use App\Support\IndustryPacks\IndustryPackRegistry;
use App\Support\IndustryPacks\IndustryPackSettingsSchemaRegistry;
use App\Support\Workspaces\OrganizationBusinessType;
use App\Support\Workspaces\WorkspacePermissionCatalog;
use App\Support\Workspaces\WorkspaceProfileCatalog;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class IndustryPackRegistryTest extends TestCase
{
    #[Test]
    public function registry_exposes_a_versioned_manifest_for_every_existing_workspace_profile(): void
    {
        $manifests = app(IndustryPackRegistry::class)->all();

        $this->assertSame(
            WorkspaceProfileCatalog::ids(),
            array_keys($manifests),
        );

        foreach ($manifests as $profileId => $manifest) {
            $this->assertSame($profileId, $manifest->id());
            $this->assertSame($profileId, $manifest->profileId());
            $this->assertSame('1.0.0', $manifest->version());
            $this->assertNotSame('', $manifest->hash());
        }

        $this->assertSame(
            'compatibility',
            $manifests['commercial.legacy']->toArray()['status'],
        );
    }



    #[Test]
    public function registry_distinguishes_active_packs_from_legacy_compatibility_profile(): void
    {
        $manifests = app(IndustryPackRegistry::class)->all();
        $statuses = array_map(
            static fn (IndustryPackManifest $manifest): string => (string) $manifest->toArray()['status'],
            $manifests,
        );
        $activeProfiles = array_keys(array_filter(
            $statuses,
            static fn (string $status): bool => $status === 'active',
        ));
        $compatibilityProfiles = array_keys(array_filter(
            $statuses,
            static fn (string $status): bool => $status === 'compatibility',
        ));

        $this->assertCount(count(WorkspaceProfileCatalog::ids()), $manifests);
        $this->assertCount(count(WorkspaceProfileCatalog::selectableIds()), $activeProfiles);
        $this->assertSame(['commercial.legacy'], $compatibilityProfiles);
    }

    #[Test]
    public function selectable_profiles_exclude_the_legacy_compatibility_entry(): void
    {
        $expected = array_values(array_diff(
            WorkspaceProfileCatalog::ids(),
            ['commercial.legacy'],
        ));

        $this->assertSame($expected, WorkspaceProfileCatalog::selectableIds());
        $this->assertSame($expected, array_keys(WorkspaceProfileCatalog::selectableProfiles()));
        $this->assertCount(count(WorkspaceProfileCatalog::ids()) - 1, WorkspaceProfileCatalog::selectableIds());
        $this->assertNotContains('commercial.legacy', WorkspaceProfileCatalog::selectableIds());
    }

    #[Test]
    public function registry_exposes_branches_as_an_optional_module_for_existing_business_profiles(): void
    {
        $manifests = app(IndustryPackRegistry::class)->all();

        foreach ($manifests as $manifest) {
            $this->assertContains('branches', $manifest->optionalModules());
            $this->assertNotContains('branches', $manifest->requiredModules());
        }
    }

    #[Test]
    public function every_selectable_profile_resolves_to_a_supported_organization_type(): void
    {
        $businessOptions = OrganizationBusinessType::options();
        $industrialTypes = WorkspaceProfileCatalog::industryTypes();
        $contractingTypes = WorkspaceProfileCatalog::contractingTypes();
        $seenBusinessTypes = [];
        $seenIndustrialTypes = [];
        $seenContractingTypes = [];

        foreach (WorkspaceProfileCatalog::selectableProfiles() as $profileId => $profile) {
            $this->assertArrayHasKey('family', $profile, $profileId);

            if ($profile['family'] === 'commercial') {
                $businessType = $profile['business_type'] ?? null;

                $this->assertIsString($businessType, $profileId);
                $this->assertArrayHasKey($businessType, $businessOptions, $profileId);
                $this->assertArrayNotHasKey('industry_type', $profile, $profileId);
                $this->assertArrayNotHasKey('contracting_type', $profile, $profileId);
                $seenBusinessTypes[] = $businessType;

                continue;
            }

            if ($profile['family'] === 'industrial') {
                $industryType = $profile['industry_type'] ?? null;

                $this->assertIsString($industryType, $profileId);
                $this->assertContains($industryType, $industrialTypes, $profileId);
                $this->assertArrayNotHasKey('business_type', $profile, $profileId);
                $this->assertArrayNotHasKey('contracting_type', $profile, $profileId);
                $seenIndustrialTypes[] = $industryType;

                continue;
            }

            if ($profile['family'] === 'contracting') {
                $contractingType = $profile['contracting_type'] ?? null;

                $this->assertIsString($contractingType, $profileId);
                $this->assertContains($contractingType, $contractingTypes, $profileId);
                $this->assertArrayNotHasKey('business_type', $profile, $profileId);
                $this->assertArrayNotHasKey('industry_type', $profile, $profileId);
                $seenContractingTypes[] = $contractingType;

                continue;
            }

            $this->fail($profileId.' has an unsupported Workspace profile family.');
        }

        $this->assertEqualsCanonicalizing(array_keys($businessOptions), $seenBusinessTypes);
        $this->assertEqualsCanonicalizing($industrialTypes, $seenIndustrialTypes);
        $this->assertEqualsCanonicalizing($contractingTypes, $seenContractingTypes);
    }

    #[Test]
    public function manifest_accepts_bounded_semantic_version_dependency_ranges(): void
    {
        $manifest = app(IndustryPackRegistry::class)
            ->forProfile('commercial.retail')
            ->toArray();
        $manifest['dependencies'] = [[
            'id' => 'commercial.restaurant',
            'minimum_version' => '1.0.0',
            'maximum_version' => '2.0.0',
        ]];

        $parsed = IndustryPackManifest::fromArray($manifest);

        $this->assertTrue(IndustryPackManifest::dependencyAllowsVersion(
            $parsed->dependencies()[0],
            '1.5.0',
        ));
        $this->assertFalse(IndustryPackManifest::dependencyAllowsVersion(
            $parsed->dependencies()[0],
            '2.0.0',
        ));
    }

    #[Test]
    public function manifest_accepts_exact_semantic_version_dependencies(): void
    {
        $manifest = app(IndustryPackRegistry::class)
            ->forProfile('commercial.retail')
            ->toArray();
        $manifest['dependencies'] = [[
            'id' => 'commercial.restaurant',
            'version' => '1.5.0',
        ]];

        $parsed = IndustryPackManifest::fromArray($manifest);

        $this->assertSame('1.5.0', $parsed->dependencies()[0]['version']);
        $this->assertTrue(IndustryPackManifest::dependencyAllowsVersion(
            $parsed->dependencies()[0],
            '1.5.0',
        ));
        $this->assertFalse(IndustryPackManifest::dependencyAllowsVersion(
            $parsed->dependencies()[0],
            '1.5.1',
        ));
    }

    #[Test]
    public function manifest_rejects_malformed_semantic_version_dependencies(): void
    {
        $manifest = app(IndustryPackRegistry::class)
            ->forProfile('commercial.retail')
            ->toArray();
        $manifest['dependencies'] = [[
            'id' => 'commercial.restaurant',
            'version' => '1.5',
        ]];

        $this->expectException(InvalidArgumentException::class);

        IndustryPackManifest::fromArray($manifest);
    }

    #[Test]
    public function manifest_rejects_unregistered_settings_schema_ids(): void
    {
        $manifest = app(IndustryPackRegistry::class)
            ->forProfile('commercial.retail')
            ->toArray();
        $manifest['settings_schema'] = 'workspace.unknown_settings';

        $this->expectException(InvalidArgumentException::class);

        IndustryPackManifest::fromArray($manifest);
    }

    #[Test]
    public function server_owned_settings_schema_registry_exposes_only_bounded_data_fields(): void
    {
        $schema = IndustryPackSettingsSchemaRegistry::find('workspace.reporting_preferences');

        $this->assertSame(
            ['default_period', 'compare_previous_period'],
            array_keys($schema['fields']),
        );
        $this->assertSame(
            [
                'workspace.reporting_preferences',
                'rental.operations',
                'distribution.operations',
                'food_retail.traceability',
                'bakery_grains.production',
                'auto_service.operations',
                'sports_facility.operations',
                'beauty_clinic.appointments',
                'wood_mdf.production',
                'recycling.traceability',
                'hair_salon.appointments',
                'property_agency.pipeline',
                'medical_practice.administrative_appointments',
                'car_wash.operations',
                'after_sales.operations',
                'stone_processing.operations',
                'print_service.operations',
                'hvac_service.operations',
                'catering_service.operations',
                'general_manufacturing.production',
                'contracting_projects.workflow',
                'insurance_agency.administration',
            ],
            IndustryPackSettingsSchemaRegistry::ids(),
        );
    }


    #[Test]
    public function settings_schema_applies_defaults_and_rejects_unknown_or_invalid_values(): void
    {
        $defaults = IndustryPackSettingsSchemaRegistry::defaults('workspace.reporting_preferences');

        $this->assertSame('month', $defaults['default_period']);
        $this->assertFalse($defaults['compare_previous_period']);

        $this->assertSame(
            ['default_period' => 'quarter', 'compare_previous_period' => true],
            IndustryPackSettingsSchemaRegistry::normalize(
                'workspace.reporting_preferences',
                ['default_period' => 'quarter', 'compare_previous_period' => true],
            ),
        );

        try {
            IndustryPackSettingsSchemaRegistry::normalize(
                'workspace.reporting_preferences',
                ['default_period' => 'year'],
            );
            $this->fail('An enum value outside the schema must be rejected.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }

        try {
            IndustryPackSettingsSchemaRegistry::normalize(
                'workspace.reporting_preferences',
                ['default_period' => null],
            );
            $this->fail('An explicit null must not be silently replaced by the field default.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }

        $this->expectException(InvalidArgumentException::class);

        IndustryPackSettingsSchemaRegistry::normalize(
            'workspace.reporting_preferences',
            ['unknown_setting' => true],
        );
    }

    #[Test]
    public function registry_keeps_incompatible_packs_loadable_but_marks_them_unavailable(): void
    {
        config(['industry-packs.platform_version' => '1.0.0']);

        $manifestData = app(IndustryPackRegistry::class)
            ->forProfile('commercial.retail')
            ->toArray();
        $manifestData['min_platform_version'] = '2.0.0';

        $manifest = IndustryPackManifest::fromArray($manifestData);

        $this->assertFalse($manifest->isPlatformCompatible());
        $this->assertTrue($manifest->isPlatformCompatible('2.0.0'));
        $this->assertCount(
            count(WorkspaceProfileCatalog::ids()),
            app(IndustryPackRegistry::class)->all(),
        );
    }

    #[Test]
    public function manifest_rejects_duplicate_dependencies(): void
    {
        $manifest = app(IndustryPackRegistry::class)
            ->forProfile('commercial.retail')
            ->toArray();
        $manifest['dependencies'] = [
            ['id' => 'commercial.retail', 'version' => '1.0.0'],
            ['id' => 'commercial.retail', 'version' => '1.0.0'],
        ];

        $this->expectException(InvalidArgumentException::class);

        IndustryPackManifest::fromArray($manifest);
    }



    #[Test]
    public function manifest_permissions_are_all_assignable_by_the_workspace_role_catalogue(): void
    {
        $assignable = app(WorkspacePermissionCatalog::class)->assignableKeys();
        $manifests = app(IndustryPackRegistry::class)->all();

        foreach ($manifests as $manifest) {
            $this->assertSame(
                [],
                array_values(array_diff($manifest->toArray()['permissions'], $assignable)),
                "Manifest [{$manifest->id()}] must only reference assignable permissions.",
            );
        }
    }

    #[Test]
    public function manifest_publishes_role_specific_permissions_from_the_existing_workspace_policy(): void
    {
        $manifest = app(IndustryPackRegistry::class)
            ->forProfile('commercial.retail')
            ->toArray();

        $this->assertSame($manifest['roles'], array_keys($manifest['role_permissions']));
        $this->assertSame($manifest['permissions'], $manifest['role_permissions']['owner']);
        $this->assertSame($manifest['permissions'], $manifest['role_permissions']['admin']);
        $this->assertContains('store.manage', $manifest['role_permissions']['manager']);
        $this->assertContains('store.view', $manifest['role_permissions']['member']);
        $this->assertNotContains('store.manage', $manifest['role_permissions']['member']);

        foreach ($manifest['role_permissions'] as $role => $permissions) {
            $this->assertSame(
                [],
                array_values(array_diff($permissions, $manifest['permissions'])),
                "Role [{$role}] cannot receive permissions outside this pack.",
            );
        }
    }

    #[Test]
    public function manifest_accepts_role_permission_order_without_changing_the_permission_set(): void
    {
        $manifest = app(IndustryPackRegistry::class)
            ->forProfile('commercial.retail')
            ->toArray();

        foreach ($manifest['role_permissions'] as $role => $permissions) {
            $manifest['role_permissions'][$role] = array_reverse($permissions);
        }

        $validated = IndustryPackManifest::fromArray($manifest);

        $this->assertSame(
            $manifest['role_permissions']['member'],
            $validated->toArray()['role_permissions']['member'],
        );
    }

    #[Test]
    public function manifest_rejects_role_permissions_outside_the_server_owned_role_matrix(): void
    {
        $manifest = app(IndustryPackRegistry::class)
            ->forProfile('commercial.retail')
            ->toArray();
        $manifest['role_permissions']['member'][] = 'store.manage';

        $this->expectException(InvalidArgumentException::class);

        IndustryPackManifest::fromArray($manifest);
    }

    #[Test]
    public function every_manifest_route_contribution_resolves_to_an_existing_named_route(): void
    {
        $routeNames = collect(app(IndustryPackRegistry::class)->all())
            ->flatMap(static fn ($manifest): array => $manifest->toArray()['routes'])
            ->unique()
            ->values();

        $this->assertNotEmpty($routeNames);

        foreach ($routeNames as $routeName) {
            $this->assertTrue(
                Route::has($routeName),
                "Industry Pack contribution [{$routeName}] must resolve to a registered Laravel route.",
            );
        }
    }

    #[Test]
    public function manifest_rejects_route_contributions_outside_the_server_owned_catalogue(): void
    {
        $manifest = app(IndustryPackRegistry::class)
            ->forProfile('commercial.retail')
            ->toArray();
        $manifest['routes'][] = 'admin.secrets.dump';

        $this->expectException(InvalidArgumentException::class);

        IndustryPackManifest::fromArray($manifest);
    }

    #[Test]
    public function manifest_rejects_unknown_executable_or_unregistered_fields(): void
    {
        $manifest = app(IndustryPackRegistry::class)
            ->forProfile('commercial.retail')
            ->toArray();
        $manifest['runtime_code'] = 'return true;';

        $this->expectException(InvalidArgumentException::class);

        IndustryPackManifest::fromArray($manifest);
    }

    #[Test]
    public function manifest_rejects_modules_outside_the_selected_profile(): void
    {
        $manifest = app(IndustryPackRegistry::class)
            ->forProfile('commercial.retail')
            ->toArray();
        $manifest['required_modules'] = ['manufacturing'];

        $this->expectException(InvalidArgumentException::class);

        IndustryPackManifest::fromArray($manifest);
    }

    #[Test]
    public function manifest_rejects_duplicate_or_malformed_capability_identifiers(): void
    {
        $manifest = app(IndustryPackRegistry::class)
            ->forProfile('commercial.retail')
            ->toArray();
        $manifest['capabilities'] = ['catalog.read', 'catalog.read'];

        $this->expectException(InvalidArgumentException::class);

        IndustryPackManifest::fromArray($manifest);
    }
}
