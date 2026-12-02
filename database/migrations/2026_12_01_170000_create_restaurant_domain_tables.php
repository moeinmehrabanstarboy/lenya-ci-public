<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('branches', 'branches_tenant_workspace_id_unique')) {
            Schema::table('branches', function (Blueprint $table): void {
                $table->unique(
                    ['tenant_id', 'workspace_id', 'id'],
                    'branches_tenant_workspace_id_unique',
                );
            });
        }

        Schema::create('restaurant_menu_categories', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('name', 120);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'restaurant_menu_categories_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'name'], 'restaurant_menu_categories_name_unique');
            $table->foreign(['tenant_id', 'workspace_id'], 'restaurant_menu_categories_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'status', 'sort_order'], 'restaurant_menu_categories_list_index');
        });

        Schema::create('restaurant_menu_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('category_id');
            $table->string('name', 160);
            $table->text('description')->nullable();
            $table->decimal('price', 20, 4);
            $table->char('currency', 3);
            $table->boolean('is_available')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'restaurant_menu_items_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'name'], 'restaurant_menu_items_name_unique');
            $table->foreign(['tenant_id', 'workspace_id'], 'restaurant_menu_items_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'category_id'], 'restaurant_menu_items_category_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('restaurant_menu_categories')->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'category_id', 'is_available'], 'restaurant_menu_items_category_index');
        });

        Schema::create('restaurant_dining_areas', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('name', 120);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(
                ['tenant_id', 'workspace_id', 'branch_id', 'id'],
                'restaurant_dining_areas_scope_id_unique',
            );
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'name'], 'restaurant_dining_areas_name_unique');
            $table->foreign(['tenant_id', 'workspace_id'], 'restaurant_dining_areas_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'restaurant_dining_areas_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
        });

        Schema::create('restaurant_dining_tables', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('area_id');
            $table->string('table_number', 32);
            $table->unsignedSmallInteger('capacity');
            $table->string('status', 24)->default('available');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();

            $table->unique(
                ['tenant_id', 'workspace_id', 'branch_id', 'id'],
                'restaurant_dining_tables_scope_id_unique',
            );
            $table->unique(
                ['tenant_id', 'workspace_id', 'branch_id', 'table_number'],
                'restaurant_dining_tables_number_unique',
            );
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'area_id'], 'restaurant_dining_tables_area_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])
                ->on('restaurant_dining_areas')->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'status'], 'restaurant_dining_tables_status_index');
        });

        Schema::create('restaurant_orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('table_id')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('channel', 20);
            $table->string('status', 24)->default('submitted');
            $table->unsignedInteger('revision')->default(1);
            $table->char('currency', 3);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'restaurant_orders_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'id'], 'restaurant_orders_scope_branch_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'idempotency_key'], 'restaurant_orders_idempotency_unique');
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'restaurant_orders_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'table_id'], 'restaurant_orders_table_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])
                ->on('restaurant_dining_tables')->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'status', 'created_at'], 'restaurant_orders_queue_index');
        });

        Schema::create('restaurant_order_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('menu_item_id');
            $table->string('item_name', 160);
            $table->unsignedSmallInteger('quantity');
            $table->decimal('unit_price', 20, 4);
            $table->char('currency', 3);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'order_id'], 'restaurant_order_items_order_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('restaurant_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'menu_item_id'], 'restaurant_order_items_menu_item_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('restaurant_menu_items')->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'order_id'], 'restaurant_order_items_order_index');
        });

        Schema::create('restaurant_order_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('order_id');
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->string('reason', 500)->nullable();
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'order_id'], 'restaurant_order_events_order_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('restaurant_orders')->restrictOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'order_id', 'idempotency_key'], 'restaurant_order_events_idempotency_unique');
            $table->index(['tenant_id', 'workspace_id', 'order_id', 'occurred_at'], 'restaurant_order_events_timeline_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_order_events');
        Schema::dropIfExists('restaurant_order_items');
        Schema::dropIfExists('restaurant_orders');
        Schema::dropIfExists('restaurant_dining_tables');
        Schema::dropIfExists('restaurant_dining_areas');
        Schema::dropIfExists('restaurant_menu_items');
        Schema::dropIfExists('restaurant_menu_categories');

        // This index is shared with the Branch/Organization integrity migration.
        // Leave it in place here; the owning migration manages its lifecycle.
    }
};
