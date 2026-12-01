<?php

namespace Tests\Feature\Restaurant;

use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RestaurantWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_menu_tables_and_an_idempotent_order_through_the_server_workflow(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->restaurant();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.restaurant.data', [$workspace->getKey(), $branch->id]))
            ->assertOk()
            ->assertJsonPath('workspace.id', $workspace->getKey())
            ->assertJsonPath('branch.id', $branch->id);

        $this->post(route('workspaces.restaurant.menu-categories.store', [$workspace->getKey(), $branch->id]), [
            'name' => 'نوشیدنی',
            'sort_order' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $category = DB::table('restaurant_menu_categories')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->firstOrFail();

        $this->post(route('workspaces.restaurant.menu-items.store', [$workspace->getKey(), $branch->id]), [
            'category_id' => $category->id,
            'name' => 'قهوه',
            'description' => 'قهوه دمی',
            'price' => '125.5000',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $item = DB::table('restaurant_menu_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->firstOrFail();

        $this->post(route('workspaces.restaurant.dining-areas.store', [$workspace->getKey(), $branch->id]), [
            'name' => 'سالن اصلی',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $area = DB::table('restaurant_dining_areas')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->firstOrFail();

        $this->post(route('workspaces.restaurant.dining-tables.store', [$workspace->getKey(), $branch->id]), [
            'area_id' => $area->id,
            'table_number' => 'T-01',
            'capacity' => 4,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $table = DB::table('restaurant_dining_tables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->firstOrFail();

        $payload = [
            'channel' => 'dine_in',
            'table_id' => $table->id,
            'notes' => 'بدون شکر',
            'idempotency_key' => 'restaurant-order-key-0001',
            'items' => [[
                'menu_item_id' => $item->id,
                'quantity' => 2,
                'notes' => 'داغ',
            ]],
        ];

        $this->post(route('workspaces.restaurant.orders.store', [$workspace->getKey(), $branch->id]), $payload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $order = DB::table('restaurant_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', $payload['idempotency_key'])
            ->firstOrFail();

        $this->assertSame('submitted', $order->status);
        $this->assertSame('IRR', $order->currency);
        $this->assertDatabaseHas('restaurant_order_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'order_id' => $order->id,
            'menu_item_id' => $item->id,
            'item_name' => 'قهوه',
            'quantity' => 2,
            'unit_price' => '125.5000',
        ]);
        $this->assertDatabaseHas('restaurant_dining_tables', [
            'id' => $table->id,
            'status' => 'occupied',
        ]);

        $this->post(route('workspaces.restaurant.orders.store', [$workspace->getKey(), $branch->id]), $payload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('restaurant_orders', 1);
        $this->assertDatabaseCount('restaurant_order_items', 1);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'restaurant.order.created',
            'subject_id' => $order->id,
        ]);

        $this->post(route('workspaces.restaurant.orders.store', [$workspace->getKey(), $branch->id]), [
            ...$payload,
            'notes' => 'اطلاعات متفاوت',
        ])->assertSessionHasErrors('idempotency_key');

        $this->assertDatabaseCount('restaurant_orders', 1);
    }

    public function test_order_modifiers_obey_group_limits_and_are_snapshotted(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->restaurant();

        $categoryId = DB::table('restaurant_menu_categories')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'نوشیدنی',
            'sort_order' => 1,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $menuItemId = DB::table('restaurant_menu_items')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'category_id' => $categoryId,
            'name' => 'چای',
            'description' => null,
            'price' => '100.0000',
            'currency' => 'IRR',
            'is_available' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.restaurant.modifier-groups.store', [$workspace->getKey(), $branch->id]), [
                'name' => 'افزودنی‌ها',
                'min_selections' => 1,
                'max_selections' => 2,
            ])->assertRedirect()->assertSessionHasNoErrors();

        $group = DB::table('restaurant_modifier_groups')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->firstOrFail();

        $this->post(route('workspaces.restaurant.modifiers.store', [$workspace->getKey(), $branch->id]), [
            'group_id' => $group->id,
            'name' => 'شیر',
            'price_delta' => '10.0000',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $modifier = DB::table('restaurant_modifiers')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->firstOrFail();

        $this->post(route('workspaces.restaurant.menu-items.modifier-groups.store', [
            $workspace->getKey(),
            $branch->id,
            $menuItemId,
        ]), [
            'group_id' => $group->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $payload = [
            'channel' => 'takeaway',
            'idempotency_key' => 'restaurant-modifier-order-001',
            'items' => [[
                'menu_item_id' => $menuItemId,
                'quantity' => 1,
                'modifier_ids' => [$modifier->id],
            ]],
        ];

        $this->post(route('workspaces.restaurant.orders.store', [$workspace->getKey(), $branch->id]), $payload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $order = DB::table('restaurant_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', $payload['idempotency_key'])
            ->firstOrFail();
        $orderItem = DB::table('restaurant_order_items')
            ->where('order_id', $order->id)
            ->firstOrFail();

        $this->assertDatabaseHas('restaurant_order_item_modifiers', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'order_item_id' => $orderItem->id,
            'modifier_id' => $modifier->id,
            'modifier_name' => 'شیر',
            'price_delta' => '10.0000',
            'currency' => 'IRR',
        ]);

        $this->post(route('workspaces.restaurant.orders.store', [$workspace->getKey(), $branch->id]), [
            'channel' => 'takeaway',
            'idempotency_key' => 'restaurant-modifier-order-002',
            'items' => [[
                'menu_item_id' => $menuItemId,
                'quantity' => 1,
            ]],
        ])->assertSessionHasErrors('items');

        $this->assertDatabaseCount('restaurant_orders', 1);
    }

    public function test_order_state_transitions_require_revision_and_cancellation_reason(): void
    {
        [$owner, $tenant, $workspace, $branch, $order, $table] = $this->createOrderFixture();

        $this->patch(route('workspaces.restaurant.orders.status', [$workspace->getKey(), $branch->id, $order->id]), [
            'expected_revision' => 1,
            'expected_status' => 'submitted',
            'next_status' => 'confirmed',
            'idempotency_key' => 'restaurant-transition-key-0001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->patch(route('workspaces.restaurant.orders.status', [$workspace->getKey(), $branch->id, $order->id]), [
            'expected_revision' => 1,
            'expected_status' => 'submitted',
            'next_status' => 'preparing',
            'idempotency_key' => 'restaurant-transition-key-0002',
        ])->assertStatus(409);

        $this->patch(route('workspaces.restaurant.orders.status', [$workspace->getKey(), $branch->id, $order->id]), [
            'expected_revision' => 2,
            'expected_status' => 'confirmed',
            'next_status' => 'preparing',
            'idempotency_key' => 'restaurant-transition-key-0003',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->patch(route('workspaces.restaurant.orders.status', [$workspace->getKey(), $branch->id, $order->id]), [
            'expected_revision' => 3,
            'expected_status' => 'preparing',
            'next_status' => 'cancelled',
            'idempotency_key' => 'restaurant-transition-key-0004',
        ])->assertSessionHasErrors('reason');

        $this->patch(route('workspaces.restaurant.orders.status', [$workspace->getKey(), $branch->id, $order->id]), [
            'expected_revision' => 3,
            'expected_status' => 'preparing',
            'next_status' => 'cancelled',
            'reason' => 'ثبت اشتباه سفارش',
            'idempotency_key' => 'restaurant-transition-key-0005',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('restaurant_orders', [
            'id' => $order->id,
            'status' => 'cancelled',
            'revision' => 4,
        ]);
        $this->assertDatabaseHas('restaurant_dining_tables', [
            'id' => $table->id,
            'status' => 'available',
        ]);
        $this->assertDatabaseHas('restaurant_order_events', [
            'order_id' => $order->id,
            'from_status' => 'preparing',
            'to_status' => 'cancelled',
            'reason' => 'ثبت اشتباه سفارش',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'restaurant.order.status_changed',
            'subject_id' => $order->id,
        ]);
    }

    public function test_completed_dine_in_order_keeps_table_awaiting_payment(): void
    {
        [, , $workspace, $branch, $order, $table] = $this->createOrderFixture();

        $transitions = [
            ['submitted', 'confirmed'],
            ['confirmed', 'preparing'],
            ['preparing', 'ready'],
            ['ready', 'completed'],
        ];

        $revision = 1;
        foreach ($transitions as $index => [$from, $to]) {
            $this->patch(route('workspaces.restaurant.orders.status', [$workspace->getKey(), $branch->id, $order->id]), [
                'expected_revision' => $revision,
                'expected_status' => $from,
                'next_status' => $to,
                'idempotency_key' => 'restaurant-complete-key-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
            ])->assertRedirect()->assertSessionHasNoErrors();

            $revision++;
        }

        $this->assertDatabaseHas('restaurant_orders', [
            'id' => $order->id,
            'status' => 'completed',
            'revision' => 5,
        ]);
        $this->assertDatabaseHas('restaurant_dining_tables', [
            'id' => $table->id,
            'status' => 'awaiting_payment',
        ]);
    }

    public function test_members_cannot_write_restaurant_operations_and_foreign_branch_ids_are_hidden(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->restaurant();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.restaurant.data', [$workspace->getKey(), $branch->id]))
            ->assertOk();

        $this->post(route('workspaces.restaurant.menu-categories.store', [$workspace->getKey(), $branch->id]), [
            'name' => 'دسته غیرمجاز',
        ])->assertForbidden();

        [, , $otherWorkspace, $otherBranch] = $this->restaurant('رستوران دوم');

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.restaurant.data', [$workspace->getKey(), $otherBranch->id]))
            ->assertNotFound();

        $this->assertDatabaseCount('restaurant_menu_categories', 0);
    }

    private function restaurant(string $name = 'رستوران آزمایشی'): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name],
            [
                'name' => $name.' سازمان',
                'business_type' => 'restaurant',
            ],
        );
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی',
            'code' => 'MAIN',
            'is_main' => true,
        ]);

        return [$owner, $tenant, $workspace, $branch];
    }

    private function createOrderFixture(): array
    {
        [$owner, $tenant, $workspace, $branch] = $this->restaurant();

        $categoryId = DB::table('restaurant_menu_categories')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'غذا',
            'sort_order' => 1,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $itemId = DB::table('restaurant_menu_items')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'category_id' => $categoryId,
            'name' => 'پاستا',
            'description' => null,
            'price' => '250.0000',
            'currency' => 'IRR',
            'is_available' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $areaId = DB::table('restaurant_dining_areas')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->id,
            'name' => 'سالن اصلی',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $tableId = DB::table('restaurant_dining_tables')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->id,
            'area_id' => $areaId,
            'table_number' => 'T-01',
            'capacity' => 4,
            'status' => 'available',
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.restaurant.orders.store', [$workspace->getKey(), $branch->id]), [
                'channel' => 'dine_in',
                'table_id' => $tableId,
                'idempotency_key' => 'restaurant-fixture-order-0001',
                'items' => [['menu_item_id' => $itemId, 'quantity' => 1]],
            ])->assertRedirect();

        $order = DB::table('restaurant_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->firstOrFail();

        return [$owner, $tenant, $workspace, $branch, $order, (object) ['id' => $tableId]];
    }
}
