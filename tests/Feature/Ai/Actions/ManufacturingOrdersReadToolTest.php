<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\User;
use App\Services\Manufacturing\ManufacturingService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ManufacturingOrdersReadToolTest extends TestCase
{
    use RefreshDatabase;

    private CurrentWorkspace $workspaceContext;

    protected function setUp(): void
    {
        parent::setUp();

        app()->instance(CurrentTenant::class, new CurrentTenant);
        $this->workspaceContext = new CurrentWorkspace;
        app()->instance(CurrentWorkspace::class, $this->workspaceContext);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_manufacturing_order_read_uses_the_existing_scoped_service_and_returns_bounded_dto(): void
    {
        [$tenant, $workspace, $context] = $this->createBusinessContext();
        $owner = $context['user'];
        $operations = app(SharedOperationsService::class);
        $manufacturing = app(ManufacturingService::class);
        $finishedProductId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'ai-reader-finished-product-0001',
            'sku' => 'AI-READER-FG',
            'name' => 'کالای محصول نهایی آزمون',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $rawProductId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'ai-reader-raw-product-00001',
            'sku' => 'AI-READER-RAW',
            'name' => 'کالای ماده اولیه آزمون',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $rawProduct = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $rawProductId)
            ->firstOrFail();
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'AI-READER-WH',
            'name' => 'انبار آزمون دستیار',
        ]);
        $bomId = $manufacturing->storeBom($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $rawProductId,
                'unit_id' => (int) $rawProduct->unit_id,
                'quantity' => '1.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'stock',
            ]],
            'idempotency_key' => 'ai-reader-bom-create-000001',
        ]);
        $manufacturing->approveBom($workspace->getKey(), $owner, $bomId);

        $orderId = $manufacturing->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $bomId,
            'warehouse_id' => $warehouseId,
            'planned_quantity' => '2.0000',
            'idempotency_key' => 'ai-reader-order-create-000001',
        ]);

        $result = app(ToolRegistry::class)->preview('manufacturing.orders.read', [], $context);
        $order = $result['orders'][0] ?? [];

        $this->assertSame($workspace->name, $result['workspace_name']);
        $this->assertSame(today()->toDateString(), $result['as_of_date']);
        $this->assertSame(1, $result['total']);
        $this->assertFalse($result['truncated']);
        $this->assertSame($orderId, $order['id']);
        $this->assertSame('کالای محصول نهایی آزمون', $order['product_name']);
        $this->assertSame('انبار آزمون دستیار', $order['warehouse_name']);
        $this->assertSame('2.0000', $order['planned_quantity']);
        $this->assertSame('not_scheduled', $order['schedule_status']);
        $this->assertArrayNotHasKey('actual_cost', $order);
        $this->assertArrayNotHasKey('unit_cost', $order);

        $details = app(ToolRegistry::class)->preview('manufacturing.order.details.read', [
            'order_id' => $orderId,
        ], $context);

        $this->assertSame($order['order_number'], $details['order']['order_number']);
        $this->assertSame('کالای محصول نهایی آزمون', $details['order']['product_name']);
        $this->assertSame('2.0000', $details['order']['planned_quantity']);
        $this->assertCount(1, $details['materials']);
        $this->assertSame('کالای ماده اولیه آزمون', $details['materials'][0]['product_name']);
        $this->assertSame('1.0000', $details['materials'][0]['required_quantity']);
        $this->assertArrayNotHasKey('costs', $details);
        $this->assertArrayNotHasKey('operators', $details);
        $this->assertArrayNotHasKey('events', $details);
    }

    public function test_user_without_tenant_membership_cannot_read_production_orders(): void
    {
        [$tenant, $workspace] = $this->createBusinessContext();
        $member = User::factory()->create();
        $context = [
            'user' => $member,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'request_id' => 'manufacturing-reader-denied',
        ];

        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview('manufacturing.orders.read', [], $context);
    }

    public function test_user_without_tenant_membership_cannot_read_production_order_details(): void
    {
        [$tenant, $workspace] = $this->createBusinessContext();
        $member = User::factory()->create();
        $context = [
            'user' => $member,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'request_id' => 'manufacturing-detail-reader-denied',
        ];

        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview('manufacturing.order.details.read', [
            'order_id' => 1,
        ], $context);
    }

    private function createBusinessContext(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => Plan::query()->where('code', 'growth')->value('id'),
        ]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای تولید AI', 'workspace_profile' => 'industrial.factory'],
            ['name' => 'سازمان تولید AI', 'industry_type' => 'factory'],
        );
        $this->workspaceContext->set($workspace);

        return [
            $tenant,
            $workspace,
            [
                'user' => $owner,
                'tenant' => $tenant,
                'workspace' => $workspace,
                'request_id' => 'manufacturing-owner-request',
            ],
        ];
    }
}
