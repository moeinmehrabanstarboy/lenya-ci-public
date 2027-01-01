<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function dropTriggers(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'sqlite'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS ops_res_trace_allocations_validate_insert');
            DB::unprepared('DROP TRIGGER IF EXISTS ops_res_trace_allocations_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS ops_res_trace_allocations_no_delete');
        }
    }

    private function createTriggers(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_res_trace_allocations_validate_insert
BEFORE INSERT ON operations_stock_reservation_traceability_allocations
FOR EACH ROW
WHEN NEW.quantity <= 0
  OR NOT EXISTS (
        SELECT 1
        FROM operations_stock_reservations
        WHERE id = NEW.reservation_id
          AND tenant_id = NEW.tenant_id
          AND workspace_id = NEW.workspace_id
          AND product_id = NEW.product_id
  )
  OR NOT EXISTS (
        SELECT 1
        FROM operations_inventory_traceability_units
        WHERE id = NEW.traceability_unit_id
          AND tenant_id = NEW.tenant_id
          AND workspace_id = NEW.workspace_id
          AND product_id = NEW.product_id
  )
BEGIN
    SELECT RAISE(ABORT, 'Inventory reservation trace allocation scope or quantity is invalid');
END;
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_res_trace_allocations_no_update
BEFORE UPDATE ON operations_stock_reservation_traceability_allocations
BEGIN
    SELECT RAISE(ABORT, 'inventory reservation trace allocations are immutable');
END;
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_res_trace_allocations_no_delete
BEFORE DELETE ON operations_stock_reservation_traceability_allocations
BEGIN
    SELECT RAISE(ABORT, 'inventory reservation trace allocations are immutable');
END;
SQL);
        } elseif (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_res_trace_allocations_validate_insert
BEFORE INSERT ON operations_stock_reservation_traceability_allocations
FOR EACH ROW
BEGIN
    IF NEW.quantity <= 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Inventory reservation trace allocation quantity must be positive';
    END IF;
    IF NOT EXISTS (
        SELECT 1
        FROM operations_stock_reservations
        WHERE id = NEW.reservation_id
          AND tenant_id = NEW.tenant_id
          AND workspace_id = NEW.workspace_id
          AND product_id = NEW.product_id
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Inventory reservation trace allocation product scope mismatch';
    END IF;
    IF NOT EXISTS (
        SELECT 1
        FROM operations_inventory_traceability_units
        WHERE id = NEW.traceability_unit_id
          AND tenant_id = NEW.tenant_id
          AND workspace_id = NEW.workspace_id
          AND product_id = NEW.product_id
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Inventory reservation trace allocation unit scope mismatch';
    END IF;
END;
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_res_trace_allocations_no_update
BEFORE UPDATE ON operations_stock_reservation_traceability_allocations
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'inventory reservation trace allocations are immutable'
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_res_trace_allocations_no_delete
BEFORE DELETE ON operations_stock_reservation_traceability_allocations
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'inventory reservation trace allocations are immutable'
SQL);
        }
    }

    public function up(): void
    {
        if (! Schema::hasTable('operations_stock_reservation_traceability_allocations')) {
            Schema::create('operations_stock_reservation_traceability_allocations', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('workspace_id');
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('reservation_id');
                $table->unsignedBigInteger('traceability_unit_id');
                $table->decimal('quantity', 20, 4);
                $table->unsignedBigInteger('created_by');
                $table->timestamp('created_at')->useCurrent();

                $table->foreign(['tenant_id', 'workspace_id', 'reservation_id'], 'ops_res_trace_alloc_reservation_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('operations_stock_reservations')
                    ->restrictOnDelete();
                $table->foreign(['tenant_id', 'workspace_id', 'product_id', 'traceability_unit_id'], 'ops_res_trace_alloc_unit_fk')
                    ->references(['tenant_id', 'workspace_id', 'product_id', 'id'])
                    ->on('operations_inventory_traceability_units')
                    ->restrictOnDelete();
                $table->foreign('created_by', 'ops_res_trace_alloc_user_fk')
                    ->references('id')
                    ->on('users')
                    ->restrictOnDelete();

                $table->unique(
                    ['tenant_id', 'workspace_id', 'reservation_id', 'traceability_unit_id'],
                    'ops_res_trace_alloc_res_unit_unique',
                );
                $table->index(
                    ['tenant_id', 'workspace_id', 'product_id', 'traceability_unit_id'],
                    'ops_res_trace_alloc_unit_index',
                );
            });
        }

        $this->dropTriggers();
        $this->createTriggers();
    }

    public function down(): void
    {
        if (Schema::hasTable('operations_stock_reservation_traceability_allocations')
            && DB::table('operations_stock_reservation_traceability_allocations')->exists()) {
            throw new RuntimeException(
                'Inventory reservation trace allocations are immutable evidence and cannot be dropped while rows exist.',
            );
        }

        $this->dropTriggers();
        Schema::dropIfExists('operations_stock_reservation_traceability_allocations');
    }
};
