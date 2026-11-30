<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['operations_purchase_orders', 'operations_sales_orders'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $table->string('idempotency_key', 100)->nullable();
                $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], $tableName.'_idempotency_unique');
            });
        }

        foreach (['purchase', 'sale'] as $kind) {
            $header = $kind === 'purchase' ? 'operations_purchase_returns' : 'operations_sales_returns';
            $item = $kind === 'purchase' ? 'operations_purchase_return_items' : 'operations_sales_return_items';
            $orderItems = $kind === 'purchase' ? 'operations_purchase_order_items' : 'operations_sales_order_items';
            Schema::table($orderItems, function (Blueprint $table) use ($orderItems): void {
                $table->unique(['tenant_id', 'workspace_id', 'id'], $orderItems.'_scope_id_unique');
            });
            $orderTable = $kind === 'purchase' ? 'operations_purchase_orders' : 'operations_sales_orders';
            $orderKey = $kind.'_order_id';
            Schema::create($header, function (Blueprint $table) use ($kind, $orderTable, $orderKey, $header): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('workspace_id');
                $table->unsignedBigInteger($orderKey);
                $table->string('idempotency_key', 100);
                $table->string('reason', 180)->nullable();
                $table->unsignedBigInteger('created_by');
                $table->timestamps();
                $table->foreign(['tenant_id', 'workspace_id'], $header.'_workspace_fk')
                    ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
                $table->foreign(['tenant_id', 'workspace_id', $orderKey], $header.'_order_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])->on($orderTable)->restrictOnDelete();
                $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
                $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], $header.'_idempotency_unique');
                $table->unique(['tenant_id', 'workspace_id', 'id'], $header.'_scope_id_unique');
            });
            Schema::create($item, function (Blueprint $table) use ($kind, $header, $orderKey, $item, $orderItems): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('workspace_id');
                $table->unsignedBigInteger($kind.'_return_id');
                $table->unsignedBigInteger($orderKey === 'purchase_order_id' ? 'purchase_order_item_id' : 'sale_order_item_id');
                $table->decimal('quantity', 20, 4);
                $table->timestamps();
                $table->foreign(['tenant_id', 'workspace_id'], $item.'_workspace_fk')
                    ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
                $table->foreign(['tenant_id', 'workspace_id', $kind.'_return_id'], $item.'_return_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])->on($header)->cascadeOnDelete();
                $orderItemKey = $kind === 'purchase' ? 'purchase_order_item_id' : 'sale_order_item_id';
                $table->foreign(['tenant_id', 'workspace_id', $orderItemKey], $item.'_order_item_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])->on($orderItems)->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['operations_purchase_order_items', 'operations_sales_order_items'] as $itemsTable) {
            Schema::table($itemsTable, function (Blueprint $table) use ($itemsTable): void {
                $table->dropUnique($itemsTable.'_scope_id_unique');
            });
        }
        Schema::dropIfExists('operations_sales_return_items');
        Schema::dropIfExists('operations_sales_returns');
        Schema::dropIfExists('operations_purchase_return_items');
        Schema::dropIfExists('operations_purchase_returns');
        foreach (['operations_purchase_orders', 'operations_sales_orders'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $table->dropUnique($tableName.'_idempotency_unique');
                $table->dropColumn('idempotency_key');
            });
        }
    }
};
