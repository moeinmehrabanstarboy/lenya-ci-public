<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('procurement_purchase_order_delivery_schedules', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('purchase_order_id');
            $table->date('expected_delivery_at');
            $table->string('supplier_reference', 120)->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('status', 16)->default('scheduled');
            $table->string('status_note', 500)->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'procurement_delivery_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(
                ['tenant_id', 'workspace_id', 'purchase_order_id'],
                'procurement_delivery_order_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('operations_purchase_orders')
                ->restrictOnDelete();
            $table->foreign('created_by', 'procurement_delivery_creator_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('updated_by', 'procurement_delivery_updater_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(
                ['tenant_id', 'workspace_id', 'id'],
                'procurement_delivery_scope_id_unique',
            );
            $table->unique(
                ['tenant_id', 'workspace_id', 'idempotency_key'],
                'procurement_delivery_idempotency_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'purchase_order_id', 'expected_delivery_at'],
                'procurement_delivery_order_date_index',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'status', 'expected_delivery_at'],
                'procurement_delivery_status_date_index',
            );
        });

        Schema::create('procurement_purchase_order_delivery_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('schedule_id');
            $table->unsignedInteger('revision');
            $table->string('event_type', 24);
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16);
            $table->json('payload')->nullable();
            $table->char('idempotency_key', 64);
            $table->unsignedBigInteger('actor_id');
            $table->timestamp('created_at');

            $table->foreign(
                ['tenant_id', 'workspace_id', 'schedule_id'],
                'procurement_delivery_events_schedule_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('procurement_purchase_order_delivery_schedules')
                ->restrictOnDelete();
            $table->foreign('actor_id', 'procurement_delivery_events_actor_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(
                ['tenant_id', 'workspace_id', 'idempotency_key'],
                'procurement_delivery_events_idempotency_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'schedule_id', 'revision'],
                'procurement_delivery_events_revision_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('procurement_purchase_order_delivery_events');
        Schema::dropIfExists('procurement_purchase_order_delivery_schedules');
    }
};
