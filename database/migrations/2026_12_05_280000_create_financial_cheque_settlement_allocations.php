<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UPDATE_TRIGGER = 'financial_cheque_settlement_allocations_no_update';

    private const DELETE_TRIGGER = 'financial_cheque_settlement_allocations_no_delete';

    public function up(): void
    {
        Schema::table('financial_cheque_settlement_reversals', function (Blueprint $table): void {
            $table->dropUnique('fin_cheque_reversals_sequence_unique');
            $table->unique(
                ['tenant_id', 'workspace_id', 'cheque_id', 'settlement_sequence', 'payment_id'],
                'fin_cheque_reversals_payment_sequence_unique',
            );
        });

        Schema::create('financial_cheque_settlement_allocations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('cheque_id');
            $table->unsignedInteger('settlement_sequence');
            $table->string('direction', 12);
            $table->string('document_type', 12);
            $table->unsignedBigInteger('payable_id')->nullable();
            $table->unsignedBigInteger('receivable_id')->nullable();
            $table->unsignedBigInteger('payment_id');
            $table->unsignedBigInteger('journal_entry_id');
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('settled_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'fin_cheque_allocations_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'fin_cheque_allocations_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'cheque_id'], 'fin_cheque_allocations_cheque_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_cheques')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'payable_id'], 'fin_cheque_allocations_payable_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_payables')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'receivable_id'], 'fin_cheque_allocations_receivable_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_receivables')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'journal_entry_id'], 'fin_cheque_allocations_journal_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();

            $table->unique(
                ['tenant_id', 'workspace_id', 'cheque_id', 'settlement_sequence', 'document_type', 'payable_id', 'receivable_id'],
                'fin_cheque_allocations_document_unique',
            );
            $table->unique(
                ['tenant_id', 'workspace_id', 'payment_id'],
                'fin_cheque_allocations_payment_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'cheque_id', 'settlement_sequence'],
                'fin_cheque_allocations_settlement_index',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'document_type', 'settled_at'],
                'fin_cheque_allocations_document_date_index',
            );
        });

        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_cheque_settlement_allocations_no_update
                BEFORE UPDATE ON financial_cheque_settlement_allocations
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Cheque settlement allocations are immutable';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_cheque_settlement_allocations_no_delete
                BEFORE DELETE ON financial_cheque_settlement_allocations
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Cheque settlement allocations are immutable';
                END
            SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_cheque_settlement_allocations_no_update
                BEFORE UPDATE ON financial_cheque_settlement_allocations
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Cheque settlement allocations are immutable');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_cheque_settlement_allocations_no_delete
                BEFORE DELETE ON financial_cheque_settlement_allocations
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Cheque settlement allocations are immutable');
                END
            SQL);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('financial_cheque_settlement_allocations')
            && DB::table('financial_cheque_settlement_allocations')->exists()) {
            throw new RuntimeException(
                'Cheque settlement allocations are immutable financial evidence; retain/export them before rollback.',
            );
        }

        DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
        Schema::dropIfExists('financial_cheque_settlement_allocations');

        Schema::table('financial_cheque_settlement_reversals', function (Blueprint $table): void {
            $table->dropUnique('fin_cheque_reversals_payment_sequence_unique');
            $table->unique(
                ['tenant_id', 'workspace_id', 'cheque_id', 'settlement_sequence'],
                'fin_cheque_reversals_sequence_unique',
            );
        });
    }
};
