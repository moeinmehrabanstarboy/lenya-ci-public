<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UNIT_INSERT_TRIGGER = 'ops_inventory_traceability_units_validate_insert';

    private const UNIT_UPDATE_TRIGGER = 'ops_inventory_traceability_units_immutable_update';

    private const UNIT_DELETE_TRIGGER = 'ops_inventory_traceability_units_immutable_delete';

    private const ALLOCATION_INSERT_TRIGGER = 'ops_inventory_movement_traceability_validate_insert';

    private const ALLOCATION_UPDATE_TRIGGER = 'ops_inventory_movement_traceability_immutable_update';

    private const ALLOCATION_DELETE_TRIGGER = 'ops_inventory_movement_traceability_immutable_delete';

    private function addTriggers(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'sqlite'], true)) {
            return;
        }

        $this->dropTriggers();

        if (DB::getDriverName() === 'mysql') {
            DB::unprepared(
                "CREATE TRIGGER ".self::UNIT_INSERT_TRIGGER."
                BEFORE INSERT ON operations_inventory_traceability_units
                FOR EACH ROW
                BEGIN
                    IF NEW.kind NOT IN ('lot', 'serial') THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Traceability unit kind must be lot or serial';
                    END IF;
                END",
            );
            DB::unprepared(
                "CREATE TRIGGER ".self::ALLOCATION_INSERT_TRIGGER."
                BEFORE INSERT ON operations_inventory_movement_traceability
                FOR EACH ROW
                BEGIN
                    IF NEW.quantity <= 0 THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Traceability allocation quantity must be positive';
                    END IF;
                    IF NOT EXISTS (
                        SELECT 1
                        FROM operations_inventory_movements
                        WHERE id = NEW.movement_id
                          AND tenant_id = NEW.tenant_id
                          AND workspace_id = NEW.workspace_id
                          AND product_id = NEW.product_id
                    ) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Traceability allocation movement scope mismatch';
                    END IF;
                    IF NOT EXISTS (
                        SELECT 1
                        FROM operations_inventory_traceability_units
                        WHERE id = NEW.traceability_unit_id
                          AND tenant_id = NEW.tenant_id
                          AND workspace_id = NEW.workspace_id
                          AND product_id = NEW.product_id
                    ) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Traceability allocation unit scope mismatch';
                    END IF;
                END",
            );
            DB::unprepared(
                "CREATE TRIGGER ".self::UNIT_UPDATE_TRIGGER."
                BEFORE UPDATE ON operations_inventory_traceability_units
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Inventory traceability unit metadata is immutable';
                END",
            );
            DB::unprepared(
                "CREATE TRIGGER ".self::UNIT_DELETE_TRIGGER."
                BEFORE DELETE ON operations_inventory_traceability_units
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Inventory traceability unit metadata is immutable';
                END",
            );
            DB::unprepared(
                "CREATE TRIGGER ".self::ALLOCATION_UPDATE_TRIGGER."
                BEFORE UPDATE ON operations_inventory_movement_traceability
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Inventory movement traceability is immutable';
                END",
            );
            DB::unprepared(
                "CREATE TRIGGER ".self::ALLOCATION_DELETE_TRIGGER."
                BEFORE DELETE ON operations_inventory_movement_traceability
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Inventory movement traceability is immutable';
                END",
            );

            return;
        }

        DB::unprepared(
            "CREATE TRIGGER ".self::UNIT_INSERT_TRIGGER."
            BEFORE INSERT ON operations_inventory_traceability_units
            FOR EACH ROW
            WHEN NEW.kind NOT IN ('lot', 'serial')
            BEGIN
                SELECT RAISE(ABORT, 'Traceability unit kind must be lot or serial');
            END",
        );
        DB::unprepared(
            "CREATE TRIGGER ".self::ALLOCATION_INSERT_TRIGGER."
            BEFORE INSERT ON operations_inventory_movement_traceability
            FOR EACH ROW
            WHEN NEW.quantity <= 0
              OR NOT EXISTS (
                    SELECT 1
                    FROM operations_inventory_movements
                    WHERE id = NEW.movement_id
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
                SELECT RAISE(ABORT, 'Inventory movement traceability scope or quantity is invalid');
            END",
        );
        DB::unprepared(
            "CREATE TRIGGER ".self::UNIT_UPDATE_TRIGGER."
            BEFORE UPDATE ON operations_inventory_traceability_units
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'Inventory traceability unit metadata is immutable');
            END",
        );
        DB::unprepared(
            "CREATE TRIGGER ".self::UNIT_DELETE_TRIGGER."
            BEFORE DELETE ON operations_inventory_traceability_units
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'Inventory traceability unit metadata is immutable');
            END",
        );
        DB::unprepared(
            "CREATE TRIGGER ".self::ALLOCATION_UPDATE_TRIGGER."
            BEFORE UPDATE ON operations_inventory_movement_traceability
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'Inventory movement traceability is immutable');
            END",
        );
        DB::unprepared(
            "CREATE TRIGGER ".self::ALLOCATION_DELETE_TRIGGER."
            BEFORE DELETE ON operations_inventory_movement_traceability
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'Inventory movement traceability is immutable');
            END",
        );
    }

    private function dropTriggers(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'sqlite'], true)) {
            return;
        }

        foreach ([
            self::UNIT_INSERT_TRIGGER,
            self::UNIT_UPDATE_TRIGGER,
            self::UNIT_DELETE_TRIGGER,
            self::ALLOCATION_INSERT_TRIGGER,
            self::ALLOCATION_UPDATE_TRIGGER,
            self::ALLOCATION_DELETE_TRIGGER,
        ] as $trigger) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
        }
    }

    public function up(): void
    {
        // MySQL DDL is not transactional. A failed deployment can leave the
        // first table created while the migration itself remains unrecorded.
        if (! Schema::hasTable('operations_inventory_traceability_units')) {
            Schema::create('operations_inventory_traceability_units', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('workspace_id');
                $table->unsignedBigInteger('product_id');
                $table->string('kind', 12);
                $table->string('identifier', 160);
                $table->char('identifier_hash', 64);
                $table->string('lot_code', 160)->nullable();
                $table->char('expiry_ai', 6)->nullable();
                $table->char('production_ai', 6)->nullable();
                $table->char('packaging_ai', 6)->nullable();
                $table->char('best_before_ai', 6)->nullable();
                $table->char('sell_by_ai', 6)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();

                $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'ops_trace_units_product_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('operations_products')
                    ->restrictOnDelete();
                $table->foreign('created_by', 'ops_trace_units_creator_fk')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete();
                $table->unique(
                    ['tenant_id', 'workspace_id', 'product_id', 'kind', 'identifier_hash'],
                    'ops_trace_units_identity_unique',
                );
                $table->unique(
                    ['tenant_id', 'workspace_id', 'product_id', 'id'],
                    'ops_trace_units_scope_id_unique',
                );
                $table->index(
                    ['tenant_id', 'workspace_id', 'product_id', 'kind'],
                    'ops_trace_units_product_kind_index',
                );
                $table->index(['tenant_id', 'workspace_id', 'lot_code'], 'ops_trace_units_lot_index');
            });
        }

        if (! Schema::hasTable('operations_inventory_movement_traceability')) {
            Schema::create('operations_inventory_movement_traceability', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('workspace_id');
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('movement_id');
                $table->unsignedBigInteger('traceability_unit_id');
                $table->decimal('quantity', 20, 4);
                $table->unsignedBigInteger('created_by');
                $table->timestamp('created_at');

                $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'ops_movement_trace_product_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('operations_products')
                    ->restrictOnDelete();
                $table->foreign('movement_id', 'ops_movement_trace_movement_fk')
                    ->references('id')
                    ->on('operations_inventory_movements')
                    ->restrictOnDelete();
                $table->foreign('traceability_unit_id', 'ops_movement_trace_unit_fk')
                    ->references('id')
                    ->on('operations_inventory_traceability_units')
                    ->restrictOnDelete();
                $table->foreign('created_by', 'ops_movement_trace_creator_fk')
                    ->references('id')
                    ->on('users')
                    ->restrictOnDelete();
                $table->unique(
                    ['tenant_id', 'workspace_id', 'movement_id', 'traceability_unit_id'],
                    'ops_movement_trace_identity_unique',
                );
                $table->index(
                    ['tenant_id', 'workspace_id', 'traceability_unit_id', 'movement_id'],
                    'ops_movement_trace_unit_history_index',
                );
                $table->index(
                    ['tenant_id', 'workspace_id', 'product_id', 'movement_id'],
                    'ops_movement_trace_product_index',
                );
            });
        }

        $this->addTriggers();
    }

    public function down(): void
    {
        if (Schema::hasTable('operations_inventory_movement_traceability')
            && DB::table('operations_inventory_movement_traceability')->exists()) {
            throw new RuntimeException(
                'Inventory traceability history exists; export and reconcile it before rollback.',
            );
        }

        if (Schema::hasTable('operations_inventory_traceability_units')
            && DB::table('operations_inventory_traceability_units')->exists()) {
            throw new RuntimeException(
                'Inventory traceability units exist; export and reconcile them before rollback.',
            );
        }

        $this->dropTriggers();

        Schema::dropIfExists('operations_inventory_movement_traceability');
        Schema::dropIfExists('operations_inventory_traceability_units');
    }
};
