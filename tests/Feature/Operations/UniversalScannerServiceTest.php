<?php

namespace Tests\Feature\Operations;

use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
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

    public function test_duplicate_legacy_barcode_can_be_repaired_by_assigning_a_new_primary_identifier(): void
    {
        [$owner, , $workspace] = $this->business('رفع تعارض بارکد قدیمی');
        $service = app(SharedOperationsService::class);
        $first = $this->product($owner, $workspace, 'SCANNER-006', null);
        $second = $this->product($owner, $workspace, 'SCANNER-007', null);

        DB::table('operations_products')
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('id', [$first, $second])
            ->update(['barcode' => 'LEGACY-DUPLICATE-01']);

        self::assertSame(
            'ambiguous',
            $service->resolveProductBarcode($workspace->getKey(), $owner, 'LEGACY-DUPLICATE-01')['status'],
        );

        $service->addProductBarcode($workspace->getKey(), $first, $owner, [
            'value' => '5901234123457',
            'format' => 'EAN-13',
            'is_primary' => true,
            'idempotency_key' => 'scanner-repair-primary-01',
        ]);

        self::assertSame(
            $first,
            $service->resolveProductBarcode($workspace->getKey(), $owner, '5901234123457', 'EAN-13')['product']['id'],
        );
        self::assertSame(
            'ambiguous',
            $service->resolveProductBarcode($workspace->getKey(), $owner, 'LEGACY-DUPLICATE-01')['status'],
        );
    }

}
