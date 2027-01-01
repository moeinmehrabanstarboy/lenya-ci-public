<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_payable_credit_notes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('payable_id');
            $table->unsignedBigInteger('purchase_return_id');
            $table->unsignedBigInteger('journal_entry_id');
            $table->string('document_number', 80);
            $table->char('currency', 3);
            $table->decimal('amount', 20, 4);
            $table->decimal('base_amount', 20, 4);
            $table->decimal('inventory_cost', 20, 4);
            $table->decimal('purchase_price_variance', 20, 4);
            $table->decimal('exchange_rate', 20, 4);
            $table->decimal('payable_balance_before', 20, 4);
            $table->decimal('payable_balance_after', 20, 4);
            $table->string('reason', 500);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'fin_payable_credit_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'fin_payable_credit_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'payable_id'], 'fin_payable_credit_payable_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_payables')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'purchase_return_id'], 'fin_payable_credit_return_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_purchase_returns')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'journal_entry_id'], 'fin_payable_credit_journal_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'fin_payable_credit_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'purchase_return_id'], 'fin_payable_credit_return_unique');
            $table->unique(['tenant_id', 'workspace_id', 'document_number'], 'fin_payable_credit_number_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'fin_payable_credit_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'payable_id', 'created_at'], 'fin_payable_credit_payable_date_index');
        });

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_payable_credit_notes_no_update
BEFORE UPDATE ON financial_payable_credit_notes
BEGIN
    SELECT RAISE(ABORT, 'financial payable credit notes are immutable');
END;
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_payable_credit_notes_no_delete
BEFORE DELETE ON financial_payable_credit_notes
BEGIN
    SELECT RAISE(ABORT, 'financial payable credit notes are immutable');
END;
SQL);
        } elseif (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_payable_credit_notes_no_update
BEFORE UPDATE ON financial_payable_credit_notes
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'financial payable credit notes are immutable'
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_payable_credit_notes_no_delete
BEFORE DELETE ON financial_payable_credit_notes
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'financial payable credit notes are immutable'
SQL);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('financial_payable_credit_notes')
            && DB::table('financial_payable_credit_notes')->exists()) {
            throw new RuntimeException(
                'Supplier credit-note evidence is immutable; retain/export it before rollback.',
            );
        }

        if (in_array(DB::getDriverName(), ['sqlite', 'mysql'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS financial_payable_credit_notes_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS financial_payable_credit_notes_no_delete');
        }

        Schema::dropIfExists('financial_payable_credit_notes');
    }
};
