<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const UPDATE_TRIGGER = 'workspace_role_history_append_only_update';
    private const DELETE_TRIGGER = 'workspace_role_history_append_only_delete';

    public function up(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER workspace_role_history_append_only_update
                BEFORE UPDATE ON workspace_role_history
                FOR EACH ROW
                BEGIN
                    IF NOT (
                        OLD.changed_by IS NOT NULL
                        AND NEW.changed_by IS NULL
                        AND NEW.tenant_id <=> OLD.tenant_id
                        AND NEW.workspace_id <=> OLD.workspace_id
                        AND NEW.from_role_key <=> OLD.from_role_key
                        AND NEW.to_role_key <=> OLD.to_role_key
                        AND NEW.name_before <=> OLD.name_before
                        AND NEW.name_after <=> OLD.name_after
                        AND NEW.permissions_before <=> OLD.permissions_before
                        AND NEW.permissions_after <=> OLD.permissions_after
                        AND NEW.created_at <=> OLD.created_at
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Workspace role history is append-only';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER workspace_role_history_append_only_delete
                BEFORE DELETE ON workspace_role_history
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Workspace role history is append-only';
                END
            SQL);

            return;
        }

        if ($driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER workspace_role_history_append_only_update
                BEFORE UPDATE ON workspace_role_history
                FOR EACH ROW
                WHEN NOT (
                    OLD.changed_by IS NOT NULL
                    AND NEW.changed_by IS NULL
                    AND NEW.tenant_id IS OLD.tenant_id
                    AND NEW.workspace_id IS OLD.workspace_id
                    AND NEW.from_role_key IS OLD.from_role_key
                    AND NEW.to_role_key IS OLD.to_role_key
                    AND NEW.name_before IS OLD.name_before
                    AND NEW.name_after IS OLD.name_after
                    AND NEW.permissions_before IS OLD.permissions_before
                    AND NEW.permissions_after IS OLD.permissions_after
                    AND NEW.created_at IS OLD.created_at
                )
                BEGIN
                    SELECT RAISE(ABORT, 'Workspace role history is append-only');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER workspace_role_history_append_only_delete
                BEFORE DELETE ON workspace_role_history
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Workspace role history is append-only');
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
