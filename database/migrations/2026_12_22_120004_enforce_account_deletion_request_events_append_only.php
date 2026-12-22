<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const UPDATE_TRIGGER = 'account_deletion_request_events_append_only_update';
    private const DELETE_TRIGGER = 'account_deletion_request_events_append_only_delete';

    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER account_deletion_request_events_append_only_update
                BEFORE UPDATE ON account_deletion_request_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Account deletion request history is append-only';
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER account_deletion_request_events_append_only_delete
                BEFORE DELETE ON account_deletion_request_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Account deletion request history is append-only';
                END
            SQL);

            return;
        }

        if ($driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER account_deletion_request_events_append_only_update
                BEFORE UPDATE ON account_deletion_request_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Account deletion request history is append-only');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER account_deletion_request_events_append_only_delete
                BEFORE DELETE ON account_deletion_request_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Account deletion request history is append-only');
                END
            SQL);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
    }
};
