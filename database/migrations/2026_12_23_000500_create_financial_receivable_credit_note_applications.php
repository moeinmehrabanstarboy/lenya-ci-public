<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_receivable_credit_note_applications', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('credit_note_id');
            $table->unsignedBigInteger('receivable_id');
            $table->unsignedBigInteger('journal_entry_id');
            $table->char('currency', 3);
            $table->decimal('amount', 20, 4);
            $table->decimal('source_base_amount', 20, 4);
            $table->decimal('receivable_base_amount', 20, 4);
            $table->decimal('fx_difference', 20, 4);
            $table->decimal('source_exchange_rate', 20, 4);
            $table->decimal('receivable_exchange_rate', 20, 4);
            $table->string('reason', 500);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'fin_credit_application_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'fin_credit_application_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'credit_note_id'], 'fin_credit_application_note_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_receivable_credit_notes')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'receivable_id'], 'fin_credit_application_receivable_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_receivables')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'journal_entry_id'], 'fin_credit_application_journal_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'fin_credit_application_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'fin_credit_application_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'credit_note_id', 'created_at'], 'fin_credit_application_note_date_index');
            $table->index(['tenant_id', 'workspace_id', 'receivable_id', 'created_at'], 'fin_credit_application_receivable_date_index');
        });

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_receivable_credit_note_applications_no_update
BEFORE UPDATE ON financial_receivable_credit_note_applications
BEGIN
    SELECT RAISE(ABORT, 'financial receivable credit applications are immutable');
END;
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_receivable_credit_note_applications_no_delete
BEFORE DELETE ON financial_receivable_credit_note_applications
BEGIN
    SELECT RAISE(ABORT, 'financial receivable credit applications are immutable');
END;
SQL);
        } elseif (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_receivable_credit_note_applications_no_update
BEFORE UPDATE ON financial_receivable_credit_note_applications
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'financial receivable credit applications are immutable'
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_receivable_credit_note_applications_no_delete
BEFORE DELETE ON financial_receivable_credit_note_applications
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'financial receivable credit applications are immutable'
SQL);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('financial_receivable_credit_note_applications')
            && DB::table('financial_receivable_credit_note_applications')->exists()) {
            throw new RuntimeException(
                'Customer credit application records are immutable accounting evidence; retain or export them before rollback.',
            );
        }

        if (in_array(DB::getDriverName(), ['sqlite', 'mysql'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS financial_receivable_credit_note_applications_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS financial_receivable_credit_note_applications_no_delete');
        }

        Schema::dropIfExists('financial_receivable_credit_note_applications');
    }
};
