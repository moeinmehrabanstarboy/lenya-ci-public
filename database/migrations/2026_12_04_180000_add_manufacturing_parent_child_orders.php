<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manufacturing_production_orders', function (Blueprint $table): void {
            $table->unsignedBigInteger('parent_production_order_id')->nullable()->after('work_center_id');
            $table->foreign(['tenant_id', 'workspace_id', 'parent_production_order_id'], 'mfg_orders_parent_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('manufacturing_production_orders')
                ->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'parent_production_order_id'], 'mfg_orders_parent_index');
        });

        Schema::table('manufacturing_production_order_materials', function (Blueprint $table): void {
            $table->string('supply_mode', 16)->default('stock')->after('bom_item_id');
            $table->unsignedBigInteger('child_production_order_id')->nullable()->after('supply_mode');
            $table->foreign(['tenant_id', 'workspace_id', 'child_production_order_id'], 'mfg_order_material_child_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('manufacturing_production_orders')
                ->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'child_production_order_id'], 'mfg_order_material_child_index');
        });
    }

    public function down(): void
    {
        Schema::table('manufacturing_production_order_materials', function (Blueprint $table): void {
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                $table->dropForeign(['tenant_id', 'workspace_id', 'child_production_order_id']);
            } else {
                $table->dropForeign('mfg_order_material_child_fk');
            }
            $table->dropIndex('mfg_order_material_child_index');
            $table->dropColumn(['supply_mode', 'child_production_order_id']);
        });

        Schema::table('manufacturing_production_orders', function (Blueprint $table): void {
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                $table->dropForeign(['tenant_id', 'workspace_id', 'parent_production_order_id']);
            } else {
                $table->dropForeign('mfg_orders_parent_fk');
            }
            $table->dropIndex('mfg_orders_parent_index');
            $table->dropColumn('parent_production_order_id');
        });
    }
};
