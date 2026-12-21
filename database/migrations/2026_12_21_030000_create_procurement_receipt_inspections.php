<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('procurement_receipt_inspections', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('receipt_id');
            $table->unsignedBigInteger('receipt_item_id');
            $table->string('inspection_status', 32);
            $table->string('discrepancy_type', 32)->nullable();
            $table->decimal('discrepancy_quantity', 20, 4)->default(0);
            $table->string('reason', 500)->nullable();
            $table->string('resolution_status', 32)->default('open');
            $table->string('resolution_reference', 150)->nullable();
            $table->text('resolution_note')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedBigInteger('inspected_by');
            $table->timestamp('inspected_at');
            $table->unsignedBigInteger('last_changed_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'procurement_receipt_inspections_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'receipt_id'], 'procurement_receipt_inspections_receipt_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_purchase_receipts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'receipt_item_id'], 'procurement_receipt_inspections_item_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_purchase_receipt_items')->restrictOnDelete();
            $table->foreign('inspected_by', 'procurement_receipt_inspections_inspector_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('last_changed_by', 'procurement_receipt_inspections_changer_fk')
                ->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'receipt_item_id'], 'procurement_receipt_inspections_item_unique');
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'procurement_receipt_inspections_scope_id_unique');
            $table->index(['tenant_id', 'workspace_id', 'inspection_status', 'resolution_status'], 'procurement_receipt_inspections_status_index');
        });

        Schema::create('procurement_receipt_inspection_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('receipt_id');
            $table->unsignedBigInteger('receipt_item_id');
            $table->unsignedInteger('revision');
            $table->string('event_type', 32);
            $table->json('payload');
            $table->char('idempotency_key', 64);
            $table->unsignedBigInteger('actor_id');
            $table->timestamp('created_at');

            $table->foreign(['tenant_id', 'workspace_id', 'receipt_id'], 'procurement_receipt_inspection_events_receipt_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_purchase_receipts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'receipt_item_id'], 'procurement_receipt_inspection_events_item_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_purchase_receipt_items')->restrictOnDelete();
            $table->foreign('actor_id', 'procurement_receipt_inspection_events_actor_fk')
                ->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'receipt_item_id', 'revision'], 'procurement_receipt_inspection_events_revision_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'procurement_receipt_inspection_events_idempotency_unique');
            $table->index(['tenant_id', 'workspace_id', 'receipt_id', 'created_at'], 'procurement_receipt_inspection_events_receipt_date_index');
        });

        $driver = DB::connection()->getDriverName();
        if ($driver === 'sqlite') {
            DB::unprepared("CREATE TRIGGER procurement_receipt_inspection_events_no_update BEFORE UPDATE ON procurement_receipt_inspection_events BEGIN SELECT RAISE(ABORT, 'Procurement receipt inspection events are immutable'); END");
            DB::unprepared("CREATE TRIGGER procurement_receipt_inspection_events_no_delete BEFORE DELETE ON procurement_receipt_inspection_events BEGIN SELECT RAISE(ABORT, 'Procurement receipt inspection events are immutable'); END");
        } elseif ($driver === 'mysql') {
            DB::unprepared("CREATE TRIGGER procurement_receipt_inspection_events_no_update BEFORE UPDATE ON procurement_receipt_inspection_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Procurement receipt inspection events are immutable'");
            DB::unprepared("CREATE TRIGGER procurement_receipt_inspection_events_no_delete BEFORE DELETE ON procurement_receipt_inspection_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Procurement receipt inspection events are immutable'");
        } else {
            throw new RuntimeException('Procurement receipt inspection immutability requires MySQL or SQLite.');
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS procurement_receipt_inspection_events_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS procurement_receipt_inspection_events_no_delete');
        Schema::dropIfExists('procurement_receipt_inspection_events');
        Schema::dropIfExists('procurement_receipt_inspections');
    }
};
