<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operations_sales_order_items', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'sale_order_id', 'id'],
                'ops_soi_order_scope_id_uq',
            );
        });

        Schema::table('industry_workflow_items', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'branch_id', 'id'],
                'industry_workflow_items_branch_scope_id_uq',
            );
        });

        Schema::create('industry_delivery_stop_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('delivery_stop_id');
            $table->unsignedBigInteger('sales_order_id');
            $table->unsignedBigInteger('sales_order_item_id');
            $table->string('base_unit_name', 64);
            $table->string('base_unit_symbol', 24)->nullable();
            $table->decimal('quantity_delivered', 20, 4)->default(0);
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'industry_delivery_lines_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();
            $table->foreign(
                ['tenant_id', 'workspace_id', 'branch_id', 'delivery_stop_id'],
                'industry_delivery_lines_stop_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])
                ->on('industry_workflow_items')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'sales_order_id'], 'industry_delivery_lines_order_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('operations_sales_orders')
                ->restrictOnDelete();
            $table->foreign(
                ['tenant_id', 'workspace_id', 'sales_order_id', 'sales_order_item_id'],
                'industry_delivery_lines_order_item_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'sale_order_id', 'id'])
                ->on('operations_sales_order_items')
                ->restrictOnDelete();
            $table->foreign('created_by', 'industry_delivery_lines_creator_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('updated_by', 'industry_delivery_lines_updater_fk')
                ->references('id')->on('users')->restrictOnDelete();

            $table->unique(
                ['tenant_id', 'workspace_id', 'delivery_stop_id', 'sales_order_item_id'],
                'industry_delivery_lines_stop_item_uq',
            );
            $table->unique(
                ['tenant_id', 'workspace_id', 'id'],
                'industry_delivery_lines_scope_id_uq',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'sales_order_id', 'sales_order_item_id'],
                'industry_delivery_lines_order_item_idx',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'branch_id', 'delivery_stop_id'],
                'industry_delivery_lines_branch_stop_idx',
            );
        });
    }

    public function down(): void
    {
        if (DB::table('industry_delivery_stop_lines')->exists()) {
            throw new RuntimeException(
                'Delivery line fulfilment records must be retained; this migration cannot be rolled back while records exist.',
            );
        }

        // MySQL requires every child FK to be released before its referenced
        // parent index can be dropped. Explicitly remove this composite FK first,
        // rather than relying on DROP TABLE side effects to release the index.
        Schema::table('industry_delivery_stop_lines', function (Blueprint $table): void {
            $table->dropForeign('industry_delivery_lines_order_item_fk');
        });

        Schema::dropIfExists('industry_delivery_stop_lines');

        Schema::table('industry_workflow_items', function (Blueprint $table): void {
            $table->dropUnique('industry_workflow_items_branch_scope_id_uq');
        });

        $remainingOrderItemForeignKeys = DB::select(
            'SELECT TABLE_NAME AS table_name, CONSTRAINT_NAME AS constraint_name, '
            ."GROUP_CONCAT(REFERENCED_COLUMN_NAME ORDER BY ORDINAL_POSITION SEPARATOR ',') AS referenced_columns "
            .'FROM information_schema.KEY_COLUMN_USAGE '
            .'WHERE TABLE_SCHEMA = DATABASE() '
            ."AND REFERENCED_TABLE_NAME = 'operations_sales_order_items' "
            .'GROUP BY TABLE_NAME, CONSTRAINT_NAME',
        );

        if ($remainingOrderItemForeignKeys !== []) {
            throw new RuntimeException(
                'Unexpected foreign keys still reference operations_sales_order_items after delivery line rollback: '
                .json_encode($remainingOrderItemForeignKeys, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            );
        }

        Schema::table('operations_sales_order_items', function (Blueprint $table): void {
            $table->dropUnique('ops_soi_order_scope_id_uq');
        });
    }
};
