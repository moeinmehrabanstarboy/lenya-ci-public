<?php

namespace Tests\Unit\IndustryPacks;

use App\Support\IndustryPacks\IndustryPackContributionCatalog;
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
            $this->assertSame((string) config('industry-packs.pack_version'), $manifest->version());
            $this->assertNotSame('', $manifest->hash());
        }

        $this->assertSame(
            'compatibility',
            $manifests['commercial.legacy']->toArray()['status'],
        );
    }

    #[Test]
    public function finance_contribution_exposes_fixed_asset_register_export_as_a_report_route(): void
    {
        $contribution = IndustryPackContributionCatalog::forModules(['finance']);

        $this->assertContains('workspaces.fixed-assets.export', $contribution['routes']);
        $this->assertContains('workspaces.fixed-assets.export', $contribution['reports']);
    }

    #[Test]
    public function store_purchase_payment_routes_require_store_profile_and_operations_finance_modules(): void
    {
        foreach ([
            'workspaces.store.purchase-payments.index',
            'workspaces.store.purchase-payments.store',
        ] as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);

            $this->assertNotNull($route, "Store purchase payment route [{$routeName}] must exist.");
            $middleware = $route->gatherMiddleware();

            $this->assertContains(
                'workspace.profile:commercial,store',
                $middleware,
                "Store purchase payment route [{$routeName}] must enforce the Store profile gate.",
            );

            foreach (['operations', 'finance'] as $module) {
                $this->assertContains(
                    'workspace.module:'.$module,
                    $middleware,
                    "Store purchase payment route [{$routeName}] must require the [{$module}] module.",
                );
            }
        }
    }

    #[Test]
    public function retail_profile_requires_all_modules_used_by_store_purchase_payments(): void
    {
        $manifest = app(IndustryPackRegistry::class)->forProfile('commercial.retail');

        foreach (['store', 'operations', 'finance'] as $module) {
            $this->assertContains(
                $module,
                $manifest->requiredModules(),
                "The retail Industry Pack must require [{$module}] for purchase-payment access.",
            );
        }
    }

    #[Test]
    public function loyalty_and_api_token_routes_require_the_operations_workspace_module(): void
    {
        $routeNames = [
            'workspaces.loyalty.index',
            'workspaces.loyalty.program.update',
            'workspaces.loyalty.tiers.store',
            'workspaces.loyalty.memberships.store',
            'workspaces.loyalty.memberships.status',
            'workspaces.loyalty.members.show',
            'workspaces.loyalty.rewards.store',
            'workspaces.loyalty.rewards.status',
            'workspaces.loyalty.campaigns.store',
            'workspaces.loyalty.campaigns.activate',
            'workspaces.loyalty.campaigns.cancel',
            'workspaces.loyalty.sales.rewards.redeem',
            'workspaces.api-tokens.index',
            'workspaces.api-tokens.store',
            'workspaces.api-tokens.destroy',
            'workspaces.sms.index',
            'workspaces.sms.settings',
            'workspaces.sms.templates.store',
            'workspaces.sms.templates.update',
            'workspaces.sms.templates.status',
            'workspaces.sms.consent',
            'workspaces.sms.send',
            'workspaces.sms.send-bulk',
            'workspaces.webhooks.index',
            'workspaces.webhooks.store',
            'workspaces.webhooks.activate',
            'workspaces.webhooks.rotate-secret',
            'workspaces.webhooks.destroy',
            'workspaces.webhooks.deliveries.retry',
        ];

        $catalogueRoutes = IndustryPackContributionCatalog::forModules(['operations'])['routes'];

        foreach ($routeNames as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);

            $this->assertNotNull($route, "Operations route [{$routeName}] must exist.");
            $this->assertContains($routeName, $catalogueRoutes);
            $this->assertContains(
                'workspace.module:operations',
                $route->gatherMiddleware(),
                "Operations route [{$routeName}] must enforce the Operations module entitlement.",
            );
        }
    }

    #[Test]
    public function every_finance_route_contribution_requires_the_finance_workspace_module(): void
    {
        $routeNames = IndustryPackContributionCatalog::forModules(['finance'])['routes'];
        $routeNames = array_values(array_filter(
            $routeNames,
            static fn (string $routeName): bool => ! str_starts_with($routeName, 'workspaces.loyalty.'),
        ));

        // Loyalty is a separate business-wide contribution. These legacy
        // finance mutation/export endpoints are not yet represented in the pack
        // registry but still require the Finance module gate.
        $routeNames = array_values(array_unique([
            ...$routeNames,
            'workspaces.financial-accounts.store',
            'workspaces.financial-accounts.update',
            'workspaces.financial-accounts.status',
            'workspaces.financial-reports.export',
            'workspaces.budgets.store',
            'workspaces.budgets.status',
            'workspaces.ledger.store',
            'workspaces.ledger.reverse',
            'workspaces.financial-categories.store',
            'workspaces.financial-categories.status',
            'workspaces.cost-centers.store',
            'workspaces.cost-centers.status',
        ]));

        foreach ($routeNames as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);

            $this->assertNotNull($route, "Finance route [{$routeName}] must exist.");
            $this->assertContains(
                'workspace.module:finance',
                $route->gatherMiddleware(),
                "Finance route [{$routeName}] must enforce the Finance module entitlement.",
            );
        }
    }

    #[Test]
    public function industry_workflow_contribution_exposes_all_registered_operational_routes(): void
    {
        $contribution = IndustryPackContributionCatalog::forModules(['industry_workflows']);

        $routeNames = [
            'workspaces.industry-workflows.entry',
            'workspaces.industry-workflows.show',
            'workspaces.industry-workflows.items.store',
            'workspaces.industry-workflows.items.update-details',
            'workspaces.industry-workflows.items.update-delivery-lines',
            'workspaces.industry-workflows.items.transition',
            'workspaces.industry-workflows.reports',
            'workspaces.industry-workflows.reports.export',
            'workspaces.industry-workflows.distribution-delivery-lines.export',
            'workspaces.industry-workflows.distribution-fulfilment.export',
            'workspaces.industry-workflows.recycling-evidence.export',
            'workspaces.industry-workflows.bakery-evidence.export',
            'workspaces.industry-workflows.wood-mdf-evidence.export',
            'workspaces.industry-workflows.medical-administration.export',
            'workspaces.industry-workflows.beauty-evidence.export',
            'workspaces.industry-workflows.insurance-evidence.export',
            'workspaces.industry-workflows.sports-evidence.export',
            'workspaces.industry-workflows.auto-service-evidence.export',
            'workspaces.industry-workflows.after-sales-evidence.export',
        ];

        foreach ($routeNames as $routeName) {
            $this->assertContains($routeName, $contribution['routes']);
            $route = Route::getRoutes()->getByName($routeName);

            $this->assertNotNull($route, "Industry Pack route [{$routeName}] must exist.");
            $this->assertContains(
                'workspace.module:industry_workflows',
                $route->middleware(),
                "Industry Pack route [{$routeName}] must enforce the profile module entitlement.",
            );
        }

        $reportRoutes = [
            'workspaces.industry-workflows.reports',
            'workspaces.industry-workflows.reports.export',
            'workspaces.industry-workflows.distribution-delivery-lines.export',
            'workspaces.industry-workflows.distribution-fulfilment.export',
            'workspaces.industry-workflows.recycling-evidence.export',
            'workspaces.industry-workflows.bakery-evidence.export',
            'workspaces.industry-workflows.wood-mdf-evidence.export',
            'workspaces.industry-workflows.medical-administration.export',
            'workspaces.industry-workflows.beauty-evidence.export',
            'workspaces.industry-workflows.insurance-evidence.export',
            'workspaces.industry-workflows.sports-evidence.export',
            'workspaces.industry-workflows.auto-service-evidence.export',
            'workspaces.industry-workflows.after-sales-evidence.export',
        ];

        foreach ($reportRoutes as $routeName) {
            $this->assertContains($routeName, $contribution['reports']);
            $this->assertContains($routeName, $contribution['routes']);
        }

        $exportRoutes = array_values(array_filter(
            $reportRoutes,
            static fn (string $routeName): bool => str_ends_with($routeName, '.export'),
        ));

        foreach ($exportRoutes as $routeName) {
            $this->assertContains(
                'throttle:10,1',
                Route::getRoutes()->getByName($routeName)->middleware(),
                "Industry export [{$routeName}] must be throttled.",
            );
        }

        foreach ([
            'workspaces.industry-workflows.items.store',
            'workspaces.industry-workflows.items.update-details',
            'workspaces.industry-workflows.items.update-delivery-lines',
        ] as $writeRouteName) {
            $this->assertContains(
                'throttle:hospitality-write',
                Route::getRoutes()->getByName($writeRouteName)->middleware(),
            );
        }

        $this->assertContains(
            'throttle:hospitality-critical',
            Route::getRoutes()->getByName('workspaces.industry-workflows.items.transition')->middleware(),
        );
    }

    #[Test]
    public function rental_contribution_includes_calendar_maintenance_and_all_five_operational_exports(): void
    {
        $contribution = IndustryPackContributionCatalog::forModules(['rental']);

        $routes = [
            'workspaces.rental.entry',
            'workspaces.rental.show',
            'workspaces.rental.assets',
            'workspaces.rental.bookings',
            'workspaces.rental.calendar',
            'workspaces.rental.contracts',
            'workspaces.rental.maintenance',
            'workspaces.rental.contracts.print',
            'workspaces.rental.maintenance.store',
            'workspaces.rental.maintenance.update',
            'workspaces.rental.maintenance.status',
            'workspaces.rental.assets.store',
            'workspaces.rental.assets.update',
            'workspaces.rental.assets.status',
            'workspaces.rental.assets.transfer',
            'workspaces.rental.bookings.store',
            'workspaces.rental.bookings.cancel',
            'workspaces.rental.bookings.handover',
            'workspaces.rental.contracts.return',
            'workspaces.rental.contracts.deposit-refunds',
            'workspaces.rental.contracts.payments',
            'workspaces.rental.reports.overdue-contracts.export',
            'workspaces.rental.reports.upcoming-returns.export',
            'workspaces.rental.reports.contracts.export',
            'workspaces.rental.reports.utilization.export',
            'workspaces.rental.reports.maintenance.export',
        ];

        foreach ($routes as $routeName) {
            $this->assertContains($routeName, $contribution['routes']);
            $route = Route::getRoutes()->getByName($routeName);

            $this->assertNotNull($route, "Rental pack route [{$routeName}] must exist.");
            $this->assertContains(
                'workspace.profile:commercial,rental',
                $route->middleware(),
                "Rental pack route [{$routeName}] must enforce the profile family/module gate.",
            );
        }

        $reportRoutes = [
            'workspaces.rental.reports.overdue-contracts.export',
            'workspaces.rental.reports.upcoming-returns.export',
            'workspaces.rental.reports.contracts.export',
            'workspaces.rental.reports.utilization.export',
            'workspaces.rental.reports.maintenance.export',
        ];

        foreach ($reportRoutes as $routeName) {
            $this->assertContains($routeName, $contribution['reports']);
            $this->assertContains('throttle:10,1', Route::getRoutes()->getByName($routeName)->middleware());
        }
    }

    #[Test]
    public function manufacturing_contribution_exposes_all_operational_routes_under_profile_gate(): void
    {
        $contribution = IndustryPackContributionCatalog::forModules(['manufacturing']);

        $routeNames = [
            'workspaces.manufacturing.index',
            'workspaces.manufacturing.costing-policy.approve',
            'workspaces.manufacturing.ledger-account-mappings.store',
            'workspaces.manufacturing.orders.show',
            'workspaces.manufacturing.work-centers.store',
            'workspaces.manufacturing.work-centers.weekly-calendar.update',
            'workspaces.manufacturing.work-centers.date-overrides.store',
            'workspaces.manufacturing.work-centers.date-overrides.clear',
            'workspaces.manufacturing.work-stations.store',
            'workspaces.manufacturing.boms.store',
            'workspaces.manufacturing.boms.approve',
            'workspaces.manufacturing.boms.operations.store',
            'workspaces.manufacturing.bom-items.alternatives.store',
            'workspaces.manufacturing.orders.store',
            'workspaces.manufacturing.orders.reserve',
            'workspaces.manufacturing.orders.schedule',
            'workspaces.manufacturing.orders.schedule.clear',
            'workspaces.manufacturing.orders.transition',
            'workspaces.manufacturing.orders.materials.consume',
            'workspaces.manufacturing.orders.outputs.store',
            'workspaces.manufacturing.orders.wip-entries.reverse',
            'workspaces.manufacturing.orders.operations.status',
            'workspaces.manufacturing.orders.operations.time',
            'workspaces.manufacturing.orders.direct-costs.store',
        ];

        foreach ($routeNames as $routeName) {
            $this->assertContains($routeName, $contribution['routes']);
            $route = Route::getRoutes()->getByName($routeName);
            $this->assertNotNull($route, "Manufacturing route [{$routeName}] must exist.");
            $this->assertContains('workspace.profile:industrial,manufacturing', $route->middleware());
        }
    }

    #[Test]
    public function project_accounting_contribution_exposes_all_project_routes_under_profile_gate(): void
    {
        $routeNames = [
            'workspaces.projects.index',
            'workspaces.projects.reports.period',
            'workspaces.projects.show',
            'workspaces.projects.store',
            'workspaces.projects.contracts.store',
            'workspaces.projects.contracts.revisions.store',
            'workspaces.projects.contracts.revisions.approve',
            'workspaces.projects.contracts.revisions.cancel',
            'workspaces.projects.contracts.guarantees.store',
            'workspaces.projects.guarantees.release',
            'workspaces.projects.wbs-revisions.store',
            'workspaces.projects.wbs-revisions.cancel',
            'workspaces.projects.stages.store',
            'workspaces.projects.stages.approve-weights',
            'workspaces.projects.stages.update',
            'workspaces.projects.progress.store',
            'workspaces.projects.progress.approve',
            'workspaces.projects.progress.reject',
            'workspaces.projects.daily-logs.store',
            'workspaces.projects.transactions.store',
            'workspaces.projects.ledger-entries.allocate',
            'workspaces.projects.valuations.store',
            'workspaces.projects.valuations.approve',
            'workspaces.projects.valuations.cancel',
            'workspaces.projects.valuations.settlements.store',
            'workspaces.projects.valuations.retention.release',
            'workspaces.projects.documents.store',
            'workspaces.projects.documents.download',
        ];

        foreach (['projects', 'project_accounting'] as $module) {
            $contribution = IndustryPackContributionCatalog::forModules([$module]);

            foreach ($routeNames as $routeName) {
                $this->assertContains($routeName, $contribution['routes']);
            }
        }

        foreach ($routeNames as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);
            $this->assertNotNull($route, "Project Accounting route [{$routeName}] must exist.");
            $this->assertContains('workspace.profile:contracting,projects', $route->middleware());
        }
    }

    #[Test]
    public function insurance_and_sports_report_exports_are_registered_and_throttled(): void
    {
        $contribution = IndustryPackContributionCatalog::forModules(['industry_workflows']);

        foreach ([
            'workspaces.industry-workflows.insurance-evidence.export',
            'workspaces.industry-workflows.sports-evidence.export',
        ] as $routeName) {
            $this->assertContains($routeName, $contribution['routes']);
            $this->assertContains($routeName, $contribution['reports']);
            $route = Route::getRoutes()->getByName($routeName);
            $this->assertNotNull($route, "Industry evidence route [{$routeName}] must exist.");
            $this->assertContains('workspace.module:industry_workflows', $route->middleware());
            $this->assertContains('throttle:10,1', $route->middleware());
        }
    }

    #[Test]
    public function bakery_wood_mdf_medical_and_beauty_reports_are_registered_and_throttled(): void
    {
        $contribution = IndustryPackContributionCatalog::forModules(['industry_workflows']);

        foreach ([
            'workspaces.industry-workflows.bakery-evidence.export',
            'workspaces.industry-workflows.wood-mdf-evidence.export',
            'workspaces.industry-workflows.medical-administration.export',
            'workspaces.industry-workflows.beauty-evidence.export',
        ] as $routeName) {
            $this->assertContains($routeName, $contribution['routes']);
            $this->assertContains($routeName, $contribution['reports']);
            $route = Route::getRoutes()->getByName($routeName);
            $this->assertNotNull($route, "Industry evidence route [{$routeName}] must exist.");
            $this->assertContains('workspace.module:industry_workflows', $route->middleware());
            $this->assertContains('throttle:10,1', $route->middleware());
        }
    }

    #[Test]
    public function restaurant_gaming_and_hospitality_branch_routes_enforce_their_profile_gate(): void
    {
        $modules = [
            'restaurant' => 'workspace.profile:commercial,restaurant',
            'gaming' => 'workspace.profile:commercial,gaming',
            'hospitality' => 'workspace.profile:commercial,hospitality',
        ];

        foreach ($modules as $module => $expectedMiddleware) {
            $contribution = IndustryPackContributionCatalog::forModules([$module]);

            $moduleRoutes = array_values(array_filter(
                $contribution['routes'],
                static fn (string $routeName): bool => str_starts_with(
                    $routeName,
                    'workspaces.'.$module.'.',
                ),
            ));

            $this->assertNotEmpty($moduleRoutes, "Module [{$module}] must contribute its own named routes.");

            foreach ($moduleRoutes as $routeName) {
                $route = Route::getRoutes()->getByName($routeName);

                $this->assertNotNull($route, "Route [{$routeName}] must exist.");
                $this->assertContains(
                    $expectedMiddleware,
                    $route->middleware(),
                    "Route [{$routeName}] must enforce the selected Workspace profile.",
                );
            }
        }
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
    public function specialist_profiles_resolve_their_own_server_owned_settings_schemas(): void
    {
        $registry = app(IndustryPackRegistry::class);

        $this->assertSame(
            'distribution.operations',
            $registry->forProfile('commercial.distribution')->toArray()['settings_schema'],
        );
        $this->assertSame(
            'food_retail.traceability',
            $registry->forProfile('commercial.produce_market')->toArray()['settings_schema'],
        );
        $this->assertSame(
            'food_retail.traceability',
            $registry->forProfile('commercial.confectionery')->toArray()['settings_schema'],
        );
        $this->assertSame(
            'bakery_grains.production',
            $registry->forProfile('industrial.bakery_grains')->toArray()['settings_schema'],
        );
        $this->assertSame(
            'rental.operations',
            $registry->forProfile('commercial.rental_goods')->toArray()['settings_schema'],
        );
        $this->assertSame(
            'wood_mdf.production',
            $registry->forProfile('industrial.wood_mdf')->toArray()['settings_schema'],
        );
        $this->assertSame(
            'recycling.traceability',
            $registry->forProfile('industrial.recycling')->toArray()['settings_schema'],
        );
        $this->assertSame(
            'medical_practice.administrative_appointments',
            $registry->forProfile('commercial.medical_practice')->toArray()['settings_schema'],
        );

        $additionalMappings = [
            'commercial.auto_service' => 'auto_service.operations',
            'commercial.sports_facility' => 'sports_facility.operations',
            'commercial.beauty_clinic' => 'beauty_clinic.appointments',
            'commercial.hair_salon' => 'hair_salon.appointments',
            'commercial.property_agency' => 'property_agency.pipeline',
            'commercial.car_wash' => 'car_wash.operations',
            'commercial.after_sales' => 'after_sales.operations',
            'industrial.stone_processing' => 'stone_processing.operations',
            'commercial.print_copy_center' => 'print_service.operations',
            'commercial.heating_cooling' => 'hvac_service.operations',
            'commercial.catering' => 'catering_service.operations',
            'industrial.workshop' => 'general_manufacturing.production',
            'contracting.independent' => 'contracting_projects.workflow',
            'contracting.company' => 'contracting_projects.workflow',
            'commercial.insurance_agency' => 'insurance_agency.administration',
        ];

        foreach ($additionalMappings as $profileId => $schemaId) {
            $this->assertSame(
                $schemaId,
                $registry->forProfile($profileId)->toArray()['settings_schema'],
            );
        }
    }

    #[Test]
    public function specialist_settings_schemas_supply_backward_compatible_defaults_and_reject_out_of_range_values(): void
    {
        $distribution = IndustryPackSettingsSchemaRegistry::defaults('distribution.operations');
        $food = IndustryPackSettingsSchemaRegistry::defaults('food_retail.traceability');
        $bakery = IndustryPackSettingsSchemaRegistry::defaults('bakery_grains.production');
        $woodMdf = IndustryPackSettingsSchemaRegistry::defaults('wood_mdf.production');
        $recycling = IndustryPackSettingsSchemaRegistry::defaults('recycling.traceability');
        $medicalAppointments = IndustryPackSettingsSchemaRegistry::defaults('medical_practice.administrative_appointments');

        $this->assertTrue($distribution['allow_partial_delivery']);
        $this->assertFalse($distribution['require_proof_of_delivery']);
        $this->assertFalse($food['require_expiry_date']);
        $this->assertSame(0, $food['minimum_remaining_shelf_life_days']);
        $this->assertFalse($food['require_quality_reference_before_release']);
        $this->assertSame(100, $bakery['maximum_waste_percentage']);
        $this->assertSame(100, $woodMdf['maximum_waste_percentage']);
        $this->assertFalse($recycling['require_source_reference_before_weighing']);
        $this->assertSame(480, $medicalAppointments['maximum_appointment_duration_minutes']);

        $this->expectException(InvalidArgumentException::class);
        IndustryPackSettingsSchemaRegistry::normalize(
            'bakery_grains.production',
            ['maximum_waste_percentage' => 101],
        );
    }

    #[Test]
    public function new_industry_policy_schemas_reject_out_of_range_and_unknown_settings(): void
    {
        try {
            IndustryPackSettingsSchemaRegistry::normalize(
                'wood_mdf.production',
                ['maximum_waste_percentage' => 101],
            );
            $this->fail('An MDF waste percentage above 100 must be rejected.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }

        $this->expectException(InvalidArgumentException::class);
        IndustryPackSettingsSchemaRegistry::normalize(
            'recycling.traceability',
            ['allow_hazardous_materials' => true],
        );
    }

    #[Test]
    public function medical_appointment_settings_reject_a_duration_above_the_domain_maximum(): void
    {
        $this->expectException(InvalidArgumentException::class);
        IndustryPackSettingsSchemaRegistry::normalize(
            'medical_practice.administrative_appointments',
            ['maximum_appointment_duration_minutes' => 481],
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
        $registry = app(IndustryPackRegistry::class);

        foreach ($registry->all() as $profileId => $registeredManifest) {
            $manifest = $registeredManifest->toArray();
            $modules = [
                ...$registeredManifest->requiredModules(),
                ...$registeredManifest->optionalModules(),
            ];
            $expected = IndustryPackContributionCatalog::forModules($modules);

            $this->assertSame(
                $expected['roles'],
                $manifest['roles'],
                "Profile [{$profileId}] must expose the server-owned Workspace roles.",
            );
            $this->assertSame(
                array_keys($expected['role_permissions']),
                array_keys($manifest['role_permissions']),
                "Profile [{$profileId}] must expose every central Workspace role.",
            );

            foreach ($expected['role_permissions'] as $role => $expectedPermissions) {
                $actualPermissions = $manifest['role_permissions'][$role] ?? [];
                sort($expectedPermissions, SORT_STRING);
                sort($actualPermissions, SORT_STRING);

                $this->assertSame(
                    $expectedPermissions,
                    $actualPermissions,
                    "Profile [{$profileId}] role [{$role}] permissions must match the central Workspace policy.",
                );
            }
        }

        $retail = $registry->forProfile('commercial.retail')->toArray();
        $this->assertSame($retail['roles'], array_keys($retail['role_permissions']));
        $this->assertSame($retail['permissions'], $retail['role_permissions']['owner']);
        $this->assertSame($retail['permissions'], $retail['role_permissions']['admin']);
        $this->assertContains('store.manage', $retail['role_permissions']['manager']);
        $this->assertContains('store.view', $retail['role_permissions']['member']);
        $this->assertNotContains('store.manage', $retail['role_permissions']['member']);

        foreach ($retail['role_permissions'] as $role => $permissions) {
            $this->assertSame(
                [],
                array_values(array_diff($permissions, $retail['permissions'])),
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

    #[Test]
    public function registry_maps_service_profiles_to_bounded_operational_settings_schemas(): void
    {
        $expected = [
            'commercial.auto_service' => 'auto_service.operations',
            'commercial.sports_facility' => 'sports_facility.operations',
            'commercial.beauty_clinic' => 'beauty_clinic.appointments',
        ];

        $registry = app(IndustryPackRegistry::class);

        foreach ($expected as $profileId => $schemaId) {
            $manifest = $registry->forProfile($profileId);
            $this->assertSame((string) config('industry-packs.pack_version'), $manifest->version());
            $this->assertSame($schemaId, $manifest->toArray()['settings_schema']);
            $this->assertTrue(IndustryPackSettingsSchemaRegistry::has($schemaId));

            $defaults = IndustryPackSettingsSchemaRegistry::defaults($schemaId);
            $this->assertSame('month', $defaults['default_period']);
            $this->assertFalse($defaults['compare_previous_period']);
        }

        $this->assertFalse(
            IndustryPackSettingsSchemaRegistry::defaults('auto_service.operations')['require_parts_summary_before_service'],
        );
        $this->assertSame(
            1440,
            IndustryPackSettingsSchemaRegistry::defaults('sports_facility.operations')['maximum_booking_duration_minutes'],
        );
        $this->assertSame(
            600,
            IndustryPackSettingsSchemaRegistry::defaults('beauty_clinic.appointments')['maximum_appointment_duration_minutes'],
        );

        $this->expectException(InvalidArgumentException::class);
        IndustryPackSettingsSchemaRegistry::normalize('sports_facility.operations', [
            'maximum_booking_duration_minutes' => 1441,
        ]);
    }

    #[Test]
    public function salon_and_property_profiles_resolve_to_bounded_operational_settings(): void
    {
        $registry = app(IndustryPackRegistry::class);

        $salon = $registry->forProfile('commercial.hair_salon');
        $property = $registry->forProfile('commercial.property_agency');

        $this->assertSame((string) config('industry-packs.pack_version'), $salon->version());
        $this->assertSame('hair_salon.appointments', $salon->toArray()['settings_schema']);
        $this->assertSame('property_agency.pipeline', $property->toArray()['settings_schema']);

        $salonDefaults = IndustryPackSettingsSchemaRegistry::defaults('hair_salon.appointments');
        $propertyDefaults = IndustryPackSettingsSchemaRegistry::defaults('property_agency.pipeline');

        $this->assertSame(600, $salonDefaults['maximum_appointment_duration_minutes']);
        $this->assertFalse($salonDefaults['require_staff_schedule_reference_before_confirmation']);
        $this->assertFalse($salonDefaults['require_service_price_reference_before_service']);
        $this->assertFalse($propertyDefaults['require_visit_schedule_before_negotiation']);
        $this->assertFalse($propertyDefaults['require_listing_reference_before_reservation']);

        $this->expectException(InvalidArgumentException::class);
        IndustryPackSettingsSchemaRegistry::normalize('hair_salon.appointments', [
            'maximum_appointment_duration_minutes' => 601,
        ]);
    }

    #[Test]
    public function car_wash_profile_resolves_to_bounded_operational_settings(): void
    {
        $manifest = app(IndustryPackRegistry::class)->forProfile('commercial.car_wash');
        $this->assertSame((string) config('industry-packs.pack_version'), $manifest->version());
        $this->assertSame('car_wash.operations', $manifest->toArray()['settings_schema']);

        $defaults = IndustryPackSettingsSchemaRegistry::defaults('car_wash.operations');
        $this->assertSame('month', $defaults['default_period']);
        $this->assertFalse($defaults['require_bay_before_assignment']);
        $this->assertFalse($defaults['require_schedule_before_service']);
        $this->assertFalse($defaults['require_wash_staff_before_service']);
        $this->assertFalse($defaults['require_service_price_reference_before_service']);
    }

    #[Test]
    public function after_sales_profile_resolves_to_operational_settings_with_safe_defaults(): void
    {
        $manifest = app(IndustryPackRegistry::class)->forProfile('commercial.after_sales');
        $this->assertSame((string) config('industry-packs.pack_version'), $manifest->version());
        $this->assertSame('after_sales.operations', $manifest->toArray()['settings_schema']);

        $defaults = IndustryPackSettingsSchemaRegistry::defaults('after_sales.operations');
        $this->assertSame('month', $defaults['default_period']);
        $this->assertFalse($defaults['require_warranty_reference_before_triage']);
        $this->assertFalse($defaults['require_inspection_summary_before_service']);
        $this->assertFalse($defaults['require_resolution_type_before_ready']);
        $this->assertFalse($defaults['require_rma_reference_and_supplier_before_replacement']);
    }

    #[Test]
    public function stone_processing_profile_resolves_to_operational_settings(): void
    {
        $manifest = app(IndustryPackRegistry::class)->forProfile('industrial.stone_processing');
        $this->assertSame((string) config('industry-packs.pack_version'), $manifest->version());
        $this->assertSame('stone_processing.operations', $manifest->toArray()['settings_schema']);

        $defaults = IndustryPackSettingsSchemaRegistry::defaults('stone_processing.operations');
        $this->assertFalse($defaults['require_dimensions_before_quotation']);
        $this->assertFalse($defaults['require_quality_reference_before_ready']);
    }

    #[Test]
    public function print_and_hvac_profiles_resolve_to_bounded_operational_settings(): void
    {
        $registry = app(IndustryPackRegistry::class);
        $print = $registry->forProfile('commercial.print_copy_center');
        $hvac = $registry->forProfile('commercial.heating_cooling');

        $this->assertSame((string) config('industry-packs.pack_version'), $print->version());
        $this->assertSame('print_service.operations', $print->toArray()['settings_schema']);
        $this->assertSame('hvac_service.operations', $hvac->toArray()['settings_schema']);

        $printDefaults = IndustryPackSettingsSchemaRegistry::defaults('print_service.operations');
        $hvacDefaults = IndustryPackSettingsSchemaRegistry::defaults('hvac_service.operations');
        $this->assertFalse($printDefaults['require_file_reference_before_approval']);
        $this->assertFalse($printDefaults['require_promised_date_before_approval']);
        $this->assertFalse($printDefaults['require_finishing_type_before_finishing']);
        $this->assertFalse($hvacDefaults['require_site_location_before_scheduling']);
        $this->assertFalse($hvacDefaults['require_equipment_reference_before_inspection']);
        $this->assertFalse($hvacDefaults['require_technician_before_service']);
    }

    #[Test]
    public function catering_profile_resolves_to_operational_settings_with_safe_defaults(): void
    {
        $manifest = app(IndustryPackRegistry::class)->forProfile('commercial.catering');
        $this->assertSame((string) config('industry-packs.pack_version'), $manifest->version());
        $this->assertSame('catering_service.operations', $manifest->toArray()['settings_schema']);

        $defaults = IndustryPackSettingsSchemaRegistry::defaults('catering_service.operations');
        $this->assertSame('month', $defaults['default_period']);
        $this->assertFalse($defaults['require_menu_reference_before_confirmation']);
        $this->assertFalse($defaults['require_preparation_reference_before_preparing']);
        $this->assertFalse($defaults['require_food_safety_reference_before_ready']);
    }

    #[Test]
    public function general_manufacturing_profiles_resolve_to_quality_release_settings(): void
    {
        $registry = app(IndustryPackRegistry::class);
        $workshop = $registry->forProfile('industrial.workshop');
        $productionUnit = $registry->forProfile('industrial.production_unit');

        $this->assertSame((string) config('industry-packs.pack_version'), $workshop->version());
        $this->assertSame('general_manufacturing.production', $workshop->toArray()['settings_schema']);
        $this->assertSame('general_manufacturing.production', $productionUnit->toArray()['settings_schema']);

        $defaults = IndustryPackSettingsSchemaRegistry::defaults('general_manufacturing.production');
        $this->assertFalse($defaults['require_actual_quantity_before_release']);
        $this->assertFalse($defaults['require_quality_reference_before_release']);
        $this->assertFalse($defaults['require_completed_manufacturing_order_before_release']);
    }

    #[Test]
    public function contracting_profiles_resolve_to_project_workflow_settings(): void
    {
        $registry = app(IndustryPackRegistry::class);
        $independent = $registry->forProfile('contracting.independent');
        $company = $registry->forProfile('contracting.company');

        $this->assertSame((string) config('industry-packs.pack_version'), $independent->version());
        $this->assertSame('contracting_projects.workflow', $independent->toArray()['settings_schema']);
        $this->assertSame('contracting_projects.workflow', $company->toArray()['settings_schema']);

        $defaults = IndustryPackSettingsSchemaRegistry::defaults('contracting_projects.workflow');
        $this->assertFalse($defaults['require_due_date_before_approval']);
        $this->assertFalse($defaults['require_valuation_reference_before_certification']);
        $this->assertFalse($defaults['require_approval_reference_before_completion']);
    }

    #[Test]
    public function insurance_agency_profile_resolves_to_administrative_workflow_settings(): void
    {
        $manifest = app(IndustryPackRegistry::class)->forProfile('commercial.insurance_agency');
        $this->assertSame((string) config('industry-packs.pack_version'), $manifest->version());
        $this->assertSame('insurance_agency.administration', $manifest->toArray()['settings_schema']);

        $defaults = IndustryPackSettingsSchemaRegistry::defaults('insurance_agency.administration');
        $this->assertArrayNotHasKey('require_policy_reference_before_activation', $defaults);
        $this->assertArrayNotHasKey('require_documentation_before_claim_submission', $defaults);
        $this->assertArrayNotHasKey('require_insurer_decision_before_claim_closure', $defaults);
        $this->assertFalse($defaults['require_quote_reference_before_issuance']);
        $this->assertFalse($defaults['require_commission_policy_reference_before_issuance']);
        $this->assertFalse($defaults['require_installment_plan_reference_before_activation']);
    }
}
