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

        $returnsScopeIndex = DB::selectOne(
            'SELECT 1 FROM information_schema.STATISTICS '
            .'WHERE TABLE_SCHEMA = DATABASE() '
            .'AND TABLE_NAME = ? '
            .'AND INDEX_NAME = ? LIMIT 1',
            ['operations_sales_order_items', 'operations_sales_order_items_scope_id_unique'],
        );

        if ($returnsScopeIndex === null) {
            throw new RuntimeException(
                'The original Operations Sales Order Item scope/id unique index is required to safely rebind the returns FK.',
            );
        }

        if (Schema::hasTable('operations_sales_return_items')) {
            Schema::table('operations_sales_return_items', function (Blueprint $table): void {
                $table->dropForeign('operations_sales_return_items_order_item_fk');
            });
        }

        Schema::table('operations_sales_order_items', function (Blueprint $table): void {
            $table->dropUnique('ops_soi_order_scope_id_uq');
        });

        if (Schema::hasTable('operations_sales_return_items')) {
            Schema::table('operations_sales_return_items', function (Blueprint $table): void {
                $table->foreign(
                    ['tenant_id', 'workspace_id', 'sale_order_item_id'],
                    'operations_sales_return_items_order_item_fk',
                )
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('operations_sales_order_items')
                    ->restrictOnDelete();
            });
        }
    }
};
