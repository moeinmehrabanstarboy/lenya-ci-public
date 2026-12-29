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
                'workspaces.operations.parties.store',
                'workspaces.operations.parties.update',
                'workspaces.operations.parties.status',
                'workspaces.operations.units.store',
                'workspaces.operations.units.update',
                'workspaces.operations.units.status',
                'workspaces.operations.products.store',
                'workspaces.operations.products.update',
                'workspaces.operations.products.status',
                'workspaces.operations.products.unit-conversions.store',
                'workspaces.operations.categories.store',
                'workspaces.operations.categories.update',
                'workspaces.operations.categories.status',
                'workspaces.operations.warehouses.store',
                'workspaces.operations.warehouses.update',
                'workspaces.operations.warehouses.status',
                'workspaces.operations.inventory.adjust',
                'workspaces.operations.inventory.transfer',
                'workspaces.operations.inventory.reservations.store',
                'workspaces.operations.inventory.reservations.release',
                'workspaces.operations.inventory.reservations.consume',
                'workspaces.operations.inventory.stocktakes.staged.preview',
                'workspaces.operations.inventory.stocktakes',
                'workspaces.operations.purchases.store',
                'workspaces.operations.purchases.receive',
                'workspaces.operations.purchases.items.weight',
                'workspaces.operations.purchases.return',
                'workspaces.operations.sales.store',
                'workspaces.operations.sales.items.weight',
                'workspaces.operations.sales.post',
                'workspaces.operations.pos.post',
                'workspaces.operations.sales.return',
                'workspaces.operations.shifts.open',
                'workspaces.operations.shifts.movement',
                'workspaces.operations.shifts.close',
                'workspaces.procurement.reports.requests.export',
                'workspaces.procurement.reports.receipt-inspections.export',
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
            ],
            'navigation' => ['operations'],
            'permissions' => [
                'operations.view', 'operations.manage',
                'procurement.view', 'procurement.request', 'procurement.approve', 'procurement.evaluate', 'procurement.manage',
            ],
            'reports' => [
                'workspaces.procurement.reports.requests.export',
                'workspaces.procurement.reports.receipt-inspections.export',
            ],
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
                'workspaces.store-catalog.data',
                'workspaces.store-catalog.products.show',
                'workspaces.store-catalog.products.update',
                'workspaces.store-catalog.variants.store',
                'workspaces.store-catalog.variants.update',
                'workspaces.store-catalog.variants.status',
                'workspaces.store-catalog.price-lists.store',
                'workspaces.store-catalog.price-lists.items.update',
                'workspaces.store-catalog.stock-reservations.store',
                'workspaces.store-catalog.stock-reservations.release',
                'workspaces.store.purchase-payments.index',
                'workspaces.store.purchase-payments.store',
            ],
            'navigation' => ['store'],
            'permissions' => ['store.view', 'store.manage'],
            'reports' => [
                'workspaces.store.reports',
            ],
        ],
        'restaurant' => [
            'routes' => [
                'workspaces.restaurant.entry',
                'workspaces.restaurant.show',
                'workspaces.restaurant.menu',
                'workspaces.restaurant.orders.page',
                'workspaces.restaurant.reports',
                'workspaces.restaurant.data',
                'workspaces.restaurant.floor',
                'workspaces.restaurant.billing',
                'workspaces.restaurant.kitchen.queue',
                'workspaces.restaurant.kitchen.orders.status',
                'workspaces.restaurant.reservations.page',
                'workspaces.restaurant.reservations.data',
                'workspaces.restaurant.reservations.store',
                'workspaces.restaurant.reservations.confirm',
                'workspaces.restaurant.reservations.status',
                'workspaces.restaurant.waitlist.data',
                'workspaces.restaurant.waitlist.store',
                'workspaces.restaurant.waitlist.status',
                'workspaces.restaurant.menu.state',
                'workspaces.restaurant.menu.entities.update',
                'workspaces.restaurant.menu-categories.store',
                'workspaces.restaurant.menu-items.store',
                'workspaces.restaurant.modifier-groups.store',
                'workspaces.restaurant.modifiers.store',
                'workspaces.restaurant.inventory.warehouse',
                'workspaces.restaurant.menu-items.recipe.preview',
                'workspaces.restaurant.menu-items.recipe',
                'workspaces.restaurant.menu-items.modifier-groups.store',
                'workspaces.restaurant.dining-areas.store',
                'workspaces.restaurant.dining-tables.store',
                'workspaces.restaurant.dining-tables.status',
                'workspaces.restaurant.dining-tables.update',
                'workspaces.restaurant.orders.store',
                'workspaces.restaurant.orders.settlement',
                'workspaces.restaurant.orders.bills.store',
                'workspaces.restaurant.orders.bills.payments.store',
                'workspaces.restaurant.orders.status',
            ],
            'navigation' => ['restaurant'],
            'permissions' => ['restaurant.view', 'restaurant.manage'],
            'reports' => [
                'workspaces.restaurant.reports',
            ],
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
                'workspaces.gaming.tariffs.store',
                'workspaces.gaming.time-packages.store',
                'workspaces.gaming.services.store',
                'workspaces.gaming.sessions.services.store',
                'workspaces.gaming.tariffs.update',
                'workspaces.gaming.tariffs.status',
                'workspaces.gaming.data',
                'workspaces.gaming.reservations.page',
                'workspaces.gaming.reservations.data',
                'workspaces.gaming.reservations.store',
                'workspaces.gaming.reservations.confirm',
                'workspaces.gaming.reservations.status',
                'workspaces.gaming.waitlist.page',
                'workspaces.gaming.waitlist.data',
                'workspaces.gaming.waitlist.store',
                'workspaces.gaming.waitlist.status',
                'workspaces.gaming.stations.store',
                'workspaces.gaming.stations.update',
                'workspaces.gaming.stations.status',
                'workspaces.gaming.sessions.start',
                'workspaces.gaming.sessions.settlement',
                'workspaces.gaming.sessions.bills.payments.store',
                'workspaces.gaming.sessions.results.correct',
                'workspaces.gaming.sessions.end',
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
                'workspaces.hospitality.data',
                'workspaces.hospitality.availability',
                'workspaces.hospitality.availability.calendar',
                'workspaces.hospitality.reservations.create',
                'workspaces.hospitality.room-types.store',
                'workspaces.hospitality.rooms.store',
                'workspaces.hospitality.rates.store',
                'workspaces.hospitality.reservations.store',
                'workspaces.hospitality.reservations.dates',
                'workspaces.hospitality.reservations.cancel',
                'workspaces.hospitality.reservations.deposit-refunds',
                'workspaces.hospitality.reservations.check-in',
                'workspaces.hospitality.stays.check-out',
                'workspaces.hospitality.folio-items.store',
                'workspaces.hospitality.folios.settlement',
                'workspaces.hospitality.housekeeping.store',
                'workspaces.hospitality.housekeeping.assignee',
                'workspaces.hospitality.housekeeping.status',
            ],
            'navigation' => ['hospitality'],
            'permissions' => ['hospitality.view', 'hospitality.manage'],
            'reports' => [
                'workspaces.hospitality.reports',
            ],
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
                'workspaces.industry-workflows.auto-service-evidence.export',
                'workspaces.industry-workflows.insurance-evidence.export',
                'workspaces.industry-workflows.sports-evidence.export',
                'workspaces.industry-workflows.bakery-evidence.export',
                'workspaces.industry-workflows.wood-mdf-evidence.export',
                'workspaces.industry-workflows.medical-administration.export',
                'workspaces.industry-workflows.beauty-evidence.export',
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
                'workspaces.industry-workflows.auto-service-evidence.export',
                'workspaces.industry-workflows.insurance-evidence.export',
                'workspaces.industry-workflows.sports-evidence.export',
                'workspaces.industry-workflows.bakery-evidence.export',
                'workspaces.industry-workflows.wood-mdf-evidence.export',
                'workspaces.industry-workflows.medical-administration.export',
                'workspaces.industry-workflows.beauty-evidence.export',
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
                'workspaces.cheques.print',
                'workspaces.cheques.print-layout.update',
                'workspaces.tax-invoices.fiscal-memories.index',
                'workspaces.tax-invoices.fiscal-memories.store',
                'workspaces.tax-invoices.fiscal-memories.submit-for-review',
                'workspaces.tax-invoices.fiscal-memories.approve',
                'workspaces.tax-invoices.fiscal-memories.credentials.store',
                'workspaces.tax-invoices.fiscal-memories.credentials.approve',
                'workspaces.tax-invoices.fiscal-memories.credentials.disable',
                'workspaces.tax-invoices.submissions.show',
                'workspaces.tax-invoices.submissions.fiscal-assignment',
                'workspaces.tax-invoices.submissions.schema-approval',
                'workspaces.tax-invoices.submissions.revisions.store',
                'workspaces.tax-invoices.submissions.reconcile',
                'workspaces.tax-invoices.submissions.internal-snapshot',
                'workspaces.tax-invoices.submissions.cancel',
                'workspaces.tax-invoices.sales-orders.snapshot',
                'workspaces.tax-invoices.profiles.store',
                'workspaces.tax-invoices.profiles.submit',
                'workspaces.tax-invoices.profiles.approve-sandbox',
                'workspaces.tax-invoices.profiles.reject',
                'workspaces.tax-invoices.registry',
                'workspaces.tax-invoices.registry.taxpayers.store',
                'workspaces.tax-invoices.registry.taxpayers.verify',
                'workspaces.tax-invoices.registry.memories.store',
                'workspaces.tax-invoices.registry.memories.verify',
                'workspaces.tax-invoices.registry.credentials.store',
                'workspaces.tax-invoices.registry.credentials.activate',
                'workspaces.tax-invoices.registry.credentials.revoke',
                'workspaces.cheques.working-calendar.update',
                'workspaces.cheques.working-calendar.overrides.store',
                'workspaces.cheques.working-calendar.overrides.disable',
                'workspaces.cheque-reminders.index',
                'workspaces.cheque-reminders.store',
                'workspaces.cheque-reminders.complete',
                'workspaces.cheque-reminders.cancel',
                'workspaces.cheque-reminder-inbox.read',
                'workspaces.cheques.aging.export',
                'workspaces.cheque-books.store',
                'workspaces.cheques.store',
                'workspaces.cheques.transition',
                'workspaces.cheques.settle',
                'workspaces.cheques.settle-allocations',
                'workspaces.cheques.reverse-settlement',
                'workspaces.cheques.holder',
                'workspaces.financial-payables.index',
                'workspaces.financial-payables.post',
                'workspaces.financial-payables.payments.store',
                'workspaces.financial-receivables.index',
                'workspaces.financial-receivables.payments.store',
                'workspaces.bank-reconciliation.index',
                'workspaces.bank-reconciliation.import',
                'workspaces.bank-reconciliation.match',
                'workspaces.bank-reconciliation.allocate',
                'workspaces.bank-reconciliation.match-cheque',
                'workspaces.bank-reconciliation.ignore',
                'workspaces.bank-reconciliation.restore',
                'workspaces.financial-balances.index',
                'workspaces.financial-balances.store',
                'workspaces.financial-analytics.cash-flow.export',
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
                'workspaces.fixed-assets.stocktakes.export',
                'workspaces.cheques.aging.export',
                'workspaces.financial-analytics.cash-flow.export',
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
            'workspaces.payroll.components.index',
            'workspaces.payroll.components.store',
            'workspaces.payroll.components.update',
            'workspaces.payroll.components.destroy',
            'workspaces.payroll.corrections.index',
            'workspaces.payroll.corrections.store',
            'workspaces.payroll.corrections.cancel',
            'workspaces.payroll.corrections.submit',
            'workspaces.payroll.corrections.approve',
            'workspaces.payroll.corrections.reject',
            'workspaces.payroll.corrections.post-ledger',
            'workspaces.payroll.time-entries.index',
            'workspaces.payroll.time-entries.store',
            'workspaces.payroll.time-entries.approve',
            'workspaces.payroll.time-entries.reject',
            'workspaces.payroll.employees.store',
            'workspaces.payroll.contracts.store',
            'workspaces.payroll.contracts.activate',
            'workspaces.payroll.contract-revisions.index',
            'workspaces.payroll.contracts.revise',
            'workspaces.payroll.contracts.terminate',
            'workspaces.payroll.rule-sets.store',
            'workspaces.payroll.rule-sets.activate',
            'workspaces.payroll.periods.store',
            'workspaces.payroll.periods.lock',
            'workspaces.payroll.runs.store',
            'workspaces.payroll.runs.calculate',
            'workspaces.payroll.runs.approve',
            'workspaces.payroll.runs.post-ledger',
            'workspaces.payroll.slips.show',
            'workspaces.payroll.slips.calculation-snapshot',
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
