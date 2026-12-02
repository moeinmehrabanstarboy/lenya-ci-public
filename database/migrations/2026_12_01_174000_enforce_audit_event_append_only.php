<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const UPDATE_TRIGGER = 'audit_events_append_only_update';
    private const DELETE_TRIGGER = 'audit_events_append_only_delete';

    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER audit_events_append_only_update
                BEFORE UPDATE ON audit_events
                FOR EACH ROW
                BEGIN
                    IF NOT (
                        OLD.actor_user_id IS NOT NULL
                        AND NEW.actor_user_id IS NULL
                        AND NEW.tenant_id <=> OLD.tenant_id
                        AND NEW.workspace_id <=> OLD.workspace_id
                        AND NEW.event_key <=> OLD.event_key
                        AND NEW.subject_type <=> OLD.subject_type
                        AND NEW.subject_id <=> OLD.subject_id
                        AND NEW.metadata <=> OLD.metadata
                        AND NEW.occurred_at <=> OLD.occurred_at
                        AND NEW.created_at <=> OLD.created_at
                        AND NEW.updated_at <=> OLD.updated_at
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Audit events are append-only';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER audit_events_append_only_delete
                BEFORE DELETE ON audit_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Audit events are append-only';
                END
            SQL);

            return;
        }

        if ($driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER audit_events_append_only_update
                BEFORE UPDATE ON audit_events
                FOR EACH ROW
                WHEN NOT (
                    OLD.actor_user_id IS NOT NULL
                    AND NEW.actor_user_id IS NULL
                    AND NEW.tenant_id IS OLD.tenant_id
                    AND NEW.workspace_id IS OLD.workspace_id
                    AND NEW.event_key IS OLD.event_key
                    AND NEW.subject_type IS OLD.subject_type
                    AND NEW.subject_id IS OLD.subject_id
                    AND NEW.metadata IS OLD.metadata
                    AND NEW.occurred_at IS OLD.occurred_at
                    AND NEW.created_at IS OLD.created_at
                    AND NEW.updated_at IS OLD.updated_at
                )
                BEGIN
                    SELECT RAISE(ABORT, 'Audit events are append-only');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER audit_events_append_only_delete
                BEFORE DELETE ON audit_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Audit events are append-only');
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
