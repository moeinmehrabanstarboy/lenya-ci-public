<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_operation_transfers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('source_branch_id');
            $table->unsignedBigInteger('destination_branch_id');
            $table->unsignedBigInteger('transit_warehouse_id')->nullable();
            $table->string('reference', 50);
            $table->string('status', 24)->default('draft');
            $table->string('idempotency_key', 100);
            $table->text('reason');
            $table->text('notes')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->unsignedBigInteger('shipped_by')->nullable();
            $table->unsignedBigInteger('received_by')->nullable();
            $table->unsignedBigInteger('completed_by')->nullable();
            $table->unsignedBigInteger('rejected_by')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'branch_transfers_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'reference'], 'branch_transfers_reference_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'branch_transfers_idempotency_unique');

            $table->foreign(['tenant_id', 'workspace_id'], 'branch_transfers_workspace_fk')
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'organization_id'], 'branch_transfers_organization_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('organizations')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'source_branch_id'], 'branch_transfers_source_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'destination_branch_id'], 'branch_transfers_destination_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'transit_warehouse_id'], 'branch_transfers_transit_warehouse_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('operations_warehouses')
                ->restrictOnDelete();

            foreach ([
                'created_by',
                'requested_by',
                'approved_by',
                'shipped_by',
                'received_by',
                'completed_by',
                'rejected_by',
                'cancelled_by',
            ] as $column) {
                $table->foreign($column, 'branch_transfers_'.$column.'_fk')
                    ->references('id')
                    ->on('users')
                    ->restrictOnDelete();
            }

            $table->index(['tenant_id', 'workspace_id', 'status', 'created_at'], 'branch_transfers_status_created_index');
            $table->index(['tenant_id', 'workspace_id', 'source_branch_id', 'created_at'], 'branch_transfers_source_created_index');
            $table->index(['tenant_id', 'workspace_id', 'destination_branch_id', 'created_at'], 'branch_transfers_destination_created_index');
        });

        Schema::create('branch_operation_transfer_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('transfer_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('source_warehouse_id');
            $table->unsignedBigInteger('destination_warehouse_id');
            $table->decimal('quantity', 20, 4);
            $table->timestamps();

            $table->unique(
                ['tenant_id', 'workspace_id', 'transfer_id', 'product_id', 'source_warehouse_id', 'destination_warehouse_id'],
                'branch_transfer_items_identity_unique',
            );

            $table->foreign(['tenant_id', 'workspace_id', 'transfer_id'], 'branch_transfer_items_transfer_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('branch_operation_transfers')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'branch_transfer_items_product_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('operations_products')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'source_warehouse_id'], 'branch_transfer_items_source_warehouse_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('operations_warehouses')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'destination_warehouse_id'], 'branch_transfer_items_destination_warehouse_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('operations_warehouses')
                ->restrictOnDelete();

            $table->index(['tenant_id', 'workspace_id', 'product_id'], 'branch_transfer_items_product_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_operation_transfer_items');
        Schema::dropIfExists('branch_operation_transfers');
    }
};
