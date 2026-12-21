<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operations_stock_reservations', function (Blueprint $table): void {
            $table->dropForeign('ops_stock_reservations_sale_fk');
        });

        Schema::table('operations_stock_reservations', function (Blueprint $table): void {
            $table->unsignedBigInteger('sale_order_id')->nullable()->change();
            $table->string('reference', 100)->nullable()->after('sale_order_id');
            $table->string('reason', 255)->nullable()->after('reference');
            $table->foreign(['tenant_id', 'workspace_id', 'sale_order_id'], 'ops_stock_reservations_sale_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('operations_sales_orders')
                ->restrictOnDelete();
            $table->index(
                ['tenant_id', 'workspace_id', 'sale_order_id', 'status', 'warehouse_id'],
                'ops_stock_reservations_manual_scope_index',
            );
        });
    }

    public function down(): void
    {
        if (DB::table('operations_stock_reservations')->whereNull('sale_order_id')->exists()) {
            throw new RuntimeException('Standalone inventory reservations must be released or removed through the application before this migration can be rolled back.');
        }

        Schema::table('operations_stock_reservations', function (Blueprint $table): void {
            $table->dropIndex('ops_stock_reservations_manual_scope_index');
            $table->dropForeign('ops_stock_reservations_sale_fk');
            $table->dropColumn(['reference', 'reason']);
            $table->unsignedBigInteger('sale_order_id')->nullable(false)->change();
            $table->foreign(['tenant_id', 'workspace_id', 'sale_order_id'], 'ops_stock_reservations_sale_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('operations_sales_orders')
                ->restrictOnDelete();
        });
    }
};
