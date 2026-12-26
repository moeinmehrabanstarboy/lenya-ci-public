<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $deliveryOrderItemIndex = DB::selectOne(
            'SELECT 1 FROM information_schema.STATISTICS '
            .'WHERE TABLE_SCHEMA = DATABASE() '
            .'AND TABLE_NAME = ? '
            .'AND INDEX_NAME = ? LIMIT 1',
            ['operations_sales_order_items', 'ops_soi_order_scope_id_uq'],
        );

        if ($deliveryOrderItemIndex === null) {
            Schema::table('operations_sales_order_items', function (Blueprint $table): void {
                $table->unique(
                    ['tenant_id', 'workspace_id', 'sale_order_id', 'id'],
                    'ops_soi_order_scope_id_uq',
                );
            });
        }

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

        // Release all child FKs before removing the delivery-line table and its
        // parent indexes. InnoDB can retain the returns FK on this composite
        // index after the delivery FK is removed, so rebind it to the original
        // scope/id unique key owned by the earlier Operations returns migration.
        Schema::table('industry_delivery_stop_lines', function (Blueprint $table): void {
            $table->dropForeign('industry_delivery_lines_order_item_fk');
        });

        Schema::dropIfExists('industry_delivery_stop_lines');

        Schema::table('industry_workflow_items', function (Blueprint $table): void {
            $table->dropUnique('industry_workflow_items_branch_scope_id_uq');
        });

        $indexForeignKeys = DB::select(
            'SELECT TABLE_NAME AS table_name, CONSTRAINT_NAME AS constraint_name '
            .'FROM information_schema.REFERENTIAL_CONSTRAINTS '
            .'WHERE CONSTRAINT_SCHEMA = DATABASE() '
            .'AND REFERENCED_TABLE_NAME = ? '
            .'AND UNIQUE_CONSTRAINT_NAME = ?',
            ['operations_sales_order_items', 'ops_soi_order_scope_id_uq'],
        );

        // Some MySQL versions can reuse this index for an older foreign key.
        // Never break that relationship just to make rollback remove an index:
        // retain it temporarily and let the parent table's owning migration
        // remove it later. The up() guard above makes a subsequent reapply safe.
        if ($indexForeignKeys === []) {
            Schema::table('operations_sales_order_items', function (Blueprint $table): void {
                $table->dropUnique('ops_soi_order_scope_id_uq');
            });
        }
    }
};
