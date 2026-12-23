<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_receivable_credit_notes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('receivable_id');
            $table->unsignedBigInteger('sale_return_id');
            $table->unsignedBigInteger('journal_entry_id');
            $table->unsignedBigInteger('financial_account_id')->nullable();
            $table->char('refund_account_currency', 3)->nullable();
            $table->string('document_number', 80);
            $table->char('currency', 3);
            $table->decimal('amount', 20, 4);
            $table->decimal('base_amount', 20, 4);
            $table->decimal('applied_amount', 20, 4);
            $table->decimal('applied_base_amount', 20, 4);
            $table->decimal('refund_amount', 20, 4);
            $table->decimal('refund_base_amount', 20, 4);
            $table->decimal('customer_credit_amount', 20, 4);
            $table->decimal('customer_credit_base_amount', 20, 4);
            $table->decimal('exchange_rate', 20, 4);
            $table->decimal('refund_exchange_rate', 20, 4)->nullable();
            $table->decimal('receivable_balance_before', 20, 4);
            $table->decimal('receivable_balance_after', 20, 4);
            $table->string('reason', 500);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'fin_receivable_credit_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'fin_receivable_credit_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'receivable_id'], 'fin_receivable_credit_document_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_receivables')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'sale_return_id'], 'fin_receivable_credit_return_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_sales_returns')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'journal_entry_id'], 'fin_receivable_credit_journal_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'financial_account_id'], 'fin_receivable_credit_cash_account_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_accounts')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'fin_receivable_credit_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'sale_return_id'], 'fin_receivable_credit_return_unique');
            $table->unique(['tenant_id', 'workspace_id', 'document_number'], 'fin_receivable_credit_number_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'fin_receivable_credit_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'receivable_id', 'created_at'], 'fin_receivable_credit_document_date_index');
        });

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_receivable_credit_notes_no_update
BEFORE UPDATE ON financial_receivable_credit_notes
BEGIN
    SELECT RAISE(ABORT, 'financial receivable credit notes are immutable');
END;
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_receivable_credit_notes_no_delete
BEFORE DELETE ON financial_receivable_credit_notes
BEGIN
    SELECT RAISE(ABORT, 'financial receivable credit notes are immutable');
END;
SQL);
        } elseif (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_receivable_credit_notes_no_update
BEFORE UPDATE ON financial_receivable_credit_notes
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'financial receivable credit notes are immutable'
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_receivable_credit_notes_no_delete
BEFORE DELETE ON financial_receivable_credit_notes
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'financial receivable credit notes are immutable'
SQL);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('financial_receivable_credit_notes')
            && DB::table('financial_receivable_credit_notes')->exists()) {
            throw new RuntimeException(
                'Customer credit-note evidence is immutable; retain or export it before rollback.',
            );
        }

        if (in_array(DB::getDriverName(), ['sqlite', 'mysql'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS financial_receivable_credit_notes_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS financial_receivable_credit_notes_no_delete');
        }

        Schema::dropIfExists('financial_receivable_credit_notes');
    }
};
