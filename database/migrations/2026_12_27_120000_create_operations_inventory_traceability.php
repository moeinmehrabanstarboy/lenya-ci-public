<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

return new class extends Migration
{
    private const UNIT_UPDATE_TRIGGER = 'ops_inventory_traceability_units_immutable_update';

    private const UNIT_DELETE_TRIGGER = 'ops_inventory_traceability_units_immutable_delete';

    private const ALLOCATION_UPDATE_TRIGGER = 'ops_inventory_movement_traceability_immutable_update';

    private const ALLOCATION_DELETE_TRIGGER = 'ops_inventory_movement_traceability_immutable_delete';

    private function addImmutableTriggers(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'sqlite'], true)) {
            return;
        }

        foreach ([
            'operations_inventory_traceability_units' => [
                self::UNIT_UPDATE_TRIGGER,
                self::UNIT_DELETE_TRIGGER,
                'Inventory traceability unit metadata is immutable',
            ],
            'operations_inventory_movement_traceability' => [
                self::ALLOCATION_UPDATE_TRIGGER,
                self::ALLOCATION_DELETE_TRIGGER,
                'Inventory movement traceability is immutable',
            ],
        ] as [$table, $updateTrigger, $deleteTrigger, $message]) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$updateTrigger);
            DB::unprepared('DROP TRIGGER IF EXISTS '.$deleteTrigger);

            if (DB::getDriverName() === 'mysql') {
                DB::unprepared("CREATE TRIGGER {$updateTrigger} BEFORE UPDATE ON {$table} FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}'; END");
                DB::unprepared("CREATE TRIGGER {$deleteTrigger} BEFORE DELETE ON {$table} FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}'; END");
            } else {
                DB::unprepared("CREATE TRIGGER {$updateTrigger} BEFORE UPDATE ON {$table} FOR EACH ROW BEGIN SELECT RAISE(ABORT, '{$message}'); END");
                DB::unprepared("CREATE TRIGGER {$deleteTrigger} BEFORE DELETE ON {$table} FOR EACH ROW BEGIN SELECT RAISE(ABORT, '{$message}'); END");
            }
        }
    }

    private function dropImmutableTriggers(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'sqlite'], true)) {
            return;
        }

        foreach ([
            self::UNIT_UPDATE_TRIGGER,
            self::UNIT_DELETE_TRIGGER,
            self::ALLOCATION_UPDATE_TRIGGER,
            self::ALLOCATION_DELETE_TRIGGER,
        ] as $trigger) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
        }
    }

    public function up(): void
    {
        Schema::table('operations_inventory_movements', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'product_id', 'id'],
                'ops_movements_trace_scope_unique',
            );
        });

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
            $table->check("kind IN ('lot', 'serial')");
        });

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

            $table->foreign(['tenant_id', 'workspace_id', 'product_id', 'movement_id'], 'ops_movement_trace_movement_fk')
                ->references(['tenant_id', 'workspace_id', 'product_id', 'id'])
                ->on('operations_inventory_movements')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'product_id', 'traceability_unit_id'], 'ops_movement_trace_unit_fk')
                ->references(['tenant_id', 'workspace_id', 'product_id', 'id'])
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
            $table->check('quantity > 0');
        });

        $this->addImmutableTriggers();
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

        $this->dropImmutableTriggers();

        Schema::dropIfExists('operations_inventory_movement_traceability');
        Schema::dropIfExists('operations_inventory_traceability_units');
        Schema::table('operations_inventory_movements', function (Blueprint $table): void {
            $table->dropUnique('ops_movements_trace_scope_unique');
        });
    }
};
