<?php

namespace Tests\Feature\VerticalReports;

use App\Models\Plan;
use App\Models\User;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OperationalReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_report_reads_real_workspace_stock_instead_of_sample_data(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فروشگاه گزارش آزمایشی'],
            ['name' => 'سازمان گزارش آزمایشی', 'business_type' => 'retail'],
        );

        app(CurrentTenant::class)->set($tenant);
        $operations = app(SharedOperationsService::class);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'vertical-report-product-0001',
            'sku' => 'REPORT-001',
            'name' => 'کالای گزارش',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'REPORT-WH',
            'name' => 'انبار گزارش',
        ]);
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '3.0000',
            'reason' => 'موجودی اولیه برای گزارش',
            'idempotency_key' => 'vertical-report-stock-0001',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.store.reports', ['workspace' => $workspace->getKey()]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/store/reports/index')
                ->where('workspace.id', $workspace->getKey())
                ->where('metrics.2.value', '1')
                ->where('metrics.2.label', 'اقلام دارای موجودی')
                ->where('canViewFinancials', true)
            );
    }
}
