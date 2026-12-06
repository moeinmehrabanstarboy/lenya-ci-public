<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    private const UPDATE_TRIGGER = 'mfg_wip_entries_immutable_update';
    private const DELETE_TRIGGER = 'mfg_wip_entries_immutable_delete';

    private function addImmutableTriggers(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
            DB::unprepared("CREATE TRIGGER ".self::UPDATE_TRIGGER." BEFORE UPDATE ON manufacturing_wip_entries FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Manufacturing WIP entries are immutable'; END");
            DB::unprepared("CREATE TRIGGER ".self::DELETE_TRIGGER." BEFORE DELETE ON manufacturing_wip_entries FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Manufacturing WIP entries are immutable'; END");
        }

        if ($driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
            DB::unprepared("CREATE TRIGGER ".self::UPDATE_TRIGGER." BEFORE UPDATE ON manufacturing_wip_entries FOR EACH ROW BEGIN SELECT RAISE(ABORT, 'Manufacturing WIP entries are immutable'); END");
            DB::unprepared("CREATE TRIGGER ".self::DELETE_TRIGGER." BEFORE DELETE ON manufacturing_wip_entries FOR EACH ROW BEGIN SELECT RAISE(ABORT, 'Manufacturing WIP entries are immutable'); END");
        }
    }

    public function up(): void
    {
        Schema::table('operations_stock_balances', function (Blueprint $table): void {
            // Existing balances remain explicitly unvalued until a controlled opening valuation.
            $table->decimal('average_unit_cost', 20, 4)->nullable();
            $table->char('valuation_currency', 3)->nullable();
        });

        Schema::table('operations_inventory_movements', function (Blueprint $table): void {
            $table->decimal('unit_cost', 20, 4)->nullable();
            $table->decimal('total_cost', 20, 4)->nullable();
            $table->char('valuation_currency', 3)->nullable();
        });

        Schema::create('manufacturing_wip_entries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('production_order_id');
            $table->string('entry_type', 24);
            $table->decimal('quantity', 20, 4);
            $table->decimal('unit_cost', 20, 4);
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id');
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'mfg_wip_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'production_order_id'], 'mfg_wip_order_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_production_orders')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'mfg_wip_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'mfg_wip_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'production_order_id', 'entry_type'], 'mfg_wip_order_type_index');
        });

        $this->addImmutableTriggers();
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'sqlite'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
        }

        Schema::dropIfExists('manufacturing_wip_entries');

        Schema::table('operations_inventory_movements', function (Blueprint $table): void {
            $table->dropColumn(['unit_cost', 'total_cost', 'valuation_currency']);
        });

        Schema::table('operations_stock_balances', function (Blueprint $table): void {
            $table->dropColumn(['average_unit_cost', 'valuation_currency']);
        });
    }
};
