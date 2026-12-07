<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UPDATE_TRIGGER = 'mfg_wip_reversals_immutable_update';

    private const DELETE_TRIGGER = 'mfg_wip_reversals_immutable_delete';

    private function addImmutableTriggers(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
            DB::unprepared('CREATE TRIGGER '.self::UPDATE_TRIGGER." BEFORE UPDATE ON manufacturing_wip_reversals FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Manufacturing WIP reversals are immutable'; END");
            DB::unprepared('CREATE TRIGGER '.self::DELETE_TRIGGER." BEFORE DELETE ON manufacturing_wip_reversals FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Manufacturing WIP reversals are immutable'; END");
        }

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
            DB::unprepared('CREATE TRIGGER '.self::UPDATE_TRIGGER." BEFORE UPDATE ON manufacturing_wip_reversals FOR EACH ROW BEGIN SELECT RAISE(ABORT, 'Manufacturing WIP reversals are immutable'); END");
            DB::unprepared('CREATE TRIGGER '.self::DELETE_TRIGGER." BEFORE DELETE ON manufacturing_wip_reversals FOR EACH ROW BEGIN SELECT RAISE(ABORT, 'Manufacturing WIP reversals are immutable'); END");
        }
    }

    public function up(): void
    {
        Schema::create('manufacturing_wip_reversals', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('source_type', 32);
            $table->unsignedBigInteger('source_id');
            $table->unsignedBigInteger('production_order_id');
            $table->unsignedBigInteger('original_wip_entry_id');
            $table->unsignedBigInteger('reversal_wip_entry_id');
            $table->unsignedBigInteger('original_inventory_movement_id')->nullable();
            $table->unsignedBigInteger('reversal_inventory_movement_id')->nullable();
            $table->decimal('quantity', 20, 4)->default(0);
            $table->decimal('unit_cost', 20, 4);
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->string('reason', 255);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('reversed_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'mfg_wip_rev_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'production_order_id'], 'mfg_wip_rev_order_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_production_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'original_wip_entry_id'], 'mfg_wip_rev_original_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_wip_entries')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'reversal_wip_entry_id'], 'mfg_wip_rev_entry_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_wip_entries')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'original_inventory_movement_id'], 'mfg_wip_rev_original_move_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_inventory_movements')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'reversal_inventory_movement_id'], 'mfg_wip_rev_move_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_inventory_movements')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'mfg_wip_rev_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'reversal_wip_entry_id'], 'mfg_wip_rev_entry_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'mfg_wip_rev_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'source_type', 'source_id'], 'mfg_wip_rev_source_index');
            $table->index(['tenant_id', 'workspace_id', 'production_order_id', 'reversed_at'], 'mfg_wip_rev_order_index');
        });

        $this->addImmutableTriggers();
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'sqlite'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
        }

        Schema::dropIfExists('manufacturing_wip_reversals');
    }
};
