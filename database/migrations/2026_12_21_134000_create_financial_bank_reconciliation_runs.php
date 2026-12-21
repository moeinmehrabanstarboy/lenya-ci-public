<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_bank_reconciliation_runs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('financial_account_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->date('period_start');
            $table->date('period_end');
            $table->char('currency', 3);
            $table->decimal('opening_statement_balance', 20, 4);
            $table->decimal('statement_movement', 20, 4);
            $table->decimal('calculated_statement_balance', 20, 4);
            $table->decimal('closing_statement_balance', 20, 4);
            $table->decimal('statement_difference', 20, 4);
            $table->decimal('ledger_balance', 20, 4);
            $table->decimal('ledger_difference', 20, 4);
            $table->unsignedInteger('transaction_count')->default(0);
            $table->unsignedInteger('matched_count')->default(0);
            $table->unsignedInteger('unmatched_count')->default(0);
            $table->unsignedInteger('ignored_count')->default(0);
            $table->string('status', 32);
            $table->text('discrepancy_reason')->nullable();
            $table->char('payload_hash', 64);
            $table->string('idempotency_key', 100);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('closed_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'fin_bank_recon_runs_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'financial_account_id'], 'fin_bank_recon_runs_account_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'fin_bank_recon_runs_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();

            $table->unique(
                ['tenant_id', 'workspace_id', 'id'],
                'fin_bank_recon_runs_scope_id_unique',
            );
            $table->unique(
                ['tenant_id', 'workspace_id', 'idempotency_key'],
                'fin_bank_recon_runs_idempotency_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'financial_account_id', 'period_end'],
                'fin_bank_recon_runs_account_period_index',
            );
        });

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER fin_bank_recon_runs_no_update
BEFORE UPDATE ON financial_bank_reconciliation_runs
BEGIN
    SELECT RAISE(ABORT, 'bank reconciliation snapshots are immutable');
END;
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER fin_bank_recon_runs_no_delete
BEFORE DELETE ON financial_bank_reconciliation_runs
BEGIN
    SELECT RAISE(ABORT, 'bank reconciliation snapshots are immutable');
END;
SQL);
        } elseif (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER fin_bank_recon_runs_no_update
BEFORE UPDATE ON financial_bank_reconciliation_runs
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'bank reconciliation snapshots are immutable'
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER fin_bank_recon_runs_no_delete
BEFORE DELETE ON financial_bank_reconciliation_runs
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'bank reconciliation snapshots are immutable'
SQL);
        }
    }

    public function down(): void
    {
        if (DB::table('financial_bank_reconciliation_runs')->exists()) {
            throw new RuntimeException(
                'Bank reconciliation snapshots are immutable financial evidence; export and retain them before attempting rollback.',
            );
        }

        if (DB::getDriverName() === 'sqlite' || DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS fin_bank_recon_runs_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS fin_bank_recon_runs_no_delete');
        }

        Schema::dropIfExists('financial_bank_reconciliation_runs');
    }
};
