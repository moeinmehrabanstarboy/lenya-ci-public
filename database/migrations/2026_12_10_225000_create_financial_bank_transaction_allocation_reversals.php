<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UPDATE_TRIGGER = 'financial_bank_transaction_allocation_reversals_no_update';

    private const DELETE_TRIGGER = 'financial_bank_transaction_allocation_reversals_no_delete';

    public function up(): void
    {
        Schema::table('financial_bank_transaction_allocations', function (Blueprint $table): void {
            $table->index(
                ['tenant_id', 'workspace_id', 'bank_transaction_id', 'journal_entry_id'],
                'fin_bank_tx_alloc_transaction_journal_index',
            );
            $table->dropUnique('fin_bank_tx_alloc_transaction_journal_unique');
        });

        Schema::create('financial_bank_transaction_allocation_reversals', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('allocation_id');
            $table->unsignedBigInteger('created_by');
            $table->string('reason', 500);
            $table->timestamp('reversed_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'allocation_id'], 'fin_bank_tx_alloc_reversals_allocation_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('financial_bank_transaction_allocations')
                ->restrictOnDelete();
            $table->foreign('created_by')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();

            $table->unique(
                ['tenant_id', 'workspace_id', 'allocation_id'],
                'fin_bank_tx_alloc_reversals_allocation_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'reversed_at'],
                'fin_bank_tx_alloc_reversals_history_index',
            );
        });

        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_bank_transaction_allocation_reversals_no_update
                BEFORE UPDATE ON financial_bank_transaction_allocation_reversals
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Bank transaction allocation reversals are immutable';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_bank_transaction_allocation_reversals_no_delete
                BEFORE DELETE ON financial_bank_transaction_allocation_reversals
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Bank transaction allocation reversals are immutable';
                END
            SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_bank_transaction_allocation_reversals_no_update
                BEFORE UPDATE ON financial_bank_transaction_allocation_reversals
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Bank transaction allocation reversals are immutable');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_bank_transaction_allocation_reversals_no_delete
                BEFORE DELETE ON financial_bank_transaction_allocation_reversals
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Bank transaction allocation reversals are immutable');
                END
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::table('financial_bank_transaction_allocation_reversals')->exists()) {
            throw new RuntimeException(
                'Bank allocation reversals exist; preserve their immutable reconciliation history before rollback.',
            );
        }

        $hasDuplicatePairs = DB::table('financial_bank_transaction_allocations')
            ->select(['tenant_id', 'workspace_id', 'bank_transaction_id', 'journal_entry_id'])
            ->groupBy('tenant_id', 'workspace_id', 'bank_transaction_id', 'journal_entry_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasDuplicatePairs) {
            throw new RuntimeException(
                'Repeated bank allocation history exists; the original unique pair constraint cannot be restored safely.',
            );
        }

        DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
        Schema::dropIfExists('financial_bank_transaction_allocation_reversals');

        Schema::table('financial_bank_transaction_allocations', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'bank_transaction_id', 'journal_entry_id'],
                'fin_bank_tx_alloc_transaction_journal_unique',
            );
            $table->dropIndex('fin_bank_tx_alloc_transaction_journal_index');
        });
    }
};
