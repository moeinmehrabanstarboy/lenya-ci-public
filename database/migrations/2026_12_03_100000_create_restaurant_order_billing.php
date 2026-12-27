<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurant_order_items', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'order_id', 'id'],
                'restaurant_order_items_scope_order_id_unique',
            );
        });

        Schema::create('restaurant_order_bill_batches', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('order_id');
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'restaurant_bill_batches_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'id'], 'restaurant_bill_batches_scope_branch_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'order_id'], 'restaurant_bill_batches_order_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'restaurant_bill_batches_idempotency_unique');
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'order_id'], 'restaurant_bill_batches_order_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])
                ->on('restaurant_orders')
                ->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('restaurant_order_bills', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('batch_id');
            $table->string('bill_number', 80);
            $table->string('label', 100);
            $table->char('currency', 3);
            $table->decimal('subtotal_amount', 20, 4);
            $table->string('discount_type', 16)->default('none');
            $table->decimal('discount_value', 20, 4)->default(0);
            $table->decimal('discount_amount', 20, 4)->default(0);
            $table->decimal('tax_rate', 9, 4)->default(0);
            $table->decimal('tax_amount', 20, 4)->default(0);
            $table->decimal('total_amount', 20, 4);
            $table->decimal('paid_amount', 20, 4)->default(0);
            $table->string('status', 20)->default('open');
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'restaurant_bills_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'id'], 'restaurant_bills_scope_branch_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'order_id', 'id'], 'restaurant_bills_scope_order_bill_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'bill_number'], 'restaurant_bills_number_unique');
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'order_id'], 'restaurant_bills_order_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])
                ->on('restaurant_orders')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'batch_id'], 'restaurant_bills_batch_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])
                ->on('restaurant_order_bill_batches')
                ->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'order_id', 'status'], 'restaurant_bills_order_status_index');
        });

        Schema::create('restaurant_order_bill_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('bill_id');
            $table->unsignedBigInteger('order_item_id');
            $table->string('item_name', 160);
            $table->decimal('quantity', 20, 4);
            $table->decimal('unit_amount', 20, 4);
            $table->decimal('line_total', 20, 4);
            $table->char('currency', 3);
            $table->timestamps();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'restaurant_bill_items_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'bill_id', 'order_item_id'], 'restaurant_bill_items_item_unique');
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'order_id', 'bill_id'], 'restaurant_bill_items_bill_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'order_id', 'id'])
                ->on('restaurant_order_bills')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'order_id', 'order_item_id'], 'restaurant_bill_items_order_item_fk')
                ->references(['tenant_id', 'workspace_id', 'order_id', 'id'])
                ->on('restaurant_order_items')
                ->restrictOnDelete();
        });

        Schema::table('restaurant_order_settlements', function (Blueprint $table): void {
            $table->dropUnique('restaurant_settlements_order_unique');
            $table->unsignedBigInteger('bill_id')->nullable()->after('order_id');
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'bill_id'], 'restaurant_settlements_bill_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])
                ->on('restaurant_order_bills')
                ->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'order_id', 'settled_at'], 'restaurant_settlements_order_date_index');
            $table->index(['tenant_id', 'workspace_id', 'bill_id', 'settled_at'], 'restaurant_settlements_bill_date_index');
        });
    }

    public function down(): void
    {
        if (DB::table('restaurant_order_bill_batches')->exists()
            || DB::table('restaurant_order_settlements')->whereNotNull('bill_id')->exists()) {
            throw new RuntimeException(
                'Split restaurant bills or their payments exist; export and reconcile them before rolling back this migration.'
            );
        }

        Schema::table('restaurant_order_settlements', function (Blueprint $table): void {
            $table->dropForeign('restaurant_settlements_bill_fk');

            // Keep a dedicated child-side index for the original composite
            // order foreign key before removing the wider reporting index.
            $table->index(
                ['tenant_id', 'workspace_id', 'branch_id', 'order_id'],
                'restaurant_settlements_order_fk_index',
            );
            $table->dropIndex('restaurant_settlements_order_date_index');
            $table->dropIndex('restaurant_settlements_bill_date_index');
            $table->dropColumn('bill_id');
            $table->unique(['tenant_id', 'workspace_id', 'order_id'], 'restaurant_settlements_order_unique');
        });

        Schema::dropIfExists('restaurant_order_bill_items');
        Schema::dropIfExists('restaurant_order_bills');
        Schema::dropIfExists('restaurant_order_bill_batches');

        Schema::table('restaurant_order_items', function (Blueprint $table): void {
            $table->dropUnique('restaurant_order_items_scope_order_id_unique');
        });
    }
};
