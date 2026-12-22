<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS workspace_roles_protect_assigned_update');
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER workspace_roles_protect_assigned_update
                BEFORE UPDATE ON workspace_roles
                FOR EACH ROW
                BEGIN
                    IF NEW.tenant_id <> OLD.tenant_id
                       OR NEW.workspace_id <> OLD.workspace_id
                       OR NEW.role_key <> OLD.role_key THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Workspace role scope and key are immutable';
                    END IF;

                    IF NEW.permissions <> OLD.permissions AND (
                        EXISTS (
                            SELECT 1 FROM workspace_user
                            WHERE tenant_id = OLD.tenant_id
                              AND workspace_id = OLD.workspace_id
                              AND role = OLD.role_key
                        ) OR EXISTS (
                            SELECT 1 FROM workspace_invitations
                            WHERE tenant_id = OLD.tenant_id
                              AND workspace_id = OLD.workspace_id
                              AND role = OLD.role_key
                        )
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Assigned Workspace role permissions must be versioned';
                    END IF;
                END
            SQL);

            DB::unprepared('DROP TRIGGER IF EXISTS workspace_roles_protect_assigned_delete');

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER workspace_roles_protect_assigned_delete
                BEFORE DELETE ON workspace_roles
                FOR EACH ROW
                BEGIN
                    IF EXISTS (
                        SELECT 1 FROM workspace_user
                        WHERE tenant_id = OLD.tenant_id
                          AND workspace_id = OLD.workspace_id
                          AND role = OLD.role_key
                    ) OR EXISTS (
                        SELECT 1 FROM workspace_invitations
                        WHERE tenant_id = OLD.tenant_id
                          AND workspace_id = OLD.workspace_id
                          AND role = OLD.role_key
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Assigned Workspace roles cannot be deleted';
                    END IF;
                END
            SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS workspace_roles_protect_assigned_update');

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER workspace_roles_protect_assigned_update
                BEFORE UPDATE ON workspace_roles
                FOR EACH ROW
                WHEN NEW.tenant_id <> OLD.tenant_id
                  OR NEW.workspace_id <> OLD.workspace_id
                  OR NEW.role_key <> OLD.role_key
                  OR (
                    NEW.permissions <> OLD.permissions
                    AND (
                        EXISTS (
                            SELECT 1 FROM workspace_user
                            WHERE tenant_id = OLD.tenant_id
                              AND workspace_id = OLD.workspace_id
                              AND role = OLD.role_key
                        ) OR EXISTS (
                            SELECT 1 FROM workspace_invitations
                            WHERE tenant_id = OLD.tenant_id
                              AND workspace_id = OLD.workspace_id
                              AND role = OLD.role_key
                        )
                    )
                  )
                BEGIN
                    SELECT RAISE(ABORT, 'Assigned Workspace role permissions must be versioned');
                END
            SQL);
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS workspace_roles_protect_assigned_update');
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER workspace_roles_protect_assigned_update
                BEFORE UPDATE ON workspace_roles
                FOR EACH ROW
                BEGIN
                    IF EXISTS (
                        SELECT 1 FROM workspace_user
                        WHERE tenant_id = OLD.tenant_id
                          AND workspace_id = OLD.workspace_id
                          AND role = OLD.role_key
                    ) OR EXISTS (
                        SELECT 1 FROM workspace_invitations
                        WHERE tenant_id = OLD.tenant_id
                          AND workspace_id = OLD.workspace_id
                          AND role = OLD.role_key
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Assigned Workspace roles cannot be redefined';
                    END IF;
                END
            SQL);

            DB::unprepared('DROP TRIGGER IF EXISTS workspace_roles_protect_assigned_delete');

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER workspace_roles_protect_assigned_delete
                BEFORE DELETE ON workspace_roles
                FOR EACH ROW
                BEGIN
                    IF EXISTS (
                        SELECT 1 FROM workspace_user
                        WHERE tenant_id = OLD.tenant_id
                          AND workspace_id = OLD.workspace_id
                          AND role = OLD.role_key
                    ) OR EXISTS (
                        SELECT 1 FROM workspace_invitations
                        WHERE tenant_id = OLD.tenant_id
                          AND workspace_id = OLD.workspace_id
                          AND role = OLD.role_key
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Assigned Workspace roles cannot be deleted';
                    END IF;
                END
            SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS workspace_roles_protect_assigned_update');

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER workspace_roles_protect_assigned_update
                BEFORE UPDATE ON workspace_roles
                FOR EACH ROW
                WHEN EXISTS (
                    SELECT 1 FROM workspace_user
                    WHERE tenant_id = OLD.tenant_id
                      AND workspace_id = OLD.workspace_id
                      AND role = OLD.role_key
                ) OR EXISTS (
                    SELECT 1 FROM workspace_invitations
                    WHERE tenant_id = OLD.tenant_id
                      AND workspace_id = OLD.workspace_id
                      AND role = OLD.role_key
                )
                BEGIN
                    SELECT RAISE(ABORT, 'Assigned Workspace roles cannot be redefined');
                END
            SQL);
        }
    }
};
