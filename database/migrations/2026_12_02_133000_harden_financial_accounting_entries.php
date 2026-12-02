<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TRIGGERS = [
        'financial_journal_entries_immutable_update',
        'financial_journal_entries_immutable_delete',
        'financial_journal_lines_immutable_update',
        'financial_journal_lines_immutable_delete',
    ];

    public function up(): void
    {
        Schema::table('financial_payable_payments', function (Blueprint $table): void {
            $table->decimal('exchange_rate', 20, 4)->default(1);
            $table->char('account_currency', 3)->nullable();
        });

        Schema::table('financial_receivable_payments', function (Blueprint $table): void {
            $table->decimal('exchange_rate', 20, 4)->default(1);
            $table->char('account_currency', 3)->nullable();
        });

        Schema::table('financial_balance_items', function (Blueprint $table): void {
            $table->string('idempotency_key', 100)->nullable();
            $table->char('payload_hash', 64)->nullable();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'fin_balance_item_idem_unique');
        });

        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            foreach (self::TRIGGERS as $trigger) {
                DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
            }

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_journal_entries_immutable_update
                BEFORE UPDATE ON financial_journal_entries
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Posted financial journal entries are immutable';
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_journal_entries_immutable_delete
                BEFORE DELETE ON financial_journal_entries
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Posted financial journal entries are immutable';
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_journal_lines_immutable_update
                BEFORE UPDATE ON financial_journal_lines
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Posted financial journal lines are immutable';
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_journal_lines_immutable_delete
                BEFORE DELETE ON financial_journal_lines
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Posted financial journal lines are immutable';
                END
            SQL);

            return;
        }

        if ($driver === 'sqlite') {
            foreach (self::TRIGGERS as $trigger) {
                DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
            }

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_journal_entries_immutable_update
                BEFORE UPDATE ON financial_journal_entries
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Posted financial journal entries are immutable');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_journal_entries_immutable_delete
                BEFORE DELETE ON financial_journal_entries
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Posted financial journal entries are immutable');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_journal_lines_immutable_update
                BEFORE UPDATE ON financial_journal_lines
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Posted financial journal lines are immutable');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_journal_lines_immutable_delete
                BEFORE DELETE ON financial_journal_lines
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Posted financial journal lines are immutable');
                END
            SQL);
        }
    }

    public function down(): void
    {
        foreach (self::TRIGGERS as $trigger) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
        }

        Schema::table('financial_balance_items', function (Blueprint $table): void {
            $table->dropUnique('fin_balance_item_idem_unique');
            $table->dropColumn(['idempotency_key', 'payload_hash']);
        });

        Schema::table('financial_receivable_payments', function (Blueprint $table): void {
            $table->dropColumn(['exchange_rate', 'account_currency']);
        });

        Schema::table('financial_payable_payments', function (Blueprint $table): void {
            $table->dropColumn(['exchange_rate', 'account_currency']);
        });
    }
};
