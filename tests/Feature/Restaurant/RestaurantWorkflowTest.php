<?php

namespace Tests\Feature\Restaurant;

use App\Models\Plan;
use App\Models\User;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RestaurantWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_can_be_split_into_taxed_discounted_bills_and_paid_in_multiple_ledger_payments(): void
    {
        [$owner, $tenant, $workspace, $branch, $order] = $this->createOrderFixture();
        app(CurrentTenant::class)->set($tenant);

        $orderItem = DB::table('restaurant_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('order_id', $order->id)
            ->firstOrFail();

        DB::table('restaurant_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $orderItem->id)
            ->update(['quantity' => 2]);

        $expectedStatus = 'submitted';
        $revision = 1;
        foreach (['confirmed', 'preparing', 'ready', 'completed'] as $index => $nextStatus) {
            $this->actingAs($owner)
                ->withSession(['current_tenant_id' => $tenant->getKey()])
                ->patch(route('workspaces.restaurant.orders.status', [
                    $workspace->getKey(),
                    $branch->id,
                    $order->id,
                ]), [
                    'expected_revision' => $revision,
                    'expected_status' => $expectedStatus,
                    'next_status' => $nextStatus,
                    'idempotency_key' => 'restaurant-bill-state-'.$index.'-0001',
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            $expectedStatus = $nextStatus;
            $revision++;
        }

        // HTTP middleware restores the previous tenant context after each request.
        app(CurrentTenant::class)->set($tenant);

        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق صورت‌حساب',
            'type' => 'cash',
            'currency' => 'IRR',
        ]);
        $category = app(CreateFinancialCategory::class)->execute($workspace, $owner, 'income', 'درآمد رستوران');

        $batchPayload = [
            'idempotency_key' => 'restaurant-bill-batch-0001',
            'bills' => [
                [
                    'label' => 'فاکتور مهمان اول',
                    'discount_type' => 'percent',
                    'discount_value' => '10.0000',
                    'tax_rate' => '10.0000',
                    'items' => [[
                        'order_item_id' => $orderItem->id,
                        'quantity' => '1.0000',
                    ]],
                ],
                [
                    'label' => 'فاکتور مهمان دوم',
                    'discount_type' => 'fixed',
                    'discount_value' => '10.0000',
                    'tax_rate' => '5.0000',
                    'items' => [[
                        'order_item_id' => $orderItem->id,
                        'quantity' => '1.0000',
                    ]],
                ],
            ],
        ];

        $routeParameters = [$workspace->getKey(), $branch->id, $order->id];
        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.restaurant.orders.bills.store', $routeParameters), $batchPayload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $bills = DB::table('restaurant_order_bills')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('order_id', $order->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $bills);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.restaurant.orders.settlement', $routeParameters), [
                'financial_account_id' => $account->getKey(),
                'category_id' => $category->getKey(),
                'idempotency_key' => 'restaurant-legacy-settlement-blocked-0001',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('order');

        $this->assertDecimalSame('250.0000', $bills[0]->subtotal_amount);
        $this->assertDecimalSame('25.0000', $bills[0]->discount_amount);
        $this->assertDecimalSame('23.0000', $bills[0]->tax_amount);
        $this->assertDecimalSame('248.0000', $bills[0]->total_amount);
        $this->assertDecimalSame('10.0000', $bills[1]->discount_amount);
        $this->assertDecimalSame('12.0000', $bills[1]->tax_amount);
        $this->assertDecimalSame('252.0000', $bills[1]->total_amount);

        $this->assertDatabaseCount('restaurant_order_bill_items', 2);
        $this->assertDatabaseHas('restaurant_order_bill_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'order_id' => $order->id,
            'bill_id' => $bills[0]->id,
            'order_item_id' => $orderItem->id,
            'quantity' => '1.0000',
            'unit_amount' => '250.0000',
            'line_total' => '250.0000',
        ]);

        $paymentPayload = [
            'financial_account_id' => $account->getKey(),
            'category_id' => $category->getKey(),
        ];
        $paymentRoute = fn (int $billId) => route('workspaces.restaurant.orders.bills.payments.store', [
            ...$routeParameters,
            'bill' => $billId,
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post($paymentRoute((int) $bills[0]->id), [
                ...$paymentPayload,
                'amount' => '100.0000',
                'idempotency_key' => 'restaurant-bill-one-payment-0001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('restaurant_order_bills', [
            'id' => $bills[0]->id,
            'paid_amount' => '100.0000',
            'status' => 'partial',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post($paymentRoute((int) $bills[0]->id), [
                ...$paymentPayload,
                'amount' => '200.0000',
                'idempotency_key' => 'restaurant-bill-overpay-0001',
            ])
            ->assertSessionHasErrors('amount');

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post($paymentRoute((int) $bills[0]->id), [
                ...$paymentPayload,
                'amount' => '147.5000',
                'idempotency_key' => 'restaurant-bill-one-payment-0002',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post($paymentRoute((int) $bills[1]->id), [
                ...$paymentPayload,
                'amount' => '252.0000',
                'idempotency_key' => 'restaurant-bill-two-payment-0001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('restaurant_order_bills', [
            'id' => $bills[0]->id,
            'paid_amount' => '248.0000',
            'status' => 'settled',
        ]);
        $this->assertDatabaseHas('restaurant_order_bills', [
            'id' => $bills[1]->id,
            'paid_amount' => '252.0000',
            'status' => 'settled',
        ]);
        $this->assertDatabaseCount('restaurant_order_settlements', 3);
        $this->assertDatabaseCount('ledger_entries', 3);
        $this->assertDatabaseHas('restaurant_dining_tables', [
            'id' => $order->table_id,
            'status' => 'available',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post($paymentRoute((int) $bills[0]->id), [
                ...$paymentPayload,
                'amount' => '100.0000',
                'idempotency_key' => 'restaurant-bill-one-payment-0001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('restaurant_order_settlements', 3);
        $this->assertDatabaseCount('ledger_entries', 3);
    }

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

        $this->put(route('workspaces.restaurant.menu.entities.update', [
            $workspace->getKey(), $branch->id, 'categories', $category->id,
        ]), [
            'name' => 'نوشیدنی‌های گرم',
            'sort_order' => 2,
            'expected_revision' => 1,
            'idempotency_key' => 'restaurant-menu-category-update-001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $menuStateUrl = route('workspaces.restaurant.menu.state', [
            $workspace->getKey(), $branch->id,
        ]);
        $this->patch($menuStateUrl, [
            'subject_type' => 'menu_category',
            'subject_id' => $category->id,
            'expected_revision' => 2,
            'next_state' => 'inactive',
            'idempotency_key' => 'restaurant-menu-category-inactive-001',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->patch($menuStateUrl, [
            'subject_type' => 'menu_category',
            'subject_id' => $category->id,
            'expected_revision' => 3,
            'next_state' => 'active',
            'idempotency_key' => 'restaurant-menu-category-active-001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->put(route('workspaces.restaurant.dining-tables.update', [
            $workspace->getKey(), $branch->id, $table->id,
        ]), [
            'area_id' => $area->id,
            'table_number' => 'T-01A',
            'capacity' => 5,
            'expected_revision' => 1,
            'idempotency_key' => 'restaurant-table-update-0001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $tableStatusUrl = route('workspaces.restaurant.dining-tables.status', [
            $workspace->getKey(), $branch->id, $table->id,
        ]);
        $this->patch($tableStatusUrl, [
            'expected_revision' => 2,
            'next_status' => 'out_of_service',
            'idempotency_key' => 'restaurant-table-out-of-service-001',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->patch($tableStatusUrl, [
            'expected_revision' => 3,
            'next_status' => 'available',
            'idempotency_key' => 'restaurant-table-available-001',
        ])->assertRedirect()->assertSessionHasNoErrors();

        foreach ([
            'restaurant.menu.entity_updated' => 'restaurant_menu_entity',
            'restaurant.menu.state_changed' => 'restaurant_menu_entity',
            'restaurant.dining_table.updated' => 'restaurant_dining_table',
            'restaurant.dining_table.status_changed' => 'restaurant_dining_table',
        ] as $eventKey => $subjectType) {
            $this->assertDatabaseHas('audit_events', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'event_key' => $eventKey,
                'subject_type' => $subjectType,
                'subject_id' => $eventKey === 'restaurant.menu.entity_updated' || $eventKey === 'restaurant.menu.state_changed'
                    ? $category->id
                    : $table->id,
            ]);
        }

        $tableAuditMetadata = json_decode((string) DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'restaurant.dining_table.updated')
            ->where('subject_id', $table->id)
            ->value('metadata'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame((int) $branch->id, $tableAuditMetadata['branch_id']);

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

    public function test_cancelling_a_reservation_linked_order_releases_the_table_and_cancels_the_seated_reservation(): void
    {
        [$owner, $tenant, $workspace, $branch, $order, $table, $reservation] = $this->createOrderFixture(
            withArrivedReservation: true,
        );

        $this->assertDatabaseHas('restaurant_reservations', [
            'id' => $reservation->id,
            'status' => 'seated',
            'table_id' => $table->id,
        ]);
        $this->assertDatabaseHas('restaurant_orders', [
            'id' => $order->id,
            'reservation_id' => $reservation->id,
            'status' => 'submitted',
        ]);
        $this->assertDatabaseHas('restaurant_dining_tables', [
            'id' => $table->id,
            'status' => 'occupied',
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
                'reason' => 'مهمان پیش از آماده‌سازی سفارش را لغو کرد',
                'idempotency_key' => 'restaurant-linked-order-cancel-0001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('restaurant_orders', [
            'id' => $order->id,
            'status' => 'cancelled',
            'revision' => 2,
            'reservation_id' => $reservation->id,
        ]);
        $this->assertDatabaseHas('restaurant_reservations', [
            'id' => $reservation->id,
            'status' => 'cancelled',
            'revision' => 3,
            'table_id' => $table->id,
        ]);
        $this->assertDatabaseHas('restaurant_dining_tables', [
            'id' => $table->id,
            'status' => 'available',
        ]);
        $this->assertDatabaseHas('restaurant_reservation_events', [
            'reservation_id' => $reservation->id,
            'from_status' => 'seated',
            'to_status' => 'cancelled',
            'reason' => 'مهمان پیش از آماده‌سازی سفارش را لغو کرد',
        ]);
        $this->assertDatabaseHas('restaurant_order_events', [
            'order_id' => $order->id,
            'from_status' => 'submitted',
            'to_status' => 'cancelled',
            'reason' => 'مهمان پیش از آماده‌سازی سفارش را لغو کرد',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'restaurant.order.status_changed',
            'subject_id' => $order->id,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'restaurant.reservation.status_changed',
            'subject_id' => $reservation->id,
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

    public function test_menu_floor_and_billing_subpages_render_the_persisted_restaurant_operations_page(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->restaurant();
        $parameters = [$workspace->getKey(), $branch->id];

        foreach ([
            'menu' => 'menu',
            'floor' => 'floor',
            'billing' => 'billing',
        ] as $routeName => $mode) {
            $this->actingAs($owner)
                ->withSession(['current_tenant_id' => $tenant->getKey()])
                ->get(route('workspaces.restaurant.'.$routeName, $parameters))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->component('verticals/restaurant/'.$mode.'/index')
                    ->where('pageMode', $mode)
                    ->where('workspace.id', $workspace->getKey())
                    ->where('branch.id', $branch->id)
                    ->has('menuItems')
                    ->has('tables')
                    ->has('orders'));
        }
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

    private function createOrderFixture(bool $withArrivedReservation = false): array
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

        $reservationId = null;
        if ($withArrivedReservation) {
            DB::table('restaurant_dining_tables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $tableId)
                ->update(['status' => 'reserved']);

            $reservationId = (int) DB::table('restaurant_reservations')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'area_id' => $areaId,
                'table_id' => $tableId,
                'guest_name' => 'مهمان سفارش متصل',
                'contact' => null,
                'party_size' => 2,
                'starts_at' => now()->subMinutes(15),
                'ends_at' => now()->addHour(),
                'status' => 'arrived',
                'revision' => 2,
                'source' => 'walk_in',
                'idempotency_key' => 'restaurant-fixture-arrived-reservation-0001',
                'payload_hash' => hash('sha256', 'restaurant-fixture-arrived-reservation'),
                'created_by' => $owner->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.restaurant.orders.store', [$workspace->getKey(), $branch->id]), [
                'channel' => 'dine_in',
                'table_id' => $tableId,
                ...($reservationId !== null ? ['reservation_id' => $reservationId] : []),
                'idempotency_key' => $withArrivedReservation
                    ? 'restaurant-fixture-order-linked-0001'
                    : 'restaurant-fixture-order-0001',
                'items' => [['menu_item_id' => $itemId, 'quantity' => 1]],
            ])->assertRedirect();

        $order = DB::table('restaurant_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->firstOrFail();

        return [
            $owner,
            $tenant,
            $workspace,
            $branch,
            $order,
            (object) ['id' => $tableId],
            $reservationId === null ? null : (object) ['id' => $reservationId],
        ];
    }
}
