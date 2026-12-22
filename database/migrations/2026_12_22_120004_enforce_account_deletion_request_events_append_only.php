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

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER account_deletion_request_events_append_only_update
                BEFORE UPDATE ON account_deletion_request_events
                FOR EACH ROW
                BEGIN
                    IF NOT (
                        OLD.actor_user_id IS NOT NULL
                        AND NEW.actor_user_id IS NULL
                        AND NEW.account_deletion_request_id <=> OLD.account_deletion_request_id
                        AND NEW.event_key <=> OLD.event_key
                        AND NEW.from_status <=> OLD.from_status
                        AND NEW.to_status <=> OLD.to_status
                        AND NEW.note <=> OLD.note
                        AND NEW.created_at <=> OLD.created_at
                        AND NEW.updated_at <=> OLD.updated_at
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Account deletion request history is append-only';
                    END IF;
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
                WHEN NOT (
                    OLD.actor_user_id IS NOT NULL
                    AND NEW.actor_user_id IS NULL
                    AND NEW.account_deletion_request_id IS OLD.account_deletion_request_id
                    AND NEW.event_key IS OLD.event_key
                    AND NEW.from_status IS OLD.from_status
                    AND NEW.to_status IS OLD.to_status
                    AND NEW.note IS OLD.note
                    AND NEW.created_at IS OLD.created_at
                    AND NEW.updated_at IS OLD.updated_at
                )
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
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true) || $driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
        }
    }
};
