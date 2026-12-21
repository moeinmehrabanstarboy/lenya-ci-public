<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operations_stocktake_sessions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->string('reason', 255);
            $table->unsignedTinyInteger('rounds_required')->default(2);
            $table->unsignedTinyInteger('active_round')->default(1);
            $table->string('status', 20)->default('counting');
            $table->unsignedInteger('item_count')->default(0);
            $table->unsignedInteger('approved_count')->default(0);
            $table->unsignedInteger('revision')->default(1);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('completed_by')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason', 500)->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'ops_staged_stocktakes_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'warehouse_id'], 'ops_staged_stocktakes_warehouse_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_warehouses')->restrictOnDelete();
            $table->foreign('created_by', 'ops_staged_stocktakes_creator_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('completed_by', 'ops_staged_stocktakes_completer_fk')
                ->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'ops_staged_stocktakes_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'ops_staged_stocktakes_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'warehouse_id', 'status'], 'ops_staged_stocktakes_warehouse_status_index');
            $table->index(['tenant_id', 'workspace_id', 'created_at'], 'ops_staged_stocktakes_history_index');
        });

        Schema::create('operations_stocktake_session_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('session_id');
            $table->unsignedBigInteger('product_id');
            $table->string('product_name_snapshot', 180);
            $table->string('sku_snapshot', 100)->nullable();
            $table->unsignedBigInteger('unit_id_snapshot')->nullable();
            $table->string('unit_name_snapshot', 32)->nullable();
            $table->string('unit_symbol_snapshot', 24)->nullable();
            $table->decimal('system_quantity_snapshot', 20, 4);
            $table->timestamp('system_balance_updated_at')->nullable();
            $table->unsignedBigInteger('system_last_movement_id_snapshot')->nullable();
            $table->decimal('final_quantity', 20, 4)->nullable();
            $table->string('final_note', 500)->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'session_id'], 'ops_staged_items_session_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_stocktake_sessions')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'ops_staged_items_product_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'unit_id_snapshot'], 'ops_staged_items_unit_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_units')->restrictOnDelete();
            $table->foreign('approved_by', 'ops_staged_items_approver_fk')
                ->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'session_id', 'product_id'], 'ops_staged_items_product_unique');
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'ops_staged_items_scope_id_unique');
            $table->index(['tenant_id', 'workspace_id', 'session_id', 'approved_at'], 'ops_staged_items_approval_index');
        });

        Schema::create('operations_stocktake_session_counts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('session_id');
            $table->unsignedBigInteger('session_item_id');
            $table->unsignedTinyInteger('round_number');
            $table->decimal('counted_quantity', 20, 4);
            $table->decimal('entered_quantity', 20, 4);
            $table->unsignedBigInteger('entered_unit_id');
            $table->decimal('unit_conversion_factor', 24, 10);
            $table->string('note', 255)->nullable();
            $table->char('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('counted_by');
            $table->timestamp('counted_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'session_id'], 'ops_staged_counts_session_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_stocktake_sessions')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'session_item_id'], 'ops_staged_counts_item_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_stocktake_session_items')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'entered_unit_id'], 'ops_staged_counts_unit_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_units')->restrictOnDelete();
            $table->foreign('counted_by', 'ops_staged_counts_counter_fk')
                ->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'session_item_id', 'round_number'], 'ops_staged_counts_round_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'ops_staged_counts_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'session_id', 'round_number'], 'ops_staged_counts_session_round_index');
        });

        Schema::create('operations_stocktake_session_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('session_id');
            $table->unsignedInteger('revision');
            $table->string('event_type', 40);
            $table->json('payload')->nullable();
            $table->char('idempotency_key', 64);
            $table->unsignedBigInteger('actor_id');
            $table->timestamp('created_at');

            $table->foreign(['tenant_id', 'workspace_id', 'session_id'], 'ops_staged_events_session_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_stocktake_sessions')->restrictOnDelete();
            $table->foreign('actor_id', 'ops_staged_events_actor_fk')
                ->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'session_id', 'revision'], 'ops_staged_events_revision_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'ops_staged_events_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'session_id', 'created_at'], 'ops_staged_events_history_index');
        });

        $driver = DB::connection()->getDriverName();
        if ($driver === 'sqlite') {
            DB::unprepared("CREATE TRIGGER ops_staged_counts_no_update BEFORE UPDATE ON operations_stocktake_session_counts BEGIN SELECT RAISE(ABORT, 'Stocktake count rounds are immutable'); END");
            DB::unprepared("CREATE TRIGGER ops_staged_counts_no_delete BEFORE DELETE ON operations_stocktake_session_counts BEGIN SELECT RAISE(ABORT, 'Stocktake count rounds are immutable'); END");
            DB::unprepared("CREATE TRIGGER ops_staged_events_no_update BEFORE UPDATE ON operations_stocktake_session_events BEGIN SELECT RAISE(ABORT, 'Stocktake session events are immutable'); END");
            DB::unprepared("CREATE TRIGGER ops_staged_events_no_delete BEFORE DELETE ON operations_stocktake_session_events BEGIN SELECT RAISE(ABORT, 'Stocktake session events are immutable'); END");
        } elseif ($driver === 'mysql') {
            DB::unprepared("CREATE TRIGGER ops_staged_counts_no_update BEFORE UPDATE ON operations_stocktake_session_counts FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stocktake count rounds are immutable'");
            DB::unprepared("CREATE TRIGGER ops_staged_counts_no_delete BEFORE DELETE ON operations_stocktake_session_counts FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stocktake count rounds are immutable'");
            DB::unprepared("CREATE TRIGGER ops_staged_events_no_update BEFORE UPDATE ON operations_stocktake_session_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stocktake session events are immutable'");
            DB::unprepared("CREATE TRIGGER ops_staged_events_no_delete BEFORE DELETE ON operations_stocktake_session_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stocktake session events are immutable'");
        } else {
            throw new RuntimeException('Staged inventory stocktake requires MySQL or SQLite.');
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS ops_staged_counts_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS ops_staged_counts_no_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS ops_staged_events_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS ops_staged_events_no_delete');

        Schema::dropIfExists('operations_stocktake_session_events');
        Schema::dropIfExists('operations_stocktake_session_counts');
        Schema::dropIfExists('operations_stocktake_session_items');
        Schema::dropIfExists('operations_stocktake_sessions');
    }
};
