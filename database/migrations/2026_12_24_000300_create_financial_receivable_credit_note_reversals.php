<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_receivable_credit_note_reversals', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('credit_note_id');
            $table->unsignedBigInteger('original_journal_entry_id');
            $table->unsignedBigInteger('reversal_journal_entry_id');
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->string('reason', 500);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'fin_ar_credit_rev_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'fin_ar_credit_rev_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'credit_note_id'], 'fin_ar_credit_rev_note_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_receivable_credit_notes')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'original_journal_entry_id'], 'fin_ar_credit_rev_original_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'reversal_journal_entry_id'], 'fin_ar_credit_rev_reversal_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign('created_by', 'fin_ar_credit_rev_created_by_fk')
                ->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'credit_note_id'], 'fin_ar_credit_rev_note_unique');
            $table->unique(['tenant_id', 'workspace_id', 'original_journal_entry_id'], 'fin_ar_credit_rev_original_unique');
            $table->unique(['tenant_id', 'workspace_id', 'reversal_journal_entry_id'], 'fin_ar_credit_rev_reversal_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'fin_ar_credit_rev_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'created_at'], 'fin_ar_credit_rev_branch_date_index');
        });

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_receivable_credit_note_reversals_no_update
BEFORE UPDATE ON financial_receivable_credit_note_reversals
BEGIN
    SELECT RAISE(ABORT, 'financial receivable credit note reversals are immutable');
END;
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_receivable_credit_note_reversals_no_delete
BEFORE DELETE ON financial_receivable_credit_note_reversals
BEGIN
    SELECT RAISE(ABORT, 'financial receivable credit note reversals are immutable');
END;
SQL);
        } elseif (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_receivable_credit_note_reversals_no_update
BEFORE UPDATE ON financial_receivable_credit_note_reversals
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'financial receivable credit note reversals are immutable'
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_receivable_credit_note_reversals_no_delete
BEFORE DELETE ON financial_receivable_credit_note_reversals
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'financial receivable credit note reversals are immutable'
SQL);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('financial_receivable_credit_note_reversals')
            && DB::table('financial_receivable_credit_note_reversals')->exists()) {
            throw new RuntimeException(
                'Customer credit-note reversal evidence is immutable accounting history; retain or export it before rollback.',
            );
        }

        if (in_array(DB::getDriverName(), ['sqlite', 'mysql'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS financial_receivable_credit_note_reversals_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS financial_receivable_credit_note_reversals_no_delete');
        }

        Schema::dropIfExists('financial_receivable_credit_note_reversals');
    }
};
