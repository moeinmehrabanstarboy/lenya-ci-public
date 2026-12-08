<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UPDATE_TRIGGER = 'financial_cheque_settlement_reversals_no_update';

    private const DELETE_TRIGGER = 'financial_cheque_settlement_reversals_no_delete';

    public function up(): void
    {
        Schema::table('financial_cheques', function (Blueprint $table): void {
            $table->unsignedInteger('settlement_revision')->default(0);
        });

        Schema::table('financial_payable_payments', function (Blueprint $table): void {
            $table->timestamp('reversed_at')->nullable();
            $table->unsignedBigInteger('reversal_journal_entry_id')->nullable();
            $table->foreign(
                ['tenant_id', 'workspace_id', 'reversal_journal_entry_id'],
                'fin_payable_payment_reversal_journal_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('ledger_entries')
                ->restrictOnDelete();
        });

        Schema::table('financial_receivable_payments', function (Blueprint $table): void {
            $table->timestamp('reversed_at')->nullable();
            $table->unsignedBigInteger('reversal_journal_entry_id')->nullable();
            $table->foreign(
                ['tenant_id', 'workspace_id', 'reversal_journal_entry_id'],
                'fin_receivable_payment_reversal_journal_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('ledger_entries')
                ->restrictOnDelete();
        });

        Schema::create('financial_cheque_settlement_reversals', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('cheque_id');
            $table->unsignedInteger('settlement_sequence');
            $table->string('direction', 12);
            $table->unsignedBigInteger('payment_id');
            $table->unsignedBigInteger('original_journal_entry_id');
            $table->unsignedBigInteger('reversal_journal_entry_id');
            $table->string('reason', 500);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'fin_cheque_reversals_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'fin_cheque_reversals_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'cheque_id'], 'fin_cheque_reversals_cheque_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_cheques')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'original_journal_entry_id'], 'fin_cheque_reversals_original_journal_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'reversal_journal_entry_id'], 'fin_cheque_reversals_reversal_journal_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();

            $table->unique(
                ['tenant_id', 'workspace_id', 'cheque_id', 'settlement_sequence'],
                'fin_cheque_reversals_sequence_unique',
            );
            $table->unique(
                ['tenant_id', 'workspace_id', 'reversal_journal_entry_id'],
                'fin_cheque_reversals_journal_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'cheque_id', 'created_at'],
                'fin_cheque_reversals_history_index',
            );
        });

        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_cheque_settlement_reversals_no_update
                BEFORE UPDATE ON financial_cheque_settlement_reversals
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Cheque settlement reversals are append-only';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_cheque_settlement_reversals_no_delete
                BEFORE DELETE ON financial_cheque_settlement_reversals
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Cheque settlement reversals are append-only';
                END
            SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_cheque_settlement_reversals_no_update
                BEFORE UPDATE ON financial_cheque_settlement_reversals
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Cheque settlement reversals are append-only');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_cheque_settlement_reversals_no_delete
                BEFORE DELETE ON financial_cheque_settlement_reversals
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Cheque settlement reversals are append-only');
                END
            SQL);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
        Schema::dropIfExists('financial_cheque_settlement_reversals');

        Schema::table('financial_receivable_payments', function (Blueprint $table): void {
            $table->dropForeign('fin_receivable_payment_reversal_journal_fk');
            $table->dropColumn(['reversed_at', 'reversal_journal_entry_id']);
        });
        Schema::table('financial_payable_payments', function (Blueprint $table): void {
            $table->dropForeign('fin_payable_payment_reversal_journal_fk');
            $table->dropColumn(['reversed_at', 'reversal_journal_entry_id']);
        });
        Schema::table('financial_cheques', function (Blueprint $table): void {
            $table->dropColumn('settlement_revision');
        });
    }
};
