<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurant_order_items', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'order_id', 'id'],
                'restaurant_order_items_scope_order_id_unique',
            );
        });

        Schema::create('restaurant_inventory_settings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'restaurant_inventory_settings_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id'], 'restaurant_inventory_settings_branch_unique');
            $table->foreign(['tenant_id', 'workspace_id'], 'restaurant_inventory_settings_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'restaurant_inventory_settings_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'warehouse_id'], 'restaurant_inventory_settings_warehouse_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_warehouses')->restrictOnDelete();
            $table->foreign('updated_by')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('restaurant_inventory_setting_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('setting_id');
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->unsignedBigInteger('from_warehouse_id')->nullable();
            $table->unsignedBigInteger('to_warehouse_id');
            $table->unsignedInteger('revision');
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'setting_id'], 'restaurant_inventory_setting_events_setting_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('restaurant_inventory_settings')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'from_warehouse_id'], 'restaurant_inventory_setting_events_from_warehouse_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_warehouses')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'to_warehouse_id'], 'restaurant_inventory_setting_events_to_warehouse_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_warehouses')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'restaurant_inventory_setting_events_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'setting_id', 'occurred_at'], 'restaurant_inventory_setting_events_timeline_index');
        });

        Schema::create('restaurant_menu_item_recipes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('menu_item_id');
            $table->unsignedInteger('revision');
            $table->boolean('is_active')->default(true);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'restaurant_recipes_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'menu_item_id', 'revision'], 'restaurant_recipes_item_revision_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'restaurant_recipes_idem_unique');
            $table->foreign(['tenant_id', 'workspace_id'], 'restaurant_recipes_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'menu_item_id'], 'restaurant_recipes_menu_item_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('restaurant_menu_items')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'menu_item_id', 'is_active'], 'restaurant_recipes_item_active_index');
        });

        Schema::create('restaurant_menu_item_recipe_ingredients', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('recipe_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity_per_serving', 20, 4);
            $table->string('unit_snapshot', 32);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'recipe_id'], 'restaurant_recipe_ingredients_recipe_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('restaurant_menu_item_recipes')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'restaurant_recipe_ingredients_product_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'recipe_id', 'product_id'], 'restaurant_recipe_ingredients_product_unique');
            $table->index(['tenant_id', 'workspace_id', 'product_id'], 'restaurant_recipe_ingredients_product_index');
        });

        Schema::create('restaurant_order_ingredient_reservations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('order_item_id');
            $table->unsignedBigInteger('menu_item_id');
            $table->unsignedBigInteger('recipe_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('required_quantity', 20, 4);
            $table->string('unit_snapshot', 32);
            $table->string('status', 20)->default('reserved');
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('released_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'order_id'], 'restaurant_order_ingredient_order_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('restaurant_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'order_id', 'order_item_id'], 'restaurant_order_ingredient_order_item_fk')
                ->references(['tenant_id', 'workspace_id', 'order_id', 'id'])->on('restaurant_order_items')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'menu_item_id'], 'restaurant_order_ingredient_menu_item_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('restaurant_menu_items')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'recipe_id'], 'restaurant_order_ingredient_recipe_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('restaurant_menu_item_recipes')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'restaurant_order_ingredient_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'warehouse_id'], 'restaurant_order_ingredient_warehouse_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_warehouses')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'restaurant_order_ingredient_product_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'restaurant_order_ingredient_idem_unique');
            $table->unique(['tenant_id', 'workspace_id', 'order_item_id', 'product_id'], 'restaurant_order_ingredient_item_product_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'order_id', 'status'], 'restaurant_order_ingredient_order_status_index');
            $table->index(['tenant_id', 'workspace_id', 'warehouse_id', 'product_id', 'status'], 'restaurant_order_ingredient_stock_index');
        });

        Schema::create('restaurant_order_ingredient_reservation_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('reservation_id');
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('event_key', 32);
            $table->string('request_key', 100);
            $table->char('request_payload_hash', 64);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'reservation_id'], 'restaurant_order_ingredient_events_reservation_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('restaurant_order_ingredient_reservations')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'restaurant_order_ingredient_events_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'request_key'], 'restaurant_order_ingredient_events_request_index');
            $table->index(['tenant_id', 'workspace_id', 'reservation_id', 'occurred_at'], 'restaurant_order_ingredient_events_timeline_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_order_ingredient_reservation_events');
        Schema::dropIfExists('restaurant_order_ingredient_reservations');
        Schema::dropIfExists('restaurant_menu_item_recipe_ingredients');
        Schema::dropIfExists('restaurant_menu_item_recipes');
        Schema::dropIfExists('restaurant_inventory_setting_events');
        Schema::dropIfExists('restaurant_inventory_settings');

        Schema::table('restaurant_order_items', function (Blueprint $table): void {
            $table->dropUnique('restaurant_order_items_scope_order_id_unique');
        });
    }
};
