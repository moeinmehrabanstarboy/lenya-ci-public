<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UPDATE_TRIGGER = 'ops_reorder_policy_events_append_only_update';
    private const DELETE_TRIGGER = 'ops_reorder_policy_events_append_only_delete';

    public function up(): void
    {
        Schema::create('operations_inventory_reorder_policies', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('minimum_quantity', 20, 4);
            $table->decimal('target_quantity', 20, 4);
            $table->string('status', 12)->default('active');
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();
            $table->foreign(['tenant_id', 'workspace_id'], 'ops_reorder_policy_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'warehouse_id'], 'ops_reorder_policy_warehouse_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_warehouses')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'ops_reorder_policy_product_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
            $table->foreign('created_by', 'ops_reorder_policy_creator_fk')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('updated_by', 'ops_reorder_policy_updater_fk')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'warehouse_id', 'product_id'], 'ops_reorder_policy_item_unique');
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'ops_reorder_policy_scope_unique');
            $table->index(['tenant_id', 'workspace_id', 'warehouse_id', 'status'], 'ops_reorder_policy_warehouse_status_index');
        });

        Schema::create('operations_inventory_reorder_policy_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('policy_id');
            $table->unsignedInteger('revision');
            $table->string('event_type', 16);
            $table->json('payload');
            $table->char('payload_hash', 64);
            $table->string('idempotency_key', 100);
            $table->unsignedBigInteger('actor_id');
            $table->timestamp('created_at');
            $table->foreign(['tenant_id', 'workspace_id', 'policy_id'], 'ops_reorder_policy_events_policy_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_inventory_reorder_policies')->restrictOnDelete();
            $table->foreign('actor_id', 'ops_reorder_policy_events_actor_fk')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'ops_reorder_policy_events_idempotency_unique');
            $table->index(['tenant_id', 'workspace_id', 'policy_id', 'revision'], 'ops_reorder_policy_events_revision_index');
        });

        $this->installAppendOnlyGuards();
    }

    private function installAppendOnlyGuards(): void
    {
        $driver = DB::getDriverName();
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER ops_reorder_policy_events_append_only_update
                BEFORE UPDATE ON operations_inventory_reorder_policy_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Inventory reorder policy events are append-only';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER ops_reorder_policy_events_append_only_delete
                BEFORE DELETE ON operations_inventory_reorder_policy_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Inventory reorder policy events are append-only';
                END
            SQL);
            return;
        }
        if ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER ops_reorder_policy_events_append_only_update
                BEFORE UPDATE ON operations_inventory_reorder_policy_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Inventory reorder policy events are append-only');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER ops_reorder_policy_events_append_only_delete
                BEFORE DELETE ON operations_inventory_reorder_policy_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Inventory reorder policy events are append-only');
                END
            SQL);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
        Schema::dropIfExists('operations_inventory_reorder_policy_events');
        Schema::dropIfExists('operations_inventory_reorder_policies');
    }
};
