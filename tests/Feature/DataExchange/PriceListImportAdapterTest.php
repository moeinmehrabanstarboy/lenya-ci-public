<?php

namespace Tests\Feature\DataExchange;

use App\Models\Plan;
use App\Models\User;
use App\Services\DataExchange\ExportAdapterRegistry;
use App\Services\DataExchange\ImportAdapterRegistry;
use App\Services\DataExchange\PriceListImportAdapter;
use App\Services\DataExchange\PriceListsExportAdapter;
use App\Services\Operations\SharedOperationsService;
use App\Services\Operations\StoreCatalogExtensionService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class PriceListImportAdapterTest extends TestCase
{
    use RefreshDatabase;

    private function business(string $name): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name],
            ['name' => $name.' organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    private function product(User $owner, int $workspaceId, string $sku, string $name): int
    {
        return app(SharedOperationsService::class)->storeProduct($workspaceId, $owner, [
            'idempotency_key' => 'price-list-import-product-'.$sku,
            'sku' => $sku,
            'name' => $name,
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
    }

    public function test_price_list_import_creates_one_list_with_multiple_items_and_exports_the_same_source_reference(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Price list batch import');
        $workspaceId = (int) $workspace->getKey();
        $firstProduct = $this->product($owner, $workspaceId, 'PL-IMPORT-01', 'First imported product');
        $secondProduct = $this->product($owner, $workspaceId, 'PL-IMPORT-02', 'Second imported product');
        $firstSku = (string) DB::table('operations_products')->where('id', $firstProduct)->value('sku');
        $secondSku = (string) DB::table('operations_products')->where('id', $secondProduct)->value('sku');

        $adapter = app(ImportAdapterRegistry::class)->get('price_lists');
        $this->assertInstanceOf(PriceListImportAdapter::class, $adapter);
        $rows = [
            [
                'source_reference' => 'ERP-PRICE-LIST-2026-001',
                'name' => 'Summer USD prices',
                'currency' => 'USD',
                'branch_code' => '',
                'valid_from' => '2026-12-01',
                'valid_until' => '2027-03-31',
                'product_sku' => $firstSku,
                'unit_price' => '10.25',
            ],
            [
                'source_reference' => 'ERP-PRICE-LIST-2026-001',
                'name' => 'Summer USD prices',
                'currency' => 'USD',
                'branch_code' => '',
                'valid_from' => '2026-12-01',
                'valid_until' => '2027-03-31',
                'product_sku' => $secondSku,
                'unit_price' => '4.75',
            ],
        ];

        $this->assertSame($adapter->groupKey($rows[0]), $adapter->groupKey($rows[1]));
        $this->assertSame([], $adapter->validateGroup($rows, (int) $tenant->getKey(), $workspaceId));
        foreach ($rows as $row) {
            $this->assertSame([], $adapter->validateRow($row, (int) $tenant->getKey(), $workspaceId));
        }

        $result = $adapter->importGroup(
            app(SharedOperationsService::class),
            $workspaceId,
            $owner,
            $rows,
            null,
            'reject',
            'data-import:price-list:group:'.$adapter->groupKey($rows[0]),
        );

        $this->assertSame('imported', $result['status']);
        $this->assertNotNull($result['resource_id']);
        $this->assertDatabaseHas('operations_price_lists', [
            'id' => $result['resource_id'],
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'source_reference' => 'ERP-PRICE-LIST-2026-001',
            'name' => 'Summer USD prices',
            'currency' => 'USD',
            'status' => 'active',
        ]);
        $this->assertSame(2, DB::table('operations_price_list_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('price_list_id', $result['resource_id'])
            ->count());
        $this->assertDatabaseHas('operations_price_list_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'price_list_id' => $result['resource_id'],
            'product_id' => $firstProduct,
            'unit_price' => '10.2500',
        ]);
        $this->assertDatabaseHas('operations_price_list_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'price_list_id' => $result['resource_id'],
            'product_id' => $secondProduct,
            'unit_price' => '4.7500',
        ]);

        $exportAdapter = app(ExportAdapterRegistry::class)->get('price_lists');
        $this->assertInstanceOf(PriceListsExportAdapter::class, $exportAdapter);
        $exported = iterator_to_array($exportAdapter->rows(
            (int) $tenant->getKey(),
            $workspaceId,
            [],
            null,
        ));
        $this->assertCount(2, $exported);
        $this->assertSame(
            ['ERP-PRICE-LIST-2026-001', 'ERP-PRICE-LIST-2026-001'],
            array_column($exported, 'source_reference'),
        );
    }

    public function test_duplicate_price_list_import_can_skip_or_update_items_but_cannot_change_header(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Price list duplicate handling');
        $workspaceId = (int) $workspace->getKey();
        $productId = $this->product($owner, $workspaceId, 'PL-DUP-01', 'Duplicate handling product');
        $sku = (string) DB::table('operations_products')->where('id', $productId)->value('sku');
        $adapter = new PriceListImportAdapter();
        $operations = app(SharedOperationsService::class);
        $base = [
            'source_reference' => 'ERP-PRICE-LIST-DUP-001',
            'name' => 'Duplicate USD list',
            'currency' => 'USD',
            'branch_code' => '',
            'valid_from' => '',
            'valid_until' => '',
            'product_sku' => $sku,
            'unit_price' => '12.50',
        ];

        $created = $adapter->importGroup(
            $operations,
            $workspaceId,
            $owner,
            [$base],
            null,
            'reject',
            'price-list-duplicate-initial-key',
        );
        $this->assertSame('imported', $created['status']);

        $duplicate = $adapter->findDuplicate((int) $tenant->getKey(), $workspaceId, $base);
        $this->assertNotNull($duplicate);

        $skipRow = [...$base, 'unit_price' => '13.50'];
        $skip = $adapter->importGroup(
            $operations,
            $workspaceId,
            $owner,
            [$skipRow],
            $duplicate,
            'skip',
            'price-list-duplicate-skip-key',
        );
        $this->assertSame('skipped', $skip['status']);
        $this->assertSame((int) $created['resource_id'], (int) $skip['resource_id']);
        $this->assertDatabaseHas('operations_price_list_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'price_list_id' => $created['resource_id'],
            'product_id' => $productId,
            'unit_price' => '12.5000',
        ]);

        $updatedRow = [...$base, 'unit_price' => '14.75'];
        $update = $adapter->importGroup(
            $operations,
            $workspaceId,
            $owner,
            [$updatedRow],
            $duplicate,
            'update',
            'price-list-duplicate-update-key',
        );
        $this->assertSame('imported', $update['status']);
        $this->assertDatabaseHas('operations_price_list_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'price_list_id' => $created['resource_id'],
            'product_id' => $productId,
            'unit_price' => '14.7500',
        ]);

        $changedHeader = [...$base, 'currency' => 'EUR'];
        $changedHeaderResult = $adapter->importGroup(
            $operations,
            $workspaceId,
            $owner,
            [$changedHeader],
            $duplicate,
            'update',
            'price-list-duplicate-header-key',
        );
        $this->assertSame('rejected', $changedHeaderResult['status']);
        $this->assertSame('USD', (string) DB::table('operations_price_lists')
            ->where('id', $created['resource_id'])
            ->value('currency'));
    }

    public function test_grouped_import_rechecks_source_reference_after_a_stale_dry_run_snapshot(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Price list duplicate race protection');
        $workspaceId = (int) $workspace->getKey();
        $productId = $this->product($owner, $workspaceId, 'PL-RACE-01', 'Concurrent price list product');
        $sku = (string) DB::table('operations_products')->where('id', $productId)->value('sku');
        $adapter = new PriceListImportAdapter();
        $catalog = app(StoreCatalogExtensionService::class);
        $operations = app(SharedOperationsService::class);
        $row = [
            'source_reference' => 'ERP-PRICE-LIST-RACE-001',
            'name' => 'Concurrent USD list',
            'currency' => 'USD',
            'branch_code' => '',
            'valid_from' => '',
            'valid_until' => '',
            'product_sku' => $sku,
            'unit_price' => '10.00',
        ];

        // Simulate a duplicate created after Dry Run but before group processing.
        $staleDuplicate = $adapter->findDuplicate((int) $tenant->getKey(), $workspaceId, $row);
        $this->assertNull($staleDuplicate);

        $listId = $catalog->createPriceList($workspaceId, $owner, [
            'name' => $row['name'],
            'currency' => $row['currency'],
            'source_reference' => $row['source_reference'],
            'idempotency_key' => 'price-list-race-existing-list',
        ]);
        $catalog->setPriceListItem($workspaceId, $listId, $productId, $owner, '10.00');

        $changedPrice = [...$row, 'unit_price' => '15.00'];
        $skipped = $adapter->importGroup(
            $operations,
            $workspaceId,
            $owner,
            [$changedPrice],
            $staleDuplicate,
            'skip',
            'price-list-race-skip',
        );

        $this->assertSame('skipped', $skipped['status']);
        $this->assertSame($listId, (int) $skipped['resource_id']);
        $this->assertDatabaseHas('operations_price_list_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'price_list_id' => $listId,
            'product_id' => $productId,
            'unit_price' => '10.0000',
        ]);

        $updated = $adapter->importGroup(
            $operations,
            $workspaceId,
            $owner,
            [$changedPrice],
            $staleDuplicate,
            'update',
            'price-list-race-update',
        );

        $this->assertSame('imported', $updated['status']);
        $this->assertSame($listId, (int) $updated['resource_id']);
        $this->assertDatabaseHas('operations_price_list_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'price_list_id' => $listId,
            'product_id' => $productId,
            'unit_price' => '15.0000',
        ]);
    }

    public function test_price_list_creation_rejects_duplicate_source_reference_before_database_constraint(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Price list source reference uniqueness');
        $workspaceId = (int) $workspace->getKey();
        $catalog = app(StoreCatalogExtensionService::class);
        $catalog->createPriceList($workspaceId, $owner, [
            'name' => 'Original reference',
            'currency' => 'USD',
            'source_reference' => 'ERP-PRICE-LIST-UNIQUE-001',
            'idempotency_key' => 'price-list-source-reference-first',
        ]);

        try {
            $catalog->createPriceList($workspaceId, $owner, [
                'name' => 'Duplicate reference',
                'currency' => 'USD',
                'source_reference' => 'ERP-PRICE-LIST-UNIQUE-001',
                'idempotency_key' => 'price-list-source-reference-second',
            ]);
            $this->fail('A duplicate source reference must be rejected as a validation error.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('source_reference', $exception->errors());
        }

        $this->assertSame(1, DB::table('operations_price_lists')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('source_reference', 'ERP-PRICE-LIST-UNIQUE-001')
            ->count());
    }

    public function test_price_list_export_applies_branch_scope_in_the_query(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Price list branch-scoped export');
        $workspaceId = (int) $workspace->getKey();
        $branchService = app(CreateBranch::class);
        $firstBranch = $branchService->execute($workspace, $owner, ['name' => 'North price branch']);
        $secondBranch = $branchService->execute($workspace, $owner, ['name' => 'South price branch']);
        $productId = $this->product($owner, $workspaceId, 'PL-BRANCH-01', 'Branch scoped price product');
        $catalog = app(StoreCatalogExtensionService::class);

        $create = static function (?int $branchId, string $name, string $reference) use (
            $catalog,
            $owner,
            $workspaceId,
            $productId,
        ): int {
            $listId = $catalog->createPriceList($workspaceId, $owner, [
                'name' => $name,
                'currency' => 'USD',
                'branch_id' => $branchId,
                'source_reference' => $reference,
                'idempotency_key' => hash('sha256', 'price-list-branch-export:'.$reference),
            ]);
            $catalog->setPriceListItem($workspaceId, $listId, $productId, $owner, '10.00');

            return $listId;
        };

        $workspaceWideId = $create(null, 'Workspace-wide price list', 'ERP-PL-WS-001');
        $northId = $create((int) $firstBranch->getKey(), 'North prices', 'ERP-PL-NORTH-001');
        $southId = $create((int) $secondBranch->getKey(), 'South prices', 'ERP-PL-SOUTH-001');

        $adapter = app(ExportAdapterRegistry::class)->get('price_lists');
        $this->assertSame('finance.view', $adapter->permission());
        $rows = iterator_to_array($adapter->rows(
            (int) $tenant->getKey(),
            $workspaceId,
            [],
            [(int) $firstBranch->getKey()],
        ));

        $references = array_column($rows, 'source_reference');
        $this->assertContains('ERP-PL-WS-001', $references);
        $this->assertContains('ERP-PL-NORTH-001', $references);
        $this->assertNotContains('ERP-PL-SOUTH-001', $references);

        $northOnly = iterator_to_array($adapter->rows(
            (int) $tenant->getKey(),
            $workspaceId,
            ['branch_id' => (int) $secondBranch->getKey()],
            [(int) $firstBranch->getKey()],
        ));
        $this->assertSame([], $northOnly);

        $this->assertDatabaseHas('operations_price_lists', [
            'id' => $workspaceWideId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'branch_id' => null,
        ]);
        $this->assertDatabaseHas('operations_price_lists', [
            'id' => $northId,
            'branch_id' => $firstBranch->getKey(),
        ]);
        $this->assertDatabaseHas('operations_price_lists', [
            'id' => $southId,
            'branch_id' => $secondBranch->getKey(),
        ]);
    }

    public function test_price_list_import_rejects_currency_rounding_and_inconsistent_group_fields(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Price list precision validation');
        $workspaceId = (int) $workspace->getKey();
        $productId = $this->product($owner, $workspaceId, 'PL-PRECISION-01', 'Precision product');
        $sku = (string) DB::table('operations_products')->where('id', $productId)->value('sku');
        $adapter = new PriceListImportAdapter();
        $base = [
            'source_reference' => 'ERP-IRR-PRICE-LIST-001',
            'name' => 'IRR prices',
            'currency' => 'IRR',
            'branch_code' => '',
            'valid_from' => '',
            'valid_until' => '',
            'product_sku' => $sku,
            'unit_price' => '100.5',
        ];

        $errors = $adapter->validateRow($base, (int) $tenant->getKey(), $workspaceId);
        $this->assertArrayHasKey('unit_price', $errors);

        $twoProducts = [
            $base,
            [...$base, 'currency' => 'USD'],
        ];
        $groupErrors = $adapter->validateGroup($twoProducts, (int) $tenant->getKey(), $workspaceId);
        $this->assertArrayHasKey('currency', $groupErrors);

        $this->assertSame(0, DB::table('operations_price_lists')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->count());
    }
}
