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

        if ($permission === 'finance.view') {
            $modules = self::FINANCIAL_EXPORT_MODULES[$resourceKey] ?? null;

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
        fwrite(STDERR, '[export-policy] start '.$resourceKey.PHP_EOL);
        try {
            $this->assertExportResource($workspace, $resourceKey, $permission);
            fwrite(STDERR, '[export-policy] allowed '.$resourceKey.PHP_EOL);

            return true;
        } catch (AuthorizationException) {
            fwrite(STDERR, '[export-policy] denied '.$resourceKey.PHP_EOL);
            return false;
        }
    }
}
