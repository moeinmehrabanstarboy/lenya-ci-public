<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UPDATE_TRIGGER = 'ops_inv_cost_journals_immutable_update';

    private const DELETE_TRIGGER = 'ops_inv_cost_journals_immutable_delete';

    private function addImmutableTriggers(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
            DB::unprepared('CREATE TRIGGER '.self::UPDATE_TRIGGER." BEFORE UPDATE ON operations_inventory_cost_journal_links FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Inventory cost journal links are immutable'; END");
            DB::unprepared('CREATE TRIGGER '.self::DELETE_TRIGGER." BEFORE DELETE ON operations_inventory_cost_journal_links FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Inventory cost journal links are immutable'; END");
        }

        if ($driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
            DB::unprepared('CREATE TRIGGER '.self::UPDATE_TRIGGER." BEFORE UPDATE ON operations_inventory_cost_journal_links FOR EACH ROW BEGIN SELECT RAISE(ABORT, 'Inventory cost journal links are immutable'); END");
            DB::unprepared('CREATE TRIGGER '.self::DELETE_TRIGGER." BEFORE DELETE ON operations_inventory_cost_journal_links FOR EACH ROW BEGIN SELECT RAISE(ABORT, 'Inventory cost journal links are immutable'); END");
        }
    }

    public function up(): void
    {
        Schema::create('operations_inventory_cost_journal_links', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('source_type', 24);
            $table->unsignedBigInteger('source_id');
            $table->unsignedBigInteger('sale_order_id');
            $table->unsignedBigInteger('sale_return_id')->nullable();
            $table->unsignedBigInteger('ledger_entry_id');
            $table->unsignedBigInteger('inventory_chart_account_id');
            $table->unsignedBigInteger('cost_chart_account_id');
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'ops_inv_cost_journal_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'sale_order_id'], 'ops_inv_cost_journal_sale_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_sales_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'sale_return_id'], 'ops_inv_cost_journal_return_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_sales_returns')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'ledger_entry_id'], 'ops_inv_cost_journal_ledger_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'inventory_chart_account_id'], 'ops_inv_cost_journal_inventory_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_chart_accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'cost_chart_account_id'], 'ops_inv_cost_journal_cost_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_chart_accounts')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'ops_inv_cost_journal_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'source_type', 'source_id'], 'ops_inv_cost_journal_source_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'ops_inv_cost_journal_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'sale_order_id', 'source_type'], 'ops_inv_cost_journal_sale_index');
            $table->index(['tenant_id', 'workspace_id', 'sale_return_id'], 'ops_inv_cost_journal_return_index');
        });

        $this->addImmutableTriggers();
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'sqlite'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
        }

        Schema::dropIfExists('operations_inventory_cost_journal_links');
    }
};
