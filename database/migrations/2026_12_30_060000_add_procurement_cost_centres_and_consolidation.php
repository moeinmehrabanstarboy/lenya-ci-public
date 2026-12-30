<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procurement_requests', function (Blueprint $table): void {
            $table->unsignedBigInteger('cost_center_id')->nullable()->after('budget_id');
            $table->foreign(
                ['tenant_id', 'workspace_id', 'cost_center_id'],
                'procurement_requests_cost_center_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('cost_centers')
                ->restrictOnDelete();
            $table->index(
                ['tenant_id', 'workspace_id', 'cost_center_id'],
                'procurement_requests_cost_center_index',
            );
        });

        Schema::table('operations_purchase_orders', function (Blueprint $table): void {
            $table->unsignedBigInteger('cost_center_id')->nullable()->after('warehouse_id');
            $table->foreign(
                ['tenant_id', 'workspace_id', 'cost_center_id'],
                'operations_purchase_orders_cost_center_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('cost_centers')
                ->restrictOnDelete();
            $table->index(
                ['tenant_id', 'workspace_id', 'cost_center_id'],
                'operations_purchase_orders_cost_center_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('operations_purchase_orders', function (Blueprint $table): void {
            $table->dropForeign('operations_purchase_orders_cost_center_fk');
            $table->dropIndex('operations_purchase_orders_cost_center_index');
            $table->dropColumn('cost_center_id');
        });

        Schema::table('procurement_requests', function (Blueprint $table): void {
            $table->dropForeign('procurement_requests_cost_center_fk');
            $table->dropIndex('procurement_requests_cost_center_index');
            $table->dropColumn('cost_center_id');
        });
    }
};
