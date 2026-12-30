<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('industry_workflow_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('linked_sales_order_id')
                ->nullable()
                ->after('branch_id');

            $table->foreign(
                ['tenant_id', 'workspace_id', 'linked_sales_order_id'],
                'industry_workflow_items_sales_order_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('operations_sales_orders')
                ->restrictOnDelete();

            $table->index(
                ['tenant_id', 'workspace_id', 'linked_sales_order_id'],
                'industry_workflow_items_sales_order_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('industry_workflow_items', function (Blueprint $table): void {
            $table->dropForeign('industry_workflow_items_sales_order_fk');
            $table->dropIndex('industry_workflow_items_sales_order_index');
            $table->dropColumn('linked_sales_order_id');
        });
    }
};
