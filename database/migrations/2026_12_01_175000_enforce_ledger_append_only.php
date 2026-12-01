<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TRIGGERS = [
        'ledger_entries_immutable_update',
        'ledger_entries_immutable_delete',
        'ledger_lines_immutable_update',
        'ledger_lines_immutable_delete',
    ];

    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            foreach (self::TRIGGERS as $trigger) {
                DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
            }

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER ledger_entries_immutable_update
                BEFORE UPDATE ON ledger_entries
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Posted ledger records are immutable';
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER ledger_entries_immutable_delete
                BEFORE DELETE ON ledger_entries
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Posted ledger records are immutable';
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER ledger_lines_immutable_update
                BEFORE UPDATE ON ledger_lines
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Posted ledger records are immutable';
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER ledger_lines_immutable_delete
                BEFORE DELETE ON ledger_lines
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Posted ledger records are immutable';
                END
            SQL);

            return;
        }

        if ($driver === 'sqlite') {
            foreach (self::TRIGGERS as $trigger) {
                DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
            }

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER ledger_entries_immutable_update
                BEFORE UPDATE ON ledger_entries
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Posted ledger records are immutable');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER ledger_entries_immutable_delete
                BEFORE DELETE ON ledger_entries
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Posted ledger records are immutable');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER ledger_lines_immutable_update
                BEFORE UPDATE ON ledger_lines
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Posted ledger records are immutable');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER ledger_lines_immutable_delete
                BEFORE DELETE ON ledger_lines
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Posted ledger records are immutable');
                END
            SQL);
        }
    }

    public function down(): void
    {
        foreach (self::TRIGGERS as $trigger) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
        }
    }
};
