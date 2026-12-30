<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UPDATE_TRIGGER = 'financial_bank_transaction_allocations_no_update';

    private const DELETE_TRIGGER = 'financial_bank_transaction_allocations_no_delete';

    public function up(): void
    {
        Schema::create('financial_bank_transaction_allocations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('bank_transaction_id');
            $table->unsignedBigInteger('journal_entry_id');
            $table->decimal('amount', 20, 4);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('allocated_at');
            $table->timestamps();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'bank_transaction_id'],
                'fin_bank_tx_alloc_transaction_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('financial_bank_transactions')
                ->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'journal_entry_id'],
                'fin_bank_tx_alloc_journal_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('ledger_entries')
                ->restrictOnDelete();

            $table->foreign('created_by')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();

            $table->unique(
                ['tenant_id', 'workspace_id', 'id'],
                'fin_bank_tx_alloc_scope_id_unique',
            );
            $table->unique(
                ['tenant_id', 'workspace_id', 'journal_entry_id'],
                'fin_bank_tx_alloc_journal_unique',
            );
            $table->unique(
                ['tenant_id', 'workspace_id', 'bank_transaction_id', 'journal_entry_id'],
                'fin_bank_tx_alloc_transaction_journal_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'bank_transaction_id', 'allocated_at'],
                'fin_bank_tx_alloc_history_index',
            );
        });

        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_bank_transaction_allocations_no_update
                BEFORE UPDATE ON financial_bank_transaction_allocations
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Bank transaction allocations are immutable';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_bank_transaction_allocations_no_delete
                BEFORE DELETE ON financial_bank_transaction_allocations
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Bank transaction allocations are immutable';
                END
            SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_bank_transaction_allocations_no_update
                BEFORE UPDATE ON financial_bank_transaction_allocations
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Bank transaction allocations are immutable');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_bank_transaction_allocations_no_delete
                BEFORE DELETE ON financial_bank_transaction_allocations
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Bank transaction allocations are immutable');
                END
            SQL);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('financial_bank_transaction_allocations')
            && DB::table('financial_bank_transaction_allocations')->exists()) {
            throw new RuntimeException(
                'Bank transaction allocation records are immutable financial evidence; retain/export them before rollback.',
            );
        }

        DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
        Schema::dropIfExists('financial_bank_transaction_allocations');
    }
};
