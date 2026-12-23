<?php

namespace App\Support\IndustryPacks;

use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspacePermissionCatalog;
use InvalidArgumentException;

/**
 * Server-owned references to existing Lenya route groups, navigation groups,
 * assignable permissions, roles and reports. Manifests may select from this
 * catalogue but cannot introduce executable code or arbitrary identifiers.
 */
final class IndustryPackContributionCatalog
{
    /** @var array<string, array{routes:list<string>,navigation:list<string>,permissions:list<string>,reports:list<string>}> */
    private const MODULES = [
        'operations' => [
            'routes' => [
                'workspaces.operations.dashboard',
                'workspaces.operations.index',
                'workspaces.operations.inventory.stocktakes.staged.index',
                'workspaces.operations.inventory.stocktakes.staged.store',
                'workspaces.operations.inventory.stocktakes.staged.show',
                'workspaces.operations.inventory.stocktakes.staged.template',
                'workspaces.operations.inventory.stocktakes.staged.import',
                'workspaces.operations.inventory.stocktakes.staged.items.count',
                'workspaces.operations.inventory.stocktakes.staged.rounds.complete',
                'workspaces.operations.inventory.stocktakes.staged.items.approval',
                'workspaces.operations.inventory.stocktakes.staged.complete',
                'workspaces.operations.inventory.stocktakes.staged.cancel',
                'workspaces.operations.parties.index',
                'workspaces.procurement.index',
                'workspaces.procurement.policy.update',
                'workspaces.procurement.requests.store',
                'workspaces.procurement.requests.update',
                'workspaces.procurement.requests.submit',
                'workspaces.procurement.requests.decide',
                'workspaces.procurement.requests.cancel',
                'workspaces.procurement.quotes.store',
                'workspaces.procurement.quotes.award',
                'workspaces.procurement.requests.convert',
                'workspaces.procurement.receipts.items.inspection',
                'workspaces.procurement.receipts.items.inspection.resolution',
            ],
            'navigation' => ['operations'],
            'permissions' => [
                'operations.view', 'operations.manage',
                'procurement.view', 'procurement.request', 'procurement.approve', 'procurement.evaluate', 'procurement.manage',
            ],
            'reports' => [],
        ],
        'inventory' => [
            'routes' => [
                'workspaces.operations.dashboard',
                'workspaces.operations.index',
                'workspaces.procurement.index',
                'workspaces.procurement.policy.update',
                'workspaces.procurement.requests.store',
                'workspaces.procurement.requests.update',
                'workspaces.procurement.requests.submit',
                'workspaces.procurement.requests.decide',
                'workspaces.procurement.requests.cancel',
                'workspaces.procurement.quotes.store',
                'workspaces.procurement.quotes.award',
                'workspaces.procurement.requests.convert',
                'workspaces.procurement.receipts.items.inspection',
                'workspaces.procurement.receipts.items.inspection.resolution',
            ],
            'navigation' => ['operations'],
            'permissions' => [
                'operations.view', 'operations.manage',
                'procurement.view', 'procurement.request', 'procurement.approve', 'procurement.evaluate', 'procurement.manage',
            ],
            'reports' => [],
        ],
        'store' => [
            'routes' => [
                'workspaces.store.vertical',
                'workspaces.store-catalog.index',
                'workspaces.store.reports',
            ],
            'navigation' => ['store'],
            'permissions' => ['store.view', 'store.manage'],
            'reports' => ['workspaces.store.reports'],
        ],
        'restaurant' => [
            'routes' => [
                'workspaces.restaurant.entry',
                'workspaces.restaurant.show',
                'workspaces.restaurant.menu',
                'workspaces.restaurant.orders.page',
                'workspaces.restaurant.reports',
            ],
            'navigation' => ['restaurant'],
            'permissions' => ['restaurant.view', 'restaurant.manage'],
            'reports' => ['workspaces.restaurant.reports'],
        ],
        'gaming' => [
            'routes' => [
                'workspaces.gaming.entry',
                'workspaces.gaming.show',
                'workspaces.gaming.sessions',
                'workspaces.gaming.stations',
                'workspaces.gaming.tariffs',
                'workspaces.gaming.reports',
                'workspaces.gaming.reports.data',
            ],
            'navigation' => ['gaming'],
            'permissions' => [
                'gaming.view',
                'gaming.manage',
                'gaming.configuration.manage',
                'gaming.payments.receive',
            ],
            'reports' => [
                'workspaces.gaming.reports',
                'workspaces.gaming.reports.data',
            ],
        ],
        'hospitality' => [
            'routes' => [
                'workspaces.hospitality.entry',
                'workspaces.hospitality.show',
                'workspaces.hospitality.reservations',
                'workspaces.hospitality.folio',
                'workspaces.hospitality.housekeeping',
                'workspaces.hospitality.reports',
            ],
            'navigation' => ['hospitality'],
            'permissions' => ['hospitality.view', 'hospitality.manage'],
            'reports' => ['workspaces.hospitality.reports'],
        ],
        'industry_workflows' => [
            'routes' => [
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
                'workspaces.industry-workflows.after-sales-evidence.export',
            ],
            'navigation' => ['operations'],
            'permissions' => ['industry_workflows.view', 'industry_workflows.manage'],
            'reports' => [
                'workspaces.industry-workflows.reports',
                'workspaces.industry-workflows.reports.export',
                'workspaces.industry-workflows.distribution-delivery-lines.export',
                'workspaces.industry-workflows.distribution-fulfilment.export',
                'workspaces.industry-workflows.recycling-evidence.export',
                'workspaces.industry-workflows.after-sales-evidence.export',
            ],
        ],
        'rental' => [
            'routes' => [
                'workspaces.rental.entry',
                'workspaces.rental.show',
                'workspaces.rental.assets',
                'workspaces.rental.bookings',
                'workspaces.rental.calendar',
                'workspaces.rental.contracts',
                'workspaces.rental.maintenance',
                'workspaces.rental.reports.overdue-contracts.export',
                'workspaces.rental.reports.upcoming-returns.export',
                'workspaces.rental.reports.contracts.export',
                'workspaces.rental.reports.utilization.export',
                'workspaces.rental.reports.maintenance.export',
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
            ],
            'navigation' => ['rental'],
            'permissions' => ['rental.view', 'rental.manage'],
            'reports' => [
                'workspaces.rental.reports.overdue-contracts.export',
                'workspaces.rental.reports.upcoming-returns.export',
                'workspaces.rental.reports.contracts.export',
                'workspaces.rental.reports.utilization.export',
                'workspaces.rental.reports.maintenance.export',
            ],
        ],
        'manufacturing' => [
            'routes' => [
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
            ],
            'navigation' => ['manufacturing'],
            'permissions' => ['manufacturing.view', 'manufacturing.manage'],
            'reports' => [],
        ],
        'projects' => [
            'routes' => [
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
            ],
            'navigation' => ['projects'],
            'permissions' => ['projects.view', 'projects.manage'],
            'reports' => ['workspaces.projects.reports.period'],
        ],
        'project_accounting' => [
            'routes' => [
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
            ],
            'navigation' => ['projects'],
            'permissions' => ['projects.view', 'projects.manage'],
            'reports' => ['workspaces.projects.reports.period'],
        ],
        'finance' => [
            'routes' => [
                'workspaces.financial-accounts.index',
                'workspaces.financial-reports.index',
                'workspaces.budgets.index',
                'workspaces.ledger.index',
                'workspaces.cheques.index',
                'workspaces.tax-invoices.index',
                'workspaces.financial-analytics.index',
                'workspaces.fixed-assets.index',
                'workspaces.fixed-assets.export',
                'workspaces.fixed-assets.store',
                'workspaces.fixed-assets.update',
                'workspaces.fixed-assets.transfer',
                'workspaces.fixed-assets.transition',
                'workspaces.fixed-assets.verify',
                'workspaces.fixed-assets.stocktakes.index',
                'workspaces.fixed-assets.stocktakes.store',
                'workspaces.fixed-assets.stocktakes.show',
                'workspaces.fixed-assets.stocktakes.export',
                'workspaces.fixed-assets.stocktakes.items.update',
                'workspaces.fixed-assets.stocktakes.items.resolution',
                'workspaces.fixed-assets.stocktakes.complete',
                'workspaces.fixed-assets.stocktakes.cancel',
                'workspaces.cheques.aging',
            ],
            'navigation' => ['business-finance'],
            'permissions' => [
                'finance.view',
                'finance.manage',
                'cheques.view',
                'cheques.manage',
                'tax_invoices.view',
                'tax_invoices.manage',
            ],
            'reports' => [
                'workspaces.financial-reports.index',
                'workspaces.financial-analytics.index',
                'workspaces.fixed-assets.export',
                'workspaces.cheques.aging',
            ],
        ],
        'branches' => [
            'routes' => [
                'workspaces.branches.index',
                'workspaces.branch-reports.index',
            ],
            'navigation' => ['administration'],
            'permissions' => ['branches.view', 'branches.manage'],
            'reports' => ['workspaces.branch-reports.index'],
        ],
        'members' => [
            'routes' => ['workspaces.members.index'],
            'navigation' => ['administration'],
            'permissions' => ['members.view'],
            'reports' => [],
        ],
        'reports' => [
            'routes' => [
                'workspaces.financial-reports.index',
                'workspaces.branch-reports.index',
            ],
            'navigation' => ['administration', 'business-finance'],
            'permissions' => ['reports.view'],
            'reports' => [
                'workspaces.financial-reports.index',
                'workspaces.branch-reports.index',
            ],
        ],
    ];

    /** Cross-cutting features already available on business Workspaces. */
    private const BUSINESS_WIDE = [
        'routes' => [
            'workspaces.payroll.index',
            'workspaces.payroll.reports.index',
            'workspaces.loyalty.index',
        ],
        'navigation' => ['payroll', 'loyalty'],
        'permissions' => [
            'payroll.view',
            'payroll.compensation.view',
            'payroll.manage',
        ],
        'reports' => ['workspaces.payroll.reports.index'],
    ];

    /**
     * @param  list<string>  $modules
     * @return array{routes:list<string>,navigation:list<string>,permissions:list<string>,roles:list<string>,role_permissions:array<string,list<string>>,reports:list<string>}
     */
    public static function forModules(array $modules): array
    {
        $contributions = [
            'routes' => [],
            'navigation' => [],
            'permissions' => [],
            'reports' => [],
        ];

        foreach ($modules as $module) {
            $definition = self::MODULES[$module] ?? null;

            if ($definition === null) {
                throw new InvalidArgumentException("Industry pack module [{$module}] has no registered contribution set.");
            }

            foreach ($definition as $key => $values) {
                foreach ($values as $value) {
                    $contributions[$key][] = $value;
                }
            }
        }

        foreach (self::BUSINESS_WIDE as $key => $values) {
            foreach ($values as $value) {
                $contributions[$key][] = $value;
            }
        }

        foreach ($contributions as $key => $values) {
            $contributions[$key] = array_values(array_unique($values));
        }

        $roles = ['owner', 'admin', 'manager', 'member'];
        $builtInPermissions = app(WorkspacePermission::class)->builtinRolePermissions();
        $rolePermissions = [];

        foreach ($roles as $role) {
            $rolePermissions[$role] = array_values(array_intersect(
                $contributions['permissions'],
                $builtInPermissions[$role] ?? [],
            ));
        }

        return [
            ...$contributions,
            'roles' => $roles,
            'role_permissions' => $rolePermissions,
        ];
    }

    /**
     * Require the manifest to match the server-owned contribution catalogue
     * for the selected module set exactly.
     *
     * @param  list<string>  $modules
     * @param  array<string, mixed>  $manifest
     */
    public static function assertMatches(array $modules, array $manifest): void
    {
        $expected = self::forModules($modules);
        $assignablePermissions = app(WorkspacePermissionCatalog::class)->assignableKeys();

        if (array_diff($expected['permissions'], $assignablePermissions) !== []) {
            throw new InvalidArgumentException('Industry pack permissions contain keys that are not assignable in Lenya.');
        }

        if (array_diff($expected['reports'], $expected['routes']) !== []) {
            throw new InvalidArgumentException('Industry pack report references must resolve through its registered route set.');
        }

        foreach (['routes', 'navigation', 'permissions', 'roles', 'reports'] as $field) {
            $actual = $manifest[$field] ?? null;

            if (! is_array($actual)
                || ! array_is_list($actual)
                || array_diff($actual, $expected[$field]) !== []
                || array_diff($expected[$field], $actual) !== []) {
                throw new InvalidArgumentException(
                    "Industry pack manifest contributions in [{$field}] do not match the server-owned catalogue."
                );
            }
        }

        $actualRolePermissions = $manifest['role_permissions'] ?? null;

        if (! is_array($actualRolePermissions)
            || array_keys($actualRolePermissions) !== array_keys($expected['role_permissions'])) {
            throw new InvalidArgumentException(
                'Industry pack role permissions do not match the server-owned Workspace role matrix.'
            );
        }

        foreach ($expected['role_permissions'] as $role => $expectedPermissions) {
            $actualPermissions = $actualRolePermissions[$role] ?? null;

            if (! is_array($actualPermissions)
                || ! array_is_list($actualPermissions)
                || count(array_filter($actualPermissions, 'is_string')) !== count($actualPermissions)
                || count($actualPermissions) !== count(array_unique($actualPermissions))) {
                throw new InvalidArgumentException(
                    'Industry pack role permissions must be unique lists of permission identifiers.'
                );
            }

            $actualSorted = $actualPermissions;
            $expectedSorted = $expectedPermissions;
            sort($actualSorted, SORT_STRING);
            sort($expectedSorted, SORT_STRING);

            if ($actualSorted !== $expectedSorted) {
                throw new InvalidArgumentException(
                    'Industry pack role permissions do not match the server-owned Workspace role matrix.'
                );
            }
        }
    }
}
