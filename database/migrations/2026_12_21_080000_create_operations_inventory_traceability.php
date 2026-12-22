<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL DDL is not transactional. A failed prior attempt may have
        // persisted one or both columns, so re-check before adding them.
        $addTrackingMode = ! Schema::hasColumn('operations_products', 'tracking_mode');
        $addRequiresExpiryDate = ! Schema::hasColumn('operations_products', 'requires_expiry_date');

        if ($addTrackingMode || $addRequiresExpiryDate) {
            Schema::table('operations_products', function (Blueprint $table) use (
                $addTrackingMode,
                $addRequiresExpiryDate,
            ): void {
                if ($addTrackingMode) {
                    $table->string('tracking_mode', 12)->default('none');
                }
                if ($addRequiresExpiryDate) {
                    $table->boolean('requires_expiry_date')->default(false);
                }
            });
        }

        // The movement scope key is owned by
        // 2026_12_06_130000_create_manufacturing_cost_ledger_links.php.
        // Traceability reuses it for its composite FK; do not recreate it.

        if (! Schema::hasTable('operations_inventory_traceability_units')) {
            Schema::create('operations_inventory_traceability_units', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('workspace_id');
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('warehouse_id');
                $table->string('tracking_mode', 12);
                $table->string('lot_number', 100)->nullable();
                $table->string('serial_number', 100)->nullable();
                $table->date('expires_on')->nullable();
                $table->decimal('received_quantity', 20, 4);
                $table->decimal('remaining_quantity', 20, 4);
                $table->unsignedBigInteger('origin_unit_id')->nullable();
                $table->string('source_type', 40);
                $table->unsignedBigInteger('source_id')->nullable();
                $table->unsignedBigInteger('source_item_id')->nullable();
                $table->unsignedBigInteger('created_by');
                $table->timestamp('received_at');
                $table->timestamps();
    
                $table->unique(
                    ['tenant_id', 'workspace_id', 'id'],
                    'ops_trace_units_scope_id_unique',
                );
                $table->unique(
                    ['tenant_id', 'workspace_id', 'product_id', 'serial_number'],
                    'ops_trace_units_serial_unique',
                );
                $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'ops_trace_units_product_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('operations_products')
                    ->restrictOnDelete();
                $table->foreign(['tenant_id', 'workspace_id', 'warehouse_id'], 'ops_trace_units_warehouse_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('operations_warehouses')
                    ->restrictOnDelete();
                $table->foreign(['tenant_id', 'workspace_id', 'origin_unit_id'], 'ops_trace_units_origin_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('operations_inventory_traceability_units')
                    ->restrictOnDelete();
                $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
                $table->index(
                    ['tenant_id', 'workspace_id', 'product_id', 'warehouse_id', 'remaining_quantity'],
                    'ops_trace_units_available_index',
                );
                $table->index(
                    ['tenant_id', 'workspace_id', 'product_id', 'warehouse_id', 'expires_on', 'received_at'],
                    'ops_trace_units_fefo_index',
                );
                $table->index(
                    ['tenant_id', 'workspace_id', 'source_type', 'source_id', 'source_item_id'],
                    'ops_trace_units_source_index',
                );
            });
        }

        if (! Schema::hasTable('operations_inventory_traceability_events')) {
            Schema::create('operations_inventory_traceability_events', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('workspace_id');
                $table->unsignedBigInteger('traceability_unit_id');
                $table->unsignedBigInteger('inventory_movement_id');
                $table->string('event_type', 24);
                $table->decimal('quantity', 20, 4);
                $table->unsignedBigInteger('from_warehouse_id')->nullable();
                $table->unsignedBigInteger('to_warehouse_id')->nullable();
                $table->string('source_type', 40)->nullable();
                $table->unsignedBigInteger('source_id')->nullable();
                $table->unsignedBigInteger('source_item_id')->nullable();
                $table->unsignedBigInteger('reverses_event_id')->nullable();
                $table->string('idempotency_key', 100);
                $table->unsignedBigInteger('created_by');
                $table->timestamp('occurred_at');
                $table->timestamp('created_at')->useCurrent();
    
                $table->unique(
                    ['tenant_id', 'workspace_id', 'id'],
                    'ops_trace_events_scope_id_unique',
                );
                $table->unique(
                    ['tenant_id', 'workspace_id', 'idempotency_key'],
                    'ops_trace_events_idempotency_unique',
                );
                $table->foreign(['tenant_id', 'workspace_id', 'traceability_unit_id'], 'ops_trace_events_unit_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('operations_inventory_traceability_units')
                    ->restrictOnDelete();
                $table->foreign(['tenant_id', 'workspace_id', 'inventory_movement_id'], 'ops_trace_events_movement_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('operations_inventory_movements')
                    ->restrictOnDelete();
                $table->foreign(['tenant_id', 'workspace_id', 'from_warehouse_id'], 'ops_trace_events_from_warehouse_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('operations_warehouses')
                    ->restrictOnDelete();
                $table->foreign(['tenant_id', 'workspace_id', 'to_warehouse_id'], 'ops_trace_events_to_warehouse_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('operations_warehouses')
                    ->restrictOnDelete();
                $table->foreign(['tenant_id', 'workspace_id', 'reverses_event_id'], 'ops_trace_events_reversal_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('operations_inventory_traceability_events')
                    ->restrictOnDelete();
                $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
                $table->index(
                    ['tenant_id', 'workspace_id', 'traceability_unit_id', 'created_at'],
                    'ops_trace_events_unit_history_index',
                );
                $table->index(
                    ['tenant_id', 'workspace_id', 'source_type', 'source_id', 'source_item_id'],
                    'ops_trace_events_source_index',
                );
            });
        }

        if (DB::getDriverName() === 'sqlite' || DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS ops_trace_events_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS ops_trace_events_no_delete');
        }

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_trace_events_no_update
BEFORE UPDATE ON operations_inventory_traceability_events
BEGIN
    SELECT RAISE(ABORT, 'inventory traceability events are immutable');
END;
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_trace_events_no_delete
BEFORE DELETE ON operations_inventory_traceability_events
BEGIN
    SELECT RAISE(ABORT, 'inventory traceability events are immutable');
END;
SQL);
        } elseif (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_trace_events_no_update
BEFORE UPDATE ON operations_inventory_traceability_events
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'inventory traceability events are immutable'
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_trace_events_no_delete
BEFORE DELETE ON operations_inventory_traceability_events
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'inventory traceability events are immutable'
SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite' || DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS ops_trace_events_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS ops_trace_events_no_delete');
        }

        Schema::dropIfExists('operations_inventory_traceability_events');
        Schema::dropIfExists('operations_inventory_traceability_units');

        $dropTrackingMode = Schema::hasColumn('operations_products', 'tracking_mode');
        $dropRequiresExpiryDate = Schema::hasColumn('operations_products', 'requires_expiry_date');

        if ($dropTrackingMode || $dropRequiresExpiryDate) {
            Schema::table('operations_products', function (Blueprint $table) use (
                $dropTrackingMode,
                $dropRequiresExpiryDate,
            ): void {
                $columns = [];
                if ($dropTrackingMode) {
                    $columns[] = 'tracking_mode';
                }
                if ($dropRequiresExpiryDate) {
                    $columns[] = 'requires_expiry_date';
                }
                $table->dropColumn($columns);
            });
        }
    }
};
