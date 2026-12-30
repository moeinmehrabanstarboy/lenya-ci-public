<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const HEADER_UPDATE = 'financial_bank_cheque_reconciliations_no_update';

    private const HEADER_DELETE = 'financial_bank_cheque_reconciliations_no_delete';

    private const ITEM_UPDATE = 'financial_bank_cheque_reconciliation_items_no_update';

    private const ITEM_DELETE = 'financial_bank_cheque_reconciliation_items_no_delete';

    public function up(): void
    {
        Schema::create('financial_bank_cheque_reconciliations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('bank_transaction_id');
            $table->unsignedBigInteger('cheque_id');
            $table->unsignedInteger('settlement_sequence');
            $table->string('direction', 12);
            $table->unsignedSmallInteger('allocation_count');
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('matched_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'fin_bank_cheque_recon_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'bank_transaction_id'], 'fin_bank_cheque_recon_bank_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_bank_transactions')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'cheque_id'], 'fin_bank_cheque_recon_cheque_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_cheques')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'fin_bank_cheque_recon_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'bank_transaction_id'], 'fin_bank_cheque_recon_bank_unique');
            $table->unique(
                ['tenant_id', 'workspace_id', 'cheque_id', 'settlement_sequence'],
                'fin_bank_cheque_recon_settlement_unique',
            );
            $table->index(['tenant_id', 'workspace_id', 'cheque_id', 'matched_at'], 'fin_bank_cheque_recon_cheque_date_index');
        });

        Schema::create('financial_bank_cheque_reconciliation_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('reconciliation_id');
            $table->unsignedBigInteger('allocation_id');
            $table->unsignedBigInteger('journal_entry_id');
            $table->decimal('amount', 20, 4);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'reconciliation_id'], 'fin_bank_cheque_recon_items_header_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_bank_cheque_reconciliations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'allocation_id'], 'fin_bank_cheque_recon_items_allocation_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_cheque_settlement_allocations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'journal_entry_id'], 'fin_bank_cheque_recon_items_journal_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'allocation_id'], 'fin_bank_cheque_recon_items_allocation_unique');
            $table->index(['tenant_id', 'workspace_id', 'reconciliation_id'], 'fin_bank_cheque_recon_items_header_index');
        });

        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_bank_cheque_reconciliations_no_update
                BEFORE UPDATE ON financial_bank_cheque_reconciliations
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Bank cheque reconciliation records are immutable';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_bank_cheque_reconciliations_no_delete
                BEFORE DELETE ON financial_bank_cheque_reconciliations
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Bank cheque reconciliation records are immutable';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_bank_cheque_reconciliation_items_no_update
                BEFORE UPDATE ON financial_bank_cheque_reconciliation_items
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Bank cheque reconciliation items are immutable';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_bank_cheque_reconciliation_items_no_delete
                BEFORE DELETE ON financial_bank_cheque_reconciliation_items
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Bank cheque reconciliation items are immutable';
                END
            SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_bank_cheque_reconciliations_no_update
                BEFORE UPDATE ON financial_bank_cheque_reconciliations
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Bank cheque reconciliation records are immutable');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_bank_cheque_reconciliations_no_delete
                BEFORE DELETE ON financial_bank_cheque_reconciliations
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Bank cheque reconciliation records are immutable');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_bank_cheque_reconciliation_items_no_update
                BEFORE UPDATE ON financial_bank_cheque_reconciliation_items
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Bank cheque reconciliation items are immutable');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_bank_cheque_reconciliation_items_no_delete
                BEFORE DELETE ON financial_bank_cheque_reconciliation_items
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Bank cheque reconciliation items are immutable');
                END
            SQL);
        }
    }

    public function down(): void
    {
        $hasReconciliationEvidence = Schema::hasTable('financial_bank_cheque_reconciliations')
            && DB::table('financial_bank_cheque_reconciliations')->exists();
        $hasReconciliationItems = Schema::hasTable('financial_bank_cheque_reconciliation_items')
            && DB::table('financial_bank_cheque_reconciliation_items')->exists();

        if ($hasReconciliationEvidence || $hasReconciliationItems) {
            throw new RuntimeException(
                'Bank-cheque reconciliation records are immutable financial evidence; retain/export them before rollback.',
            );
        }

        DB::unprepared('DROP TRIGGER IF EXISTS '.self::HEADER_UPDATE);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::HEADER_DELETE);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::ITEM_UPDATE);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::ITEM_DELETE);
        Schema::dropIfExists('financial_bank_cheque_reconciliation_items');
        Schema::dropIfExists('financial_bank_cheque_reconciliations');
    }
};
