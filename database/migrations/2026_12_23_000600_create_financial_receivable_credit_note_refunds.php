<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_receivable_credit_note_refunds', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('credit_note_id');
            $table->unsignedBigInteger('financial_account_id');
            $table->unsignedBigInteger('journal_entry_id');
            $table->char('currency', 3);
            $table->char('account_currency', 3);
            $table->decimal('amount', 20, 4);
            $table->decimal('source_base_amount', 20, 4);
            $table->decimal('refund_base_amount', 20, 4);
            $table->decimal('fx_difference', 20, 4);
            $table->decimal('source_exchange_rate', 20, 4);
            $table->decimal('refund_exchange_rate', 20, 4);
            $table->string('reason', 500);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'fin_credit_refund_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'fin_credit_refund_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'credit_note_id'], 'fin_credit_refund_note_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_receivable_credit_notes')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'financial_account_id'], 'fin_credit_refund_account_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'journal_entry_id'], 'fin_credit_refund_journal_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'fin_credit_refund_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'fin_credit_refund_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'credit_note_id', 'created_at'], 'fin_credit_refund_note_date_index');
            $table->index(['tenant_id', 'workspace_id', 'financial_account_id', 'created_at'], 'fin_credit_refund_account_date_index');
        });

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_receivable_credit_note_refunds_no_update
BEFORE UPDATE ON financial_receivable_credit_note_refunds
BEGIN
    SELECT RAISE(ABORT, 'financial receivable credit note refunds are immutable');
END;
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_receivable_credit_note_refunds_no_delete
BEFORE DELETE ON financial_receivable_credit_note_refunds
BEGIN
    SELECT RAISE(ABORT, 'financial receivable credit note refunds are immutable');
END;
SQL);
        } elseif (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_receivable_credit_note_refunds_no_update
BEFORE UPDATE ON financial_receivable_credit_note_refunds
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'financial receivable credit note refunds are immutable'
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_receivable_credit_note_refunds_no_delete
BEFORE DELETE ON financial_receivable_credit_note_refunds
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'financial receivable credit note refunds are immutable'
SQL);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('financial_receivable_credit_note_refunds')
            && DB::table('financial_receivable_credit_note_refunds')->exists()) {
            throw new RuntimeException(
                'Customer credit refund records are immutable accounting evidence; retain or export them before rollback.',
            );
        }

        if (in_array(DB::getDriverName(), ['sqlite', 'mysql'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS financial_receivable_credit_note_refunds_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS financial_receivable_credit_note_refunds_no_delete');
        }

        Schema::dropIfExists('financial_receivable_credit_note_refunds');
    }
};
