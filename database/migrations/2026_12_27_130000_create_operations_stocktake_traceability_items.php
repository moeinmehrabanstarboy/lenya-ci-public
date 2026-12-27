<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INSERT_TRIGGER = 'ops_stocktake_traceability_validate_insert';

    private const UPDATE_TRIGGER = 'ops_stocktake_traceability_immutable_update';

    private const DELETE_TRIGGER = 'ops_stocktake_traceability_immutable_delete';

    private function dropTriggers(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'sqlite'], true)) {
            return;
        }

        foreach ([self::INSERT_TRIGGER, self::UPDATE_TRIGGER, self::DELETE_TRIGGER] as $trigger) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
        }
    }

    private function addTriggers(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'sqlite'], true)) {
            return;
        }

        $this->dropTriggers();

        if (DB::getDriverName() === 'mysql') {
            DB::unprepared(
                "CREATE TRIGGER ".self::INSERT_TRIGGER."
                BEFORE INSERT ON operations_stocktake_traceability_items
                FOR EACH ROW
                BEGIN
                    IF NEW.system_quantity < 0 OR NEW.counted_quantity < 0
                       OR ABS(NEW.difference_quantity - (NEW.counted_quantity - NEW.system_quantity)) > 0.00005 THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stocktake traceability quantities are inconsistent';
                    END IF;

                    IF NOT EXISTS (
                        SELECT 1
                        FROM operations_stocktakes
                        WHERE id = NEW.stocktake_id
                          AND tenant_id = NEW.tenant_id
                          AND workspace_id = NEW.workspace_id
                    ) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stocktake traceability parent scope mismatch';
                    END IF;

                    IF NOT EXISTS (
                        SELECT 1
                        FROM operations_stocktake_items
                        WHERE id = NEW.stocktake_item_id
                          AND tenant_id = NEW.tenant_id
                          AND workspace_id = NEW.workspace_id
                          AND stocktake_id = NEW.stocktake_id
                          AND product_id = NEW.product_id
                    ) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stocktake traceability item scope mismatch';
                    END IF;

                    IF NOT EXISTS (
                        SELECT 1
                        FROM operations_inventory_traceability_units
                        WHERE id = NEW.traceability_unit_id
                          AND tenant_id = NEW.tenant_id
                          AND workspace_id = NEW.workspace_id
                          AND product_id = NEW.product_id
                    ) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stocktake traceability unit scope mismatch';
                    END IF;

                    IF NEW.adjustment_movement_id IS NULL AND NEW.difference_quantity <> 0 THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stocktake difference requires an inventory movement';
                    END IF;

                    IF NEW.adjustment_movement_id IS NOT NULL AND NOT EXISTS (
                        SELECT 1
                        FROM operations_inventory_movements
                        WHERE id = NEW.adjustment_movement_id
                          AND tenant_id = NEW.tenant_id
                          AND workspace_id = NEW.workspace_id
                          AND product_id = NEW.product_id
                          AND type = 'stocktake_adjustment'
                          AND reference_type = 'stocktake'
                          AND reference_id = NEW.stocktake_id
                          AND quantity = NEW.difference_quantity
                    ) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stocktake traceability movement mismatch';
                    END IF;
                END",
            );
            DB::unprepared(
                "CREATE TRIGGER ".self::UPDATE_TRIGGER."
                BEFORE UPDATE ON operations_stocktake_traceability_items
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stocktake traceability history is immutable';
                END",
            );
            DB::unprepared(
                "CREATE TRIGGER ".self::DELETE_TRIGGER."
                BEFORE DELETE ON operations_stocktake_traceability_items
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stocktake traceability history is immutable';
                END",
            );

            return;
        }

        DB::unprepared(
            "CREATE TRIGGER ".self::INSERT_TRIGGER."
            BEFORE INSERT ON operations_stocktake_traceability_items
            FOR EACH ROW
            WHEN NEW.system_quantity < 0
              OR NEW.counted_quantity < 0
              OR ABS(NEW.difference_quantity - (NEW.counted_quantity - NEW.system_quantity)) > 0.00005
              OR NOT EXISTS (
                    SELECT 1 FROM operations_stocktakes
                    WHERE id = NEW.stocktake_id
                      AND tenant_id = NEW.tenant_id
                      AND workspace_id = NEW.workspace_id
              )
              OR NOT EXISTS (
                    SELECT 1 FROM operations_stocktake_items
                    WHERE id = NEW.stocktake_item_id
                      AND tenant_id = NEW.tenant_id
                      AND workspace_id = NEW.workspace_id
                      AND stocktake_id = NEW.stocktake_id
                      AND product_id = NEW.product_id
              )
              OR NOT EXISTS (
                    SELECT 1 FROM operations_inventory_traceability_units
                    WHERE id = NEW.traceability_unit_id
                      AND tenant_id = NEW.tenant_id
                      AND workspace_id = NEW.workspace_id
                      AND product_id = NEW.product_id
              )
              OR (
                    NEW.adjustment_movement_id IS NULL
                    AND NEW.difference_quantity <> 0
              )
              OR (
                    NEW.adjustment_movement_id IS NOT NULL
                    AND NOT EXISTS (
                        SELECT 1 FROM operations_inventory_movements
                        WHERE id = NEW.adjustment_movement_id
                          AND tenant_id = NEW.tenant_id
                          AND workspace_id = NEW.workspace_id
                          AND product_id = NEW.product_id
                          AND type = 'stocktake_adjustment'
                          AND reference_type = 'stocktake'
                          AND reference_id = NEW.stocktake_id
                          AND quantity = NEW.difference_quantity
                    )
              )
            BEGIN
                SELECT RAISE(ABORT, 'Stocktake traceability scope or quantity is inconsistent');
            END",
        );
        DB::unprepared(
            "CREATE TRIGGER ".self::UPDATE_TRIGGER."
            BEFORE UPDATE ON operations_stocktake_traceability_items
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'Stocktake traceability history is immutable');
            END",
        );
        DB::unprepared(
            "CREATE TRIGGER ".self::DELETE_TRIGGER."
            BEFORE DELETE ON operations_stocktake_traceability_items
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'Stocktake traceability history is immutable');
            END",
        );
    }

    public function up(): void
    {
        if (! Schema::hasTable('operations_stocktake_traceability_items')) {
            Schema::create('operations_stocktake_traceability_items', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('workspace_id');
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('stocktake_id');
                $table->unsignedBigInteger('stocktake_item_id');
                $table->unsignedBigInteger('traceability_unit_id');
                $table->decimal('system_quantity', 20, 4);
                $table->decimal('counted_quantity', 20, 4);
                $table->decimal('difference_quantity', 20, 4);
                $table->unsignedBigInteger('adjustment_movement_id')->nullable();
                $table->unsignedBigInteger('created_by');
                $table->timestamp('created_at');

                $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'ops_stocktake_trace_product_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('operations_products')
                    ->restrictOnDelete();
                $table->foreign('stocktake_id', 'ops_stocktake_trace_parent_fk')
                    ->references('id')
                    ->on('operations_stocktakes')
                    ->restrictOnDelete();
                $table->foreign('stocktake_item_id', 'ops_stocktake_trace_item_fk')
                    ->references('id')
                    ->on('operations_stocktake_items')
                    ->restrictOnDelete();
                $table->foreign('traceability_unit_id', 'ops_stocktake_trace_unit_fk')
                    ->references('id')
                    ->on('operations_inventory_traceability_units')
                    ->restrictOnDelete();
                $table->foreign('adjustment_movement_id', 'ops_stocktake_trace_movement_fk')
                    ->references('id')
                    ->on('operations_inventory_movements')
                    ->restrictOnDelete();
                $table->foreign('created_by', 'ops_stocktake_trace_creator_fk')
                    ->references('id')
                    ->on('users')
                    ->restrictOnDelete();
                $table->unique(
                    ['tenant_id', 'workspace_id', 'stocktake_item_id', 'traceability_unit_id'],
                    'ops_stocktake_trace_identity_unique',
                );
                $table->index(
                    ['tenant_id', 'workspace_id', 'stocktake_id', 'product_id'],
                    'ops_stocktake_trace_history_index',
                );
                $table->index(
                    ['tenant_id', 'workspace_id', 'traceability_unit_id', 'stocktake_id'],
                    'ops_stocktake_trace_unit_history_index',
                );
            });
        }

        $this->addTriggers();
    }

    public function down(): void
    {
        if (Schema::hasTable('operations_stocktake_traceability_items')
            && DB::table('operations_stocktake_traceability_items')->exists()) {
            throw new \RuntimeException(
                'Stocktake traceability history exists; export and reconcile it before rollback.',
            );
        }

        $this->dropTriggers();
        Schema::dropIfExists('operations_stocktake_traceability_items');
    }
};
