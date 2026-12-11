<?php

namespace Tests\Feature\Restaurant;

use App\Models\Plan;
use App\Models\User;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RestaurantInventoryRecipeWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_recipe_preview_reports_requirements_and_shortages_without_reserving_stock(): void
    {
        [$owner, $tenant, $workspace, $branch, $menuItemId, $productId, $warehouseId] =
            $this->configuredRestaurant('3.0000', '1.2500');

        $previewRoute = route('workspaces.restaurant.menu-items.recipe.preview', [
            $workspace->getKey(),
            $branch->id,
            $menuItemId,
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->getJson($previewRoute.'?servings=2')
            ->assertOk()
            ->assertJsonPath('menuItemId', $menuItemId)
            ->assertJsonPath('recipeRevision', 1)
            ->assertJsonPath('servings', 2)
            ->assertJsonPath('canProduce', true)
            ->assertJsonPath('previewOnly', true)
            ->assertJsonPath('ingredients.0.productId', $productId)
            ->assertJsonPath('ingredients.0.requiredQuantity', '2.5000')
            ->assertJsonPath('ingredients.0.availableQuantity', '3.0000')
            ->assertJsonPath('ingredients.0.shortfallQuantity', '0.0000')
            ->assertJsonPath('ingredients.0.sufficient', true);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->getJson($previewRoute.'?servings=3')
            ->assertOk()
            ->assertJsonPath('servings', 3)
            ->assertJsonPath('canProduce', false)
            ->assertJsonPath('previewOnly', true)
            ->assertJsonPath('ingredients.0.requiredQuantity', '3.7500')
            ->assertJsonPath('ingredients.0.availableQuantity', '3.0000')
            ->assertJsonPath('ingredients.0.shortfallQuantity', '0.7500')
            ->assertJsonPath('ingredients.0.sufficient', false);

        $this->assertSame(0, DB::table('restaurant_order_ingredient_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());

        $this->assertSame(0, DB::table('restaurant_order_ingredient_reservation_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());

        $this->assertSame(0, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->where('type', 'restaurant_consumption')
            ->count());

        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '3.0000',
            'reserved_quantity' => '0.0000',
        ]);
    }

    public function test_recipe_versions_reserve_and_consume_exact_stock_only_once(): void
    {
        [$owner, $tenant, $workspace, $branch, $menuItemId, $productId, $warehouseId, $recipeId] =
            $this->configuredRestaurant('10.0000', '1.2500');

        $this->postOrder($owner, $tenant, $workspace, $branch, $menuItemId, 2, 'restaurant-recipe-order-0001');

        $order = DB::table('restaurant_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', 'restaurant-recipe-order-0001')
            ->firstOrFail();

        $reservation = DB::table('restaurant_order_ingredient_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('order_id', $order->id)
            ->firstOrFail();

        $this->assertSame((int) $recipeId, (int) $reservation->recipe_id);
        $this->assertSame('2.5000', Decimal::add((string) $reservation->required_quantity, '0'));
        $this->assertSame('reserved', $reservation->status);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '10.0000',
            'reserved_quantity' => '2.5000',
        ]);

        // A later recipe revision must not rewrite the order's accepted recipe snapshot.
        $this->saveRecipe($owner, $tenant, $workspace, $branch, $menuItemId, 1, '3.0000', 'restaurant-recipe-revision-0002');
        $this->assertDatabaseHas('restaurant_menu_item_recipes', [
            'id' => $recipeId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'revision' => 1,
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('restaurant_order_ingredient_reservations', [
            'id' => $reservation->id,
            'recipe_id' => $recipeId,
            'required_quantity' => '2.5000',
        ]);

        $transitions = [
            ['submitted', 'confirmed'],
            ['confirmed', 'preparing'],
            ['preparing', 'ready'],
            ['ready', 'completed'],
        ];

        $revision = 1;
        $completionPayload = null;
        foreach ($transitions as $index => [$from, $to]) {
            $payload = [
                'expected_revision' => $revision,
                'expected_status' => $from,
                'next_status' => $to,
                'idempotency_key' => 'restaurant-recipe-state-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
            ];

            $this->actingAs($owner)
                ->withSession(['current_tenant_id' => $tenant->getKey()])
                ->patch(route('workspaces.restaurant.orders.status', [
                    $workspace->getKey(),
                    $branch->id,
                    $order->id,
                ]), $payload)
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            if ($to === 'completed') {
                $completionPayload = $payload;
            }

            $revision++;
        }

        $this->assertNotNull($completionPayload);
        $this->assertDatabaseHas('restaurant_orders', [
            'id' => $order->id,
            'status' => 'completed',
            'revision' => 5,
        ]);
        $this->assertDatabaseHas('restaurant_order_ingredient_reservations', [
            'id' => $reservation->id,
            'status' => 'consumed',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '7.5000',
            'reserved_quantity' => '0.0000',
        ]);
        $this->assertSame(1, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('reference_type', 'restaurant_order')
            ->where('reference_id', $order->id)
            ->where('type', 'restaurant_consumption')
            ->count());

        // Replaying the same completed transition must not consume the same ingredients twice.
        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('workspaces.restaurant.orders.status', [
                $workspace->getKey(),
                $branch->id,
                $order->id,
            ]), $completionPayload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(1, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('reference_type', 'restaurant_order')
            ->where('reference_id', $order->id)
            ->where('type', 'restaurant_consumption')
            ->count());
        $this->assertSame(2, DB::table('restaurant_order_ingredient_reservation_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('reservation_id', $reservation->id)
            ->count());

        $this->assertImmutable(fn () => DB::table('restaurant_inventory_setting_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['revision' => 99]));
        $this->assertImmutable(fn () => DB::table('restaurant_menu_item_recipes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $recipeId)
            ->update(['is_active' => false]));
        $this->assertImmutable(fn () => DB::table('restaurant_menu_item_recipe_ingredients')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('recipe_id', $recipeId)
            ->update(['quantity_per_serving' => '99.0000']));
        $this->assertImmutable(fn () => DB::table('restaurant_order_ingredient_reservation_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('reservation_id', $reservation->id)
            ->delete());
    }

    public function test_cancelled_order_releases_reserved_ingredients_without_consuming_physical_stock(): void
    {
        [$owner, $tenant, $workspace, $branch, $menuItemId, $productId, $warehouseId] =
            $this->configuredRestaurant('5.0000', '0.5000');

        $this->postOrder($owner, $tenant, $workspace, $branch, $menuItemId, 2, 'restaurant-recipe-cancel-order-0001');

        $order = DB::table('restaurant_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', 'restaurant-recipe-cancel-order-0001')
            ->firstOrFail();
        $reservation = DB::table('restaurant_order_ingredient_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('order_id', $order->id)
            ->firstOrFail();

        $this->assertSame('1.0000', Decimal::add((string) $reservation->required_quantity, '0'));
        $this->assertDatabaseHas('operations_stock_balances', [
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '5.0000',
            'reserved_quantity' => '1.0000',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('workspaces.restaurant.orders.status', [
                $workspace->getKey(),
                $branch->id,
                $order->id,
            ]), [
                'expected_revision' => 1,
                'expected_status' => 'submitted',
                'next_status' => 'cancelled',
                'reason' => 'لغو سفارش آزمایشی',
                'idempotency_key' => 'restaurant-recipe-cancel-state-0001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('restaurant_orders', [
            'id' => $order->id,
            'status' => 'cancelled',
        ]);
        $this->assertDatabaseHas('restaurant_order_ingredient_reservations', [
            'id' => $reservation->id,
            'status' => 'released',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '5.0000',
            'reserved_quantity' => '0.0000',
        ]);
        $this->assertSame(0, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('reference_type', 'restaurant_order')
            ->where('reference_id', $order->id)
            ->where('type', 'restaurant_consumption')
            ->count());
        $this->assertDatabaseHas('restaurant_order_ingredient_reservation_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'reservation_id' => $reservation->id,
            'event_key' => 'released',
            'from_status' => 'reserved',
            'to_status' => 'released',
        ]);
    }

    public function test_order_creation_rolls_back_completely_when_recipe_stock_is_insufficient(): void
    {
        [$owner, $tenant, $workspace, $branch, $menuItemId, $productId, $warehouseId] =
            $this->configuredRestaurant('1.0000', '1.0000');

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.restaurant.orders.store', [$workspace->getKey(), $branch->id]), [
                'channel' => 'takeaway',
                'idempotency_key' => 'restaurant-recipe-insufficient-order-0001',
                'items' => [[
                    'menu_item_id' => $menuItemId,
                    'quantity' => 2,
                ]],
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('stock');

        $this->assertSame(0, DB::table('restaurant_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertSame(0, DB::table('restaurant_order_ingredient_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '1.0000',
            'reserved_quantity' => '0.0000',
        ]);
    }

    private function configuredRestaurant(string $stockQuantity, string $recipeQuantity): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'رستوران گردش مواد'],
            [
                'name' => 'سازمان رستوران گردش مواد',
                'business_type' => 'restaurant',
            ],
        );
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی',
            'code' => 'RECIPE-MAIN',
            'is_main' => true,
        ]);
        app(CurrentTenant::class)->set($tenant);

        $operations = app(SharedOperationsService::class);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'restaurant-recipe-product-0001',
            'sku' => 'RESTAURANT-RECIPE-INGREDIENT',
            'name' => 'ماده اولیه آزمایشی',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'RESTAURANT-RECIPE-WH',
            'name' => 'انبار مواد اولیه',
            'branch_id' => $branch->id,
        ]);
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => $stockQuantity,
            'reason' => 'ثبت موجودی اولیه آزمون',
            'idempotency_key' => 'restaurant-recipe-stock-0001',
        ]);

        $categoryId = (int) DB::table('restaurant_menu_categories')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'غذا',
            'sort_order' => 1,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $menuItemId = (int) DB::table('restaurant_menu_items')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'category_id' => $categoryId,
            'name' => 'غذای آزمایشی',
            'description' => null,
            'price' => '100.0000',
            'currency' => 'IRR',
            'is_available' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->put(route('workspaces.restaurant.inventory.warehouse', [$workspace->getKey(), $branch->id]), [
                'warehouse_id' => $warehouseId,
                'expected_revision' => 0,
                'idempotency_key' => 'restaurant-recipe-warehouse-0001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $recipeId = $this->saveRecipe(
            $owner,
            $tenant,
            $workspace,
            $branch,
            $menuItemId,
            0,
            $recipeQuantity,
            'restaurant-recipe-version-0001',
        );

        return [$owner, $tenant, $workspace, $branch, $menuItemId, $productId, $warehouseId, $recipeId];
    }

    private function saveRecipe(
        User $owner,
        $tenant,
        $workspace,
        $branch,
        int $menuItemId,
        int $expectedRevision,
        string $quantity,
        string $idempotencyKey,
    ): int {
        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.restaurant.menu-items.recipe', [$workspace->getKey(), $branch->id, $menuItemId]), [
                'expected_revision' => $expectedRevision,
                'is_active' => true,
                'ingredients' => [[
                    'product_id' => DB::table('operations_products')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->value('id'),
                    'quantity_per_serving' => $quantity,
                ]],
                'idempotency_key' => $idempotencyKey,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        return (int) DB::table('restaurant_menu_item_recipes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('menu_item_id', $menuItemId)
            ->where('revision', $expectedRevision + 1)
            ->value('id');
    }

    private function postOrder(
        User $owner,
        $tenant,
        $workspace,
        $branch,
        int $menuItemId,
        int $quantity,
        string $idempotencyKey,
    ): void {
        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.restaurant.orders.store', [$workspace->getKey(), $branch->id]), [
                'channel' => 'takeaway',
                'idempotency_key' => $idempotencyKey,
                'items' => [[
                    'menu_item_id' => $menuItemId,
                    'quantity' => $quantity,
                ]],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
    }

    private function assertImmutable(callable $mutation): void
    {
        try {
            $mutation();
        } catch (QueryException $exception) {
            $this->assertStringContainsString('immutable', strtolower($exception->getMessage()));

            return;
        }

        $this->fail('Restaurant inventory history must reject updates and deletes.');
    }
}
