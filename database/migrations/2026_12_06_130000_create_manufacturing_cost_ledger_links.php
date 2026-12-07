<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UPDATE_TRIGGER = 'mfg_cost_links_immutable_update';

    private const DELETE_TRIGGER = 'mfg_cost_links_immutable_delete';

    private function addImmutableTriggers(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
            DB::unprepared('CREATE TRIGGER '.self::UPDATE_TRIGGER." BEFORE UPDATE ON manufacturing_cost_ledger_links FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Manufacturing cost ledger links are immutable'; END");
            DB::unprepared('CREATE TRIGGER '.self::DELETE_TRIGGER." BEFORE DELETE ON manufacturing_cost_ledger_links FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Manufacturing cost ledger links are immutable'; END");
        }

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
            DB::unprepared('CREATE TRIGGER '.self::UPDATE_TRIGGER." BEFORE UPDATE ON manufacturing_cost_ledger_links FOR EACH ROW BEGIN SELECT RAISE(ABORT, 'Manufacturing cost ledger links are immutable'); END");
            DB::unprepared('CREATE TRIGGER '.self::DELETE_TRIGGER." BEFORE DELETE ON manufacturing_cost_ledger_links FOR EACH ROW BEGIN SELECT RAISE(ABORT, 'Manufacturing cost ledger links are immutable'); END");
        }
    }

    public function up(): void
    {
        // Add the scoped key required by composite FKs. This does not change
        // any existing movement row or accounting history.
        Schema::table('operations_inventory_movements', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'ops_movements_scope_id_unique');
        });

        Schema::create('manufacturing_cost_ledger_links', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('source_type', 32);
            $table->unsignedBigInteger('source_id');
            $table->unsignedBigInteger('wip_entry_id')->nullable();
            $table->unsignedBigInteger('inventory_movement_id')->nullable();
            $table->unsignedBigInteger('production_order_id')->nullable();
            $table->unsignedBigInteger('ledger_entry_id');
            $table->unsignedBigInteger('debit_chart_account_id');
            $table->unsignedBigInteger('credit_chart_account_id');
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'mfg_cost_links_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'wip_entry_id'], 'mfg_cost_links_wip_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_wip_entries')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'inventory_movement_id'], 'mfg_cost_links_movement_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_inventory_movements')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'production_order_id'], 'mfg_cost_links_order_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_production_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'ledger_entry_id'], 'mfg_cost_links_ledger_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'debit_chart_account_id'], 'mfg_cost_links_debit_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_chart_accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'credit_chart_account_id'], 'mfg_cost_links_credit_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_chart_accounts')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'mfg_cost_links_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'source_type', 'source_id'], 'mfg_cost_links_source_unique');
            $table->unique(['tenant_id', 'workspace_id', 'wip_entry_id'], 'mfg_cost_links_wip_unique');
            $table->unique(['tenant_id', 'workspace_id', 'inventory_movement_id'], 'mfg_cost_links_movement_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'mfg_cost_links_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'production_order_id', 'occurred_at'], 'mfg_cost_links_order_index');
        });

        $this->addImmutableTriggers();
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'sqlite'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
        }

        Schema::dropIfExists('manufacturing_cost_ledger_links');

        Schema::table('operations_inventory_movements', function (Blueprint $table): void {
            $table->dropUnique('ops_movements_scope_id_unique');
        });
    }
};
