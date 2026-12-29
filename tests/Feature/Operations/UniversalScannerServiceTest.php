<?php

namespace Tests\Feature\Operations;

use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class UniversalScannerServiceTest extends TestCase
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
            ['name' => $name.' سازمان', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    private function product(User $owner, Workspace $workspace, string $sku, ?string $barcode = null): int
    {
        return app(SharedOperationsService::class)->storeProduct(
            $workspace->getKey(),
            $owner,
            [
                'idempotency_key' => 'scanner-product-'.$sku,
                'sku' => $sku,
                'name' => 'کالای اسکنر '.$sku,
                'type' => 'product',
                'unit' => 'عدد',
                'track_inventory' => true,
                'barcode' => $barcode,
            ],
        );
    }

    public function test_primary_and_additional_barcodes_resolve_only_inside_the_current_workspace(): void
    {
        [$owner, $tenant, $workspace] = $this->business('کاتالوگ اسکنر');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'SCANNER-001', '036000291452');

        $registeredPrimary = DB::table('operations_product_barcodes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->where('value', '036000291452')
            ->first();
        self::assertNotNull($registeredPrimary);
        self::assertSame('active', $registeredPrimary->status);
        self::assertTrue((bool) $registeredPrimary->is_primary);

        self::assertSame(
            $productId,
            $service->resolveProductBarcode($workspace->getKey(), $owner, '036000291452', 'UPC-A')['product']['id'],
        );

        $barcodeId = $service->addProductBarcode($workspace->getKey(), $productId, $owner, [
            'value' => '5901234123457',
            'format' => 'EAN-13',
            'idempotency_key' => 'scanner-alias-00000001',
        ]);

        self::assertSame(
            $productId,
            $service->resolveProductBarcode($workspace->getKey(), $owner, '5901234123457', 'EAN-13')['product']['id'],
        );
        self::assertCount(2, $service->productBarcodes($workspace->getKey(), $productId, $owner));
        self::assertSame(
            $barcodeId,
            $service->addProductBarcode($workspace->getKey(), $productId, $owner, [
                'value' => '5901234123457',
                'format' => 'EAN-13',
                'idempotency_key' => 'scanner-alias-00000001',
            ]),
        );

        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای جداگانه'],
            ['name' => 'فضای جداگانه سازمان', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        self::assertSame(
            'unknown',
            $service->resolveProductBarcode($otherWorkspace->getKey(), $owner, '5901234123457', 'EAN-13')['status'],
        );
    }


    public function test_legacy_barcode_resolution_keeps_case_sensitive_identifiers_exact_under_case_insensitive_collations(): void
    {
        [$owner, , $workspace] = $this->business('تطبیق دقیق حروف بارکد قدیمی');
        $service = app(SharedOperationsService::class);
        $storedValue = 'Scanner-Code-Case-001';
        $productId = $this->product(
            $owner,
            $workspace,
            'SCANNER-CASE-001',
            $storedValue,
        );

        $differentCase = $service->resolveProductBarcode(
            $workspace->getKey(),
            $owner,
            strtolower($storedValue),
        );

        self::assertSame('unknown', $differentCase['status']);

        $exactCase = $service->resolveProductBarcode(
            $workspace->getKey(),
            $owner,
            $storedValue,
        );

        self::assertSame('matched', $exactCase['status']);
        self::assertSame($productId, $exactCase['product']['id']);
    }

    public function test_resolver_returns_only_the_allowlisted_product_summary(): void
    {
        [$owner, , $workspace] = $this->business('حداقل‌سازی داده پاسخ اسکنر');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'SCANNER-PRIVACY-001', '036000291452');

        $result = $service->resolveProductBarcode(
            $workspace->getKey(),
            $owner,
            '036000291452',
            'UPC-A',
        );

        self::assertSame(['status', 'matched_by', 'product'], array_keys($result));
        self::assertSame(
            [
                'id',
                'name',
                'sku',
                'type',
                'unit',
                'barcode',
                'scanned_value',
                'format',
                'gs1',
            ],
            array_keys($result['product']),
        );
        self::assertSame($productId, $result['product']['id']);

        foreach ([
            'tenant_id',
            'workspace_id',
            'warehouse_id',
            'quantity',
            'available_quantity',
            'reserved_quantity',
            'average_unit_cost',
            'unit_cost',
            'total_cost',
            'purchase_price',
            'sale_price',
            'cost_price',
            'financial_account_id',
            'branch_id',
        ] as $sensitiveField) {
            self::assertArrayNotHasKey($sensitiveField, $result);
            self::assertArrayNotHasKey($sensitiveField, $result['product']);
        }
    }

    public function test_gs1_gtin_resolves_a_catalogue_barcode_and_preserves_lot_expiry_and_serial_data(): void
    {
        [$owner, , $workspace] = $this->business('شناسایی GTIN در GS1');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'SCANNER-GS1-001', '036000291452');

        $raw = ']C1010003600029145210LOT-42'."\x1D".'17251231'."\x1D".'21SERIAL-001';
        $result = $service->resolveProductBarcode(
            $workspace->getKey(),
            $owner,
            $raw,
            'GS1-128',
        );

        self::assertSame('matched', $result['status']);
        self::assertSame('gs1_gtin', $result['matched_by']);
        self::assertSame($productId, $result['product']['id']);
        self::assertSame('036000291452', $result['product']['barcode']);
        self::assertSame('00036000291452', $result['product']['gs1']['01']);
        self::assertSame('LOT-42', $result['product']['gs1']['10']);
        self::assertSame('251231', $result['product']['gs1']['17']);
        self::assertSame('SERIAL-001', $result['product']['gs1']['21']);
        self::assertSame($raw, $result['product']['scanned_value']);

        // Keyboard-wedge devices may not report a symbology. The GS separator
        // or parenthesized element syntax must still trigger bounded GS1 parsing.
        $withoutFormat = $service->resolveProductBarcode(
            $workspace->getKey(),
            $owner,
            $raw,
        );
        self::assertSame('matched', $withoutFormat['status']);
        self::assertSame('gs1_gtin', $withoutFormat['matched_by']);
        self::assertSame('LOT-42', $withoutFormat['product']['gs1']['10']);

    }

    public function test_gs1_databar_gtin_only_payload_resolves_existing_upc_alias(): void
    {
        [$owner, , $workspace] = $this->business('شناسایی GS1 DataBar');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'SCANNER-GS1-002', '036000291452');

        $result = $service->resolveProductBarcode(
            $workspace->getKey(),
            $owner,
            '00036000291452',
            'GS1 DataBar',
        );

        self::assertSame('matched', $result['status']);
        self::assertSame('gs1_gtin', $result['matched_by']);
        self::assertSame($productId, $result['product']['id']);
        self::assertSame('00036000291452', $result['product']['gs1']['01']);
    }

    public function test_gs1_databar_symbology_identifier_resolves_without_format_metadata(): void
    {
        [$owner, , $workspace] = $this->business('شناسایی DataBar با پیشوند');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'SCANNER-GS1-DATABAR-PREFIX-001', '036000291452');

        $result = $service->resolveProductBarcode(
            $workspace->getKey(),
            $owner,
            ']e000036000291452',
        );

        self::assertSame('matched', $result['status']);
        self::assertSame('gs1_gtin', $result['matched_by']);
        self::assertSame($productId, $result['product']['id']);
        self::assertSame('00036000291452', $result['product']['gs1']['01']);
    }

    public function test_gs1_gtin_prefers_an_active_alias_over_an_inactive_historical_alias(): void
    {
        [$owner, , $workspace] = $this->business('اولویت بارکد فعال GS1');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'SCANNER-GS1-ACTIVE-001', '0036000291452');

        $activeAliasId = $service->addProductBarcode($workspace->getKey(), $productId, $owner, [
            'value' => '036000291452',
            'format' => 'UPC-A',
            'idempotency_key' => 'scanner-gs1-active-alias-001',
        ]);
        $primary = collect($service->productBarcodes($workspace->getKey(), $productId, $owner))
            ->firstWhere('value', '0036000291452');

        self::assertNotNull($primary);
        self::assertNotNull($primary['id']);

        $service->removeProductBarcode(
            $workspace->getKey(),
            $productId,
            (int) $primary['id'],
            $owner,
            'scanner-gs1-inactive-primary-001',
        );

        $result = $service->resolveProductBarcode(
            $workspace->getKey(),
            $owner,
            '00036000291452',
            'GS1 DataBar',
        );

        self::assertSame('matched', $result['status']);
        self::assertSame($productId, $result['product']['id']);
        self::assertSame('036000291452', $result['product']['barcode']);
        self::assertSame($activeAliasId, collect($service->productBarcodes($workspace->getKey(), $productId, $owner))
            ->firstWhere('value', '036000291452')['id']);
    }

    public function test_gs1_resolver_uses_active_legacy_equivalent_when_exact_registry_row_is_inactive(): void
    {
        [$owner, , $workspace] = $this->business('بارکد معادل فعال در GS1');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'SCANNER-GS1-INACTIVE-001', '036000291452');

        $exactGtinId = $service->addProductBarcode($workspace->getKey(), $productId, $owner, [
            'value' => '00036000291452',
            'format' => 'GS1 DataBar',
            'idempotency_key' => 'scanner-gs1-direct-gtin-001',
        ]);
        $service->removeProductBarcode(
            $workspace->getKey(),
            $productId,
            $exactGtinId,
            $owner,
            'scanner-gs1-direct-gtin-remove-01',
        );

        $result = $service->resolveProductBarcode(
            $workspace->getKey(),
            $owner,
            '00036000291452',
            'GS1 DataBar',
        );

        self::assertSame('matched', $result['status']);
        self::assertSame('gs1_gtin', $result['matched_by']);
        self::assertSame($productId, $result['product']['id']);
        self::assertSame('036000291452', $result['product']['barcode']);
    }

    public function test_gs1_resolver_rejects_direct_and_equivalent_aliases_owned_by_different_products(): void
    {
        [$owner, , $workspace] = $this->business('ابهام بین GTIN و UPC');
        $service = app(SharedOperationsService::class);
        $directProductId = $this->product($owner, $workspace, 'SCANNER-GS1-DIRECT-001', null);
        $aliasProductId = $this->product($owner, $workspace, 'SCANNER-GS1-ALIAS-001', '036000291452');

        $service->addProductBarcode($workspace->getKey(), $directProductId, $owner, [
            'value' => '00036000291452',
            'format' => 'GS1 DataBar',
            'idempotency_key' => 'scanner-gs1-direct-owner-001',
        ]);

        $result = $service->resolveProductBarcode(
            $workspace->getKey(),
            $owner,
            '00036000291452',
            'GS1 DataBar',
        );

        self::assertSame('ambiguous', $result['status']);
        self::assertNotSame($directProductId, $aliasProductId);
    }

    public function test_a_workspace_barcode_cannot_be_assigned_to_a_second_product(): void
    {
        [$owner, , $workspace] = $this->business('یکتایی بارکد');
        $service = app(SharedOperationsService::class);
        $first = $this->product($owner, $workspace, 'SCANNER-002', null);
        $second = $this->product($owner, $workspace, 'SCANNER-003', null);

        $service->addProductBarcode($workspace->getKey(), $first, $owner, [
            'value' => '4006381333931',
            'format' => 'EAN-13',
            'idempotency_key' => 'scanner-unique-0000001',
        ]);

        try {
            $service->addProductBarcode($workspace->getKey(), $second, $owner, [
                'value' => '4006381333931',
                'format' => 'EAN-13',
                'idempotency_key' => 'scanner-unique-0000002',
            ]);
            self::fail('A barcode must not resolve to two products in one workspace.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('value', $exception->errors());
        }
    }

    public function test_removing_primary_promotes_the_oldest_active_alias_without_deleting_history(): void
    {
        [$owner, , $workspace] = $this->business('تغییر بارکد اصلی');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'SCANNER-004', '036000291452');

        $firstAlias = $service->addProductBarcode($workspace->getKey(), $productId, $owner, [
            'value' => '5901234123457',
            'format' => 'EAN-13',
            'idempotency_key' => 'scanner-promote-000001',
        ]);
        $secondAlias = $service->addProductBarcode($workspace->getKey(), $productId, $owner, [
            'value' => '4006381333931',
            'format' => 'EAN-13',
            'idempotency_key' => 'scanner-promote-000002',
        ]);

        // The original legacy barcode is primary and is reconciled to the
        // registry when the first alias is added.
        $primary = collect($service->productBarcodes($workspace->getKey(), $productId, $owner))
            ->firstWhere('is_primary', true);
        self::assertSame('036000291452', $primary['value']);

        $service->removeProductBarcode(
            $workspace->getKey(),
            $productId,
            (int) $primary['id'],
            $owner,
            'scanner-remove-primary-001',
        );

        $after = collect($service->productBarcodes($workspace->getKey(), $productId, $owner));
        self::assertSame($firstAlias, (int) $after->firstWhere('is_primary', true)['id']);
        self::assertSame(
            '5901234123457',
            $service->resolveProductBarcode($workspace->getKey(), $owner, '5901234123457', 'EAN-13')['product']['barcode'],
        );
        self::assertTrue($after->contains(fn (array $row): bool => (int) ($row['id'] ?? 0) === $secondAlias));
    }

    public function test_a_removed_barcode_stays_reserved_and_resolves_as_inactive(): void
    {
        [$owner, , $workspace] = $this->business('بارکد غیرفعال');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'SCANNER-005', null);
        $barcodeId = $service->addProductBarcode($workspace->getKey(), $productId, $owner, [
            'value' => '96385074',
            'format' => 'EAN-8',
            'idempotency_key' => 'scanner-remove-000001',
        ]);

        $service->removeProductBarcode(
            $workspace->getKey(),
            $productId,
            $barcodeId,
            $owner,
            'scanner-remove-event-00001',
        );

        self::assertSame(
            'inactive',
            $service->resolveProductBarcode($workspace->getKey(), $owner, '96385074', 'EAN-8')['status'],
        );
    }


    public function test_product_primary_barcode_changes_reconcile_the_registry_without_dropping_old_aliases(): void
    {
        [$owner, $tenant, $workspace] = $this->business('همگام‌سازی بارکد اصلی');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'SCANNER-SYNC-001', '036000291452');

        $aliasId = $service->addProductBarcode($workspace->getKey(), $productId, $owner, [
            'value' => '5901234123457',
            'format' => 'EAN-13',
            'idempotency_key' => 'scanner-sync-alias-0001',
        ]);

        $service->updateProduct($workspace->getKey(), $productId, $owner, [
            'idempotency_key' => 'scanner-sync-update-0001',
            'name' => 'کالای قابل ویرایش',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
            'barcode' => '5901234123457',
        ]);

        $rows = collect($service->productBarcodes($workspace->getKey(), $productId, $owner));
        $oldPrimary = $rows->firstWhere('value', '036000291452');
        $newPrimary = $rows->firstWhere('value', '5901234123457');

        self::assertNotNull($oldPrimary);
        self::assertNotNull($newPrimary);
        self::assertSame('active', $oldPrimary['status']);
        self::assertFalse($oldPrimary['is_primary']);
        self::assertSame($aliasId, (int) $newPrimary['id']);
        self::assertTrue($newPrimary['is_primary']);
        self::assertSame(
            $productId,
            $service->resolveProductBarcode($workspace->getKey(), $owner, '5901234123457', 'EAN-13')['product']['id'],
        );
        self::assertSame(
            $productId,
            $service->resolveProductBarcode($workspace->getKey(), $owner, '036000291452', 'UPC-A')['product']['id'],
        );
        self::assertSame('5901234123457', DB::table('operations_products')->where('id', $productId)->value('barcode'));

        $firstChange = DB::table('operations_product_barcode_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->where('event_type', 'barcode_primary_changed')
            ->first();
        self::assertNotNull($firstChange);
        $firstChangeMetadata = json_decode((string) $firstChange->metadata, true);
        self::assertSame(hash('sha256', '036000291452'), $firstChangeMetadata['previous_primary_value_hash']);

        $service->updateProduct($workspace->getKey(), $productId, $owner, [
            'idempotency_key' => 'scanner-sync-update-back-0001',
            'name' => 'کالای قابل ویرایش',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
            'barcode' => '036000291452',
        ]);
        $service->updateProduct($workspace->getKey(), $productId, $owner, [
            'idempotency_key' => 'scanner-sync-update-forward-0001',
            'name' => 'کالای قابل ویرایش',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
            'barcode' => '5901234123457',
        ]);

        $primaryChangeEvents = DB::table('operations_product_barcode_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->where('event_type', 'barcode_primary_changed')
            ->orderBy('id')
            ->get();
        self::assertCount(3, $primaryChangeEvents);
        self::assertSame(
            3,
            $primaryChangeEvents->pluck('idempotency_key')->unique()->count(),
        );
        $lastChangeMetadata = json_decode((string) $primaryChangeEvents->last()->metadata, true);
        self::assertSame(hash('sha256', '036000291452'), $lastChangeMetadata['previous_primary_value_hash']);
    }

    public function test_catalog_product_create_and_update_cannot_claim_another_products_registered_alias(): void
    {
        [$owner, $tenant, $workspace] = $this->business('جلوگیری از تداخل بارکد کاتالوگ');
        $service = app(SharedOperationsService::class);
        $firstProduct = $this->product($owner, $workspace, 'SCANNER-ALIAS-OWNER', null);

        $service->addProductBarcode($workspace->getKey(), $firstProduct, $owner, [
            'value' => '4006381333931',
            'format' => 'EAN-13',
            'idempotency_key' => 'scanner-alias-owner-0001',
        ]);

        try {
            $service->storeProduct($workspace->getKey(), $owner, [
                'idempotency_key' => 'scanner-alias-create-conflict',
                'name' => 'کالای دارای بارکد تکراری',
                'type' => 'product',
                'unit' => 'عدد',
                'track_inventory' => true,
                'barcode' => '4006381333931',
            ]);
            self::fail('A new primary barcode must not claim another product alias.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('barcode', $exception->errors());
        }

        $secondProduct = $this->product($owner, $workspace, 'SCANNER-ALIAS-UPDATE', null);
        try {
            $service->updateProduct($workspace->getKey(), $secondProduct, $owner, [
                'idempotency_key' => 'scanner-alias-update-conflict',
                'name' => 'کالای دوم',
                'type' => 'product',
                'unit' => 'عدد',
                'track_inventory' => true,
                'barcode' => '4006381333931',
            ]);
            self::fail('An existing product update must not claim another product alias.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('barcode', $exception->errors());
        }

        self::assertNull(DB::table('operations_products')->where('id', $secondProduct)->value('barcode'));
        self::assertSame(
            $firstProduct,
            $service->resolveProductBarcode($workspace->getKey(), $owner, '4006381333931', 'EAN-13')['product']['id'],
        );
    }

    public function test_clearing_the_primary_product_barcode_deactivates_it_but_keeps_other_aliases(): void
    {
        [$owner, , $workspace] = $this->business('پاک‌کردن بارکد اصلی');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'SCANNER-CLEAR-001', '036000291452');

        $aliasId = $service->addProductBarcode($workspace->getKey(), $productId, $owner, [
            'value' => '5901234123457',
            'format' => 'EAN-13',
            'idempotency_key' => 'scanner-clear-alias-0001',
        ]);

        $service->updateProduct($workspace->getKey(), $productId, $owner, [
            'idempotency_key' => 'scanner-clear-primary-01',
            'name' => 'کالای بدون بارکد اصلی',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
            'barcode' => null,
        ]);

        $rows = collect($service->productBarcodes($workspace->getKey(), $productId, $owner));
        $oldPrimary = $rows->firstWhere('value', '036000291452');
        $remainingAlias = $rows->firstWhere('value', '5901234123457');

        self::assertSame('inactive', $oldPrimary['status']);
        self::assertFalse($oldPrimary['is_primary']);
        self::assertSame($aliasId, (int) $remainingAlias['id']);
        self::assertSame('active', $remainingAlias['status']);
        self::assertFalse($remainingAlias['is_primary']);
        self::assertSame('inactive', $service->resolveProductBarcode($workspace->getKey(), $owner, '036000291452', 'UPC-A')['status']);
        self::assertSame($productId, $service->resolveProductBarcode($workspace->getKey(), $owner, '5901234123457', 'EAN-13')['product']['id']);
        self::assertNull(DB::table('operations_products')->where('id', $productId)->value('barcode'));
    }

    public function test_unregistered_legacy_primary_is_visible_and_reconciled_when_an_alias_is_added(): void
    {
        [$owner, , $workspace] = $this->business('سازگاری بارکد قدیمی');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'SCANNER-006', '036000291452');

        // Simulate a legacy deployment that has the primary column but not its registry row.
        DB::table('operations_product_barcodes')
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->where('value', '036000291452')
            ->delete();

        $legacy = collect($service->productBarcodes($workspace->getKey(), $productId, $owner))
            ->firstWhere('value', '036000291452');

        self::assertNotNull($legacy);
        self::assertTrue($legacy['is_legacy']);
        self::assertTrue($legacy['is_primary']);
        self::assertNull($legacy['id']);

        $aliasId = $service->addProductBarcode($workspace->getKey(), $productId, $owner, [
            'value' => '5901234123457',
            'format' => 'EAN-13',
            'idempotency_key' => 'scanner-legacy-alias-0001',
        ]);

        $after = collect($service->productBarcodes($workspace->getKey(), $productId, $owner));
        $reconciledLegacy = $after->firstWhere('value', '036000291452');

        self::assertFalse($reconciledLegacy['is_legacy']);
        self::assertNotNull($reconciledLegacy['id']);
        self::assertTrue($reconciledLegacy['is_primary']);
        self::assertSame($aliasId, (int) $after->firstWhere('value', '5901234123457')['id']);
    }

    public function test_resolver_and_barcode_registry_reject_company_internal_gs1_ais(): void
    {
        [$owner, , $workspace] = $this->business('مرز امنیتی شناسه داخلی GS1');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'SCANNER-GS1-PRIVATE-002', '036000291452');

        foreach ([
            '(01)00036000291452(91)PRIVATE-PARTNER',
            '(01)00036000291452(99)PRIVATE-REF',
        ] as $privateValue) {
            try {
                $service->resolveProductBarcode($workspace->getKey(), $owner, $privateValue, 'GS1-128');
                self::fail('Resolver must reject company-internal GS1 fields.');
            } catch (ValidationException) {
                self::assertTrue(true);
            }

            try {
                $service->addProductBarcode($workspace->getKey(), $productId, $owner, [
                    'value' => $privateValue,
                    'format' => 'GS1-128',
                    'is_primary' => false,
                    'idempotency_key' => 'scanner-private-'.substr(hash('sha256', $privateValue), 0, 20),
                ]);
                self::fail('Catalog registration must reject company-internal GS1 fields.');
            } catch (ValidationException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_workspace_member_can_resolve_and_list_barcodes_but_cannot_manage_them(): void
    {
        [$owner, $tenant, $workspace] = $this->business('مجوزهای اسکنر');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'SCANNER-PERMISSIONS-001', '036000291452');

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        self::assertSame(
            $productId,
            $service->resolveProductBarcode($workspace->getKey(), $member, '036000291452', 'UPC-A')['product']['id'],
        );
        $barcodes = $service->productBarcodes($workspace->getKey(), $productId, $member);
        self::assertNotEmpty($barcodes);
        $primary = collect($barcodes)->firstWhere('is_primary', true);
        self::assertNotNull($primary);

        try {
            $service->addProductBarcode($workspace->getKey(), $productId, $member, [
                'value' => '5901234123457',
                'format' => 'EAN-13',
                'is_primary' => false,
                'idempotency_key' => 'scanner-member-denied-add-001',
            ]);
            self::fail('A member with store.view but without store.manage must not register barcodes.');
        } catch (AuthorizationException) {
            self::assertTrue(true);
        }

        try {
            $service->removeProductBarcode(
                $workspace->getKey(),
                $productId,
                (int) $primary['id'],
                $member,
                'scanner-member-denied-remove-001',
            );
            self::fail('A member with store.view but without store.manage must not deactivate barcodes.');
        } catch (AuthorizationException) {
            self::assertTrue(true);
        }

        self::assertSame(1, count($service->productBarcodes($workspace->getKey(), $productId, $owner)));
    }

    public function test_product_barcode_registry_rejects_lot_expiry_and_serial_specific_gs1_values(): void
    {
        [$owner, , $workspace] = $this->business('ممانعت از ثبت بارکد بچ و سریال');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'SCANNER-GS1-ALIAS-001', '036000291452');

        $values = [
            '(01)00036000291452(10)LOT-42',
            '(01)00036000291452(17)251231',
            '(01)00036000291452(21)SERIAL-001',
        ];

        foreach ($values as $index => $value) {
            try {
                $service->addProductBarcode($workspace->getKey(), $productId, $owner, [
                    'value' => $value,
                    'format' => 'GS1-128',
                    'idempotency_key' => 'scanner-gs1-meta-alias-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                ]);
                self::fail('Lot, expiry and serial-specific GS1 values must not become product aliases.');
            } catch (ValidationException $exception) {
                self::assertArrayHasKey('value', $exception->errors());
            }
        }

        self::assertCount(1, $service->productBarcodes($workspace->getKey(), $productId, $owner));
    }

    public function test_primary_product_barcode_rejects_lot_expiry_and_serial_payloads_on_create_and_update(): void
    {
        [$owner, , $workspace] = $this->business('مرز شناسه اصلی کالا');
        $service = app(SharedOperationsService::class);

        $supplementalValues = [
            '(01)00036000291452(10)LOT-42',
            '(01)00036000291452(17)251231',
            '(01)00036000291452(21)SERIAL-001',
        ];

        foreach ($supplementalValues as $index => $value) {
            try {
                $service->storeProduct($workspace->getKey(), $owner, [
                    'idempotency_key' => 'scanner-primary-create-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                    'name' => 'کالای دارای بارکد غیرمجاز',
                    'type' => 'product',
                    'unit' => 'عدد',
                    'track_inventory' => true,
                    'barcode' => $value,
                ]);
                self::fail('Supplemental GS1 data must not be persisted as a primary product barcode.');
            } catch (ValidationException $exception) {
                self::assertArrayHasKey('barcode', $exception->errors());
            }
        }

        $productId = $this->product($owner, $workspace, 'SCANNER-PRIMARY-UPDATE-001', '036000291452');
        foreach ($supplementalValues as $index => $value) {
            try {
                $service->updateProduct($workspace->getKey(), $productId, $owner, [
                    'idempotency_key' => 'scanner-primary-update-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                    'name' => 'کالای قابل ویرایش',
                    'type' => 'product',
                    'unit' => 'عدد',
                    'track_inventory' => true,
                    'barcode' => $value,
                ]);
                self::fail('Supplemental GS1 data must not replace the primary product barcode.');
            } catch (ValidationException $exception) {
                self::assertArrayHasKey('barcode', $exception->errors());
            }
        }

        self::assertCount(1, $service->productBarcodes($workspace->getKey(), $productId, $owner));
    }

    public function test_legacy_supplemental_gs1_values_are_not_backfilled_or_resolved_as_product_barcodes(): void
    {
        [$owner, $tenant, $workspace] = $this->business('بارکد GS1 قدیمی دارای بچ');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'SCANNER-LEGACY-GS1-001');
        $legacyValue = '(01)00036000291452(10)LOT-LEGACY-42';

        DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $productId)
            ->update(['barcode' => $legacyValue]);

        $migration = require database_path('migrations/2026_12_26_141500_create_operations_product_barcodes.php');
        $backfill = new \ReflectionMethod($migration, 'backfillLegacyBarcodes');
        $backfill->setAccessible(true);
        $backfill->invoke($migration);

        self::assertDatabaseMissing('operations_product_barcodes', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'value_hash' => hash('sha256', $legacyValue),
        ]);

        // Simulate an invalid row left by an earlier release. It remains visible
        // for remediation but cannot resolve or be treated as an active alias.
        DB::table('operations_product_barcodes')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'value' => $legacyValue,
            'value_hash' => hash('sha256', $legacyValue),
            'format' => 'GS1-128',
            'is_primary' => true,
            'status' => 'active',
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $listed = collect($service->productBarcodes($workspace->getKey(), $productId, $owner))
            ->firstWhere('value', $legacyValue);
        self::assertNotNull($listed);
        self::assertSame('inactive', $listed['status']);

        self::assertSame(
            'unknown',
            $service->resolveProductBarcode($workspace->getKey(), $owner, $legacyValue, 'GS1-128')['status'],
        );
    }
}
