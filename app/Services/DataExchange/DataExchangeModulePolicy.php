<?php

namespace App\Services\DataExchange;

use App\Models\Workspace;
use App\Support\Workspaces\WorkspaceProfileAccess;
use Illuminate\Auth\Access\AuthorizationException;

final class DataExchangeModulePolicy
{
    /**
     * @var array<string, list<string>>
     */
    private const IMPORT_RESOURCE_MODULES = [
        'parties' => ['operations', 'inventory'],
        'products' => ['operations', 'inventory'],
        'loyalty_members' => ['operations'],
        'financial_categories' => ['finance'],
        'financial_accounts' => ['finance'],
        'fixed_assets' => ['finance'],
        'financial_balance_items' => ['finance'],
        'financial_budgets' => ['finance'],
        'financial_exchange_rates' => ['finance'],
        'cost_centers' => ['finance'],
        'sales_order_drafts' => ['store'],
        'purchase_order_drafts' => ['operations', 'inventory'],
        'warehouses' => ['operations', 'inventory'],
        'price_lists' => ['store', 'operations'],
    ];

    /**
     * @var array<string, list<string>>
     */
    private const OPERATIONAL_EXPORT_MODULES = [
        'parties' => ['projects', 'operations', 'inventory'],
        'products' => ['operations', 'inventory'],
        'inventory' => ['operations', 'inventory'],
        'inventory_movements' => ['operations', 'inventory'],
        'inventory_traceability_events' => ['operations', 'inventory'],
        'inventory_traceability' => ['operations', 'inventory'],
        'loyalty_members' => ['operations'],
        'loyalty_points_ledger' => ['operations'],
    ];

    /**
     * @var array<string, list<string>>
     */
    private const FINANCIAL_EXPORT_MODULES = [
        'ledger' => ['finance'],
        'sales' => ['finance', 'store'],
        'purchases' => ['finance', 'operations'],
        // Development still exposes the legacy finance export resources while
        // the adapter-based catalog is being unified. Keep each one gated by
        // the Finance module instead of failing closed due to a missing map.
        'financial_accounts' => ['finance'],
        'financial_balance_items' => ['finance'],
        'financial_bank_transactions' => ['finance'],
        'financial_bank_reconciliation_runs' => ['finance'],
        'financial_cheques' => ['finance'],
        'financial_documents' => ['finance'],
        'financial_exchange_rates' => ['finance'],
        'financial_categories' => ['finance'],
        'financial_budgets' => ['finance'],
        'cost_centers' => ['finance'],
        'fixed_assets' => ['finance'],
    ];

    public function __construct(
        private readonly WorkspaceProfileAccess $profileAccess,
        private readonly ExportAdapterRegistry $exportAdapters,
    ) {}

    public function assertImportResource(Workspace $workspace, string $resourceKey): void
    {
        $modules = self::IMPORT_RESOURCE_MODULES[$resourceKey] ?? null;

        if ($modules === null) {
            throw new AuthorizationException('This import resource has no licensed Workspace module mapping.');
        }

        $this->profileAccess->assertSupportsAnyModule($workspace, $modules);
    }

    public function canImportResource(Workspace $workspace, string $resourceKey): bool
    {
        try {
            $this->assertImportResource($workspace, $resourceKey);

            return true;
        } catch (AuthorizationException) {
            return false;
        }
    }

    public function assertExportResource(Workspace $workspace, string $resourceKey, string $permission): void
    {
        if ($resourceKey === 'workspace_bundle') {
            $this->profileAccess->assertSupportsModule($workspace, 'finance');

            foreach ($this->exportAdapters->all() as $adapter) {
                $this->assertExportResource($workspace, $adapter->key(), $adapter->permission());
            }

            return;
        }

        if (in_array($permission, ['finance.view', 'cheques.view'], true)) {
            $modules = self::FINANCIAL_EXPORT_MODULES[$resourceKey] ?? null;

            if ($modules === null) {
                $registeredFinanceAdapter = false;

                foreach ($this->exportAdapters->all() as $adapter) {
                    if ($adapter->key() === $resourceKey && $adapter->permission() === 'finance.view') {
                        $registeredFinanceAdapter = true;

                        break;
                    }
                }

                $modules = $registeredFinanceAdapter ? ['finance'] : null;
            }

            if ($modules === null) {
                throw new AuthorizationException('This financial export resource has no Finance module mapping.');
            }

            foreach ($modules as $module) {
                $this->profileAccess->assertSupportsModule($workspace, $module);
            }

            return;
        }

        if ($permission !== 'operations.view') {
            throw new AuthorizationException('This export permission has no licensed Workspace module mapping.');
        }

        $modules = self::OPERATIONAL_EXPORT_MODULES[$resourceKey] ?? null;

        if ($modules === null) {
            throw new AuthorizationException('This export resource has no licensed Workspace module mapping.');
        }

        $this->profileAccess->assertSupportsAnyModule($workspace, $modules);
    }

    public function canExportResource(Workspace $workspace, string $resourceKey, string $permission): bool
    {
        try {
            $this->assertExportResource($workspace, $resourceKey, $permission);

            return true;
        } catch (AuthorizationException) {
            return false;
        }
    }
}
