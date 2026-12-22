<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('industry_workflow_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('linked_stock_reservation_id')
                ->nullable()
                ->after('linked_product_id');
            $table->index(
                ['tenant_id', 'workspace_id', 'linked_stock_reservation_id'],
                'industry_workflow_items_stock_reservation_index',
            );
            $table->foreign(
                ['tenant_id', 'workspace_id', 'linked_stock_reservation_id'],
                'industry_workflow_items_stock_reservation_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('operations_stock_reservations')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('industry_workflow_items', function (Blueprint $table): void {
            $table->dropForeign('industry_workflow_items_stock_reservation_fk');
            $table->dropIndex('industry_workflow_items_stock_reservation_index');
            $table->dropColumn('linked_stock_reservation_id');
        });
    }
};
