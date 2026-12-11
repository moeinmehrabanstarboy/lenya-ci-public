<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ALLOCATION_INDEX = 'fin_bank_tx_alloc_transaction_journal_index';

    private const ORIGINAL_UNIQUE_INDEX = 'fin_bank_tx_alloc_transaction_journal_unique';

    private const UPDATE_TRIGGER = 'financial_bank_transaction_allocation_reversals_no_update';

    private const DELETE_TRIGGER = 'financial_bank_transaction_allocation_reversals_no_delete';

    private const REVERSALS_TABLE = 'financial_bank_transaction_allocation_reversals';

    public function up(): void
    {
        // MySQL DDL is not wrapped atomically by Laravel migrations. A failed
        // later statement can leave this supporting index in place, so make
        // each structural step safe to retry.
        if (! Schema::hasIndex('financial_bank_transaction_allocations', self::ALLOCATION_INDEX)) {
            Schema::table('financial_bank_transaction_allocations', function (Blueprint $table): void {
                $table->index(
                    ['tenant_id', 'workspace_id', 'bank_transaction_id', 'journal_entry_id'],
                    self::ALLOCATION_INDEX,
                );
            });
        }

        if (Schema::hasIndex('financial_bank_transaction_allocations', self::ORIGINAL_UNIQUE_INDEX, 'unique')) {
            Schema::table('financial_bank_transaction_allocations', function (Blueprint $table): void {
                $table->dropUnique(self::ORIGINAL_UNIQUE_INDEX);
            });
        }

        if (! Schema::hasTable(self::REVERSALS_TABLE)) {
            Schema::create(self::REVERSALS_TABLE, function (Blueprint $table): void {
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
                $table->foreign('created_by', 'fin_bank_tx_alloc_reversals_created_by_fk')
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
        }

        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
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
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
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
        if (Schema::hasTable(self::REVERSALS_TABLE)
            && DB::table(self::REVERSALS_TABLE)->exists()) {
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
        Schema::dropIfExists(self::REVERSALS_TABLE);

        if (! Schema::hasIndex('financial_bank_transaction_allocations', self::ORIGINAL_UNIQUE_INDEX, 'unique')) {
            Schema::table('financial_bank_transaction_allocations', function (Blueprint $table): void {
                $table->unique(
                    ['tenant_id', 'workspace_id', 'bank_transaction_id', 'journal_entry_id'],
                    self::ORIGINAL_UNIQUE_INDEX,
                );
            });
        }

        if (Schema::hasIndex('financial_bank_transaction_allocations', self::ALLOCATION_INDEX)) {
            Schema::table('financial_bank_transaction_allocations', function (Blueprint $table): void {
                $table->dropIndex(self::ALLOCATION_INDEX);
            });
        }
    }
};
