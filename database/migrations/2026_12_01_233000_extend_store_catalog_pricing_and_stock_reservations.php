<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operations_products', function (Blueprint $table): void {
            $table->unsignedBigInteger('parent_product_id')->nullable()->after('category_id');
            $table->string('barcode', 100)->nullable()->after('sku');
            $table->json('attributes')->nullable()->after('unit');
            $table->unsignedInteger('revision')->default(1);
            $table->string('variant_idempotency_key', 64)->nullable();
            $table->char('variant_payload_hash', 64)->nullable();
            $table->unique(['tenant_id', 'workspace_id', 'variant_idempotency_key'], 'ops_products_variant_idem_unique');
            $table->foreign(['tenant_id', 'workspace_id', 'parent_product_id'], 'ops_products_parent_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'barcode'], 'ops_products_barcode_index');
            $table->index(['tenant_id', 'workspace_id', 'parent_product_id', 'status'], 'ops_products_variants_index');
        });

        Schema::table('operations_stock_balances', function (Blueprint $table): void {
            $table->decimal('reserved_quantity', 20, 4)->default(0)->after('quantity');
        });

        Schema::create('operations_price_lists', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('code', 64);
            $table->string('name', 150);
            $table->char('currency', 3);
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'ops_price_lists_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'ops_price_lists_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'ops_price_lists_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'ops_price_lists_idem_unique');
            $table->unique(['tenant_id', 'workspace_id', 'code'], 'ops_price_lists_code_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'status'], 'ops_price_lists_scope_status_index');
        });

        Schema::create('operations_price_list_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('price_list_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('unit_price', 20, 4);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'price_list_id'], 'ops_price_list_items_list_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_price_lists')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'ops_price_list_items_product_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'price_list_id', 'product_id'], 'ops_price_list_items_unique');
        });

        Schema::table('operations_sales_orders', function (Blueprint $table): void {
            $table->unsignedBigInteger('price_list_id')->nullable()->after('warehouse_id');
            $table->foreign(['tenant_id', 'workspace_id', 'price_list_id'], 'ops_sales_price_list_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_price_lists')->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'price_list_id'], 'ops_sales_price_list_index');
        });

        Schema::create('operations_stock_reservations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('sale_order_id');
            $table->decimal('quantity', 20, 4);
            $table->string('status', 20)->default('reserved');
            $table->string('request_key', 100);
            $table->char('request_payload_hash', 64);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('released_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'ops_stock_reservations_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'warehouse_id'], 'ops_stock_reservations_warehouse_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_warehouses')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'ops_stock_reservations_product_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'sale_order_id'], 'ops_stock_reservations_sale_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_sales_orders')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'ops_stock_reservations_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'ops_stock_reservations_idem_unique');
            $table->unique(['tenant_id', 'workspace_id', 'request_key', 'product_id'], 'ops_stock_reservations_request_product_unique');
            $table->index(['tenant_id', 'workspace_id', 'request_key'], 'ops_stock_reservations_request_index');
            $table->index(['tenant_id', 'workspace_id', 'sale_order_id', 'status'], 'ops_stock_reservations_order_index');
            $table->index(['tenant_id', 'workspace_id', 'warehouse_id', 'product_id', 'status'], 'ops_stock_reservations_stock_index');
        });

        Schema::create('operations_stock_reservation_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('reservation_id');
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('event_key', 32);
            $table->string('request_key', 100)->nullable();
            $table->char('request_payload_hash', 64)->nullable();
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'reservation_id'], 'ops_stock_reservation_events_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_stock_reservations')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'ops_stock_reservation_events_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'reservation_id', 'occurred_at'], 'ops_stock_reservation_events_timeline_index');
            $table->index(['tenant_id', 'workspace_id', 'request_key'], 'ops_stock_reservation_events_request_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operations_stock_reservation_events');
        Schema::dropIfExists('operations_stock_reservations');

        Schema::table('operations_sales_orders', function (Blueprint $table): void {
            $table->dropIndex('ops_sales_price_list_index');
            $table->dropForeign('ops_sales_price_list_fk');
            $table->dropColumn('price_list_id');
        });

        Schema::dropIfExists('operations_price_list_items');
        Schema::dropIfExists('operations_price_lists');

        Schema::table('operations_stock_balances', function (Blueprint $table): void {
            $table->dropColumn('reserved_quantity');
        });

        Schema::table('operations_products', function (Blueprint $table): void {
            $table->dropForeign('ops_products_parent_fk');
            $table->dropIndex('ops_products_barcode_index');
            $table->dropIndex('ops_products_variants_index');
            $table->dropColumn(['parent_product_id', 'barcode', 'attributes']);
        });
    }
};
