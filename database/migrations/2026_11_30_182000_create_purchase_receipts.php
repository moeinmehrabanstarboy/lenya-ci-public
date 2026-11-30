<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operations_purchase_receipts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('purchase_order_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->string('idempotency_key', 100);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('received_at');
            $table->timestamps();
            $table->foreign(['tenant_id', 'workspace_id'], 'ops_receipts_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'purchase_order_id'], 'ops_receipts_order_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_purchase_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'warehouse_id'], 'ops_receipts_warehouse_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_warehouses')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'ops_receipts_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'ops_receipts_idempotency_unique');
        });

        Schema::create('operations_purchase_receipt_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('receipt_id');
            $table->unsignedBigInteger('purchase_order_item_id');
            $table->decimal('quantity', 20, 4);
            $table->timestamps();
            $table->foreign(['tenant_id', 'workspace_id', 'receipt_id'], 'ops_receipt_items_receipt_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_purchase_receipts')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'purchase_order_item_id'], 'ops_receipt_items_order_item_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_purchase_order_items')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'ops_receipt_items_scope_id_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operations_purchase_receipt_items');
        Schema::dropIfExists('operations_purchase_receipts');
    }
};
