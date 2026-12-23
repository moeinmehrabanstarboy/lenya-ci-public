<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! $this->supportsRoleTriggers()) {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS workspace_user_validate_role_insert');

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER workspace_user_validate_role_insert
            BEFORE INSERT ON workspace_user
            FOR EACH ROW
            BEGIN
                IF NEW.role = 'owner' AND (
                    NEW.status <> 'active'
                    OR EXISTS (
                        SELECT 1 FROM workspace_user
                        WHERE tenant_id = NEW.tenant_id
                          AND workspace_id = NEW.workspace_id
                          AND role = 'owner'
                    )
                    OR NOT EXISTS (
                        SELECT 1 FROM tenant_user
                        WHERE tenant_id = NEW.tenant_id
                          AND user_id = NEW.user_id
                          AND role = 'owner'
                          AND status = 'active'
                    )
                    OR NOT EXISTS (
                        SELECT 1 FROM users
                        WHERE id = NEW.user_id
                          AND disabled_at IS NULL
                    )
                ) THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Initial Workspace ownership requires an enabled active Tenant owner and no prior Workspace owner membership';
                ELSEIF NEW.role NOT IN ('owner', 'admin', 'manager', 'member')
                   AND NOT EXISTS (
                        SELECT 1 FROM workspace_roles
                        WHERE tenant_id = NEW.tenant_id
                          AND workspace_id = NEW.workspace_id
                          AND role_key = NEW.role
                   ) THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Workspace membership role must belong to the same Tenant and Workspace';
                END IF;
            END
        SQL);
    }

    public function down(): void
    {
        if (! $this->supportsRoleTriggers()) {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS workspace_user_validate_role_insert');

        // Restore the exact initial-owner insert rule from migration 120001.
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER workspace_user_validate_role_insert
            BEFORE INSERT ON workspace_user
            FOR EACH ROW
            BEGIN
                IF NEW.role = 'owner' AND (
                    NEW.status <> 'active'
                    OR NOT EXISTS (
                        SELECT 1 FROM tenant_user
                        WHERE tenant_id = NEW.tenant_id
                          AND user_id = NEW.user_id
                          AND role = 'owner'
                          AND status = 'active'
                    )
                    OR NOT EXISTS (
                        SELECT 1 FROM users
                        WHERE id = NEW.user_id
                          AND disabled_at IS NULL
                    )
                ) THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Workspace ownership can only be initialized for an active Tenant owner';
                ELSEIF NEW.role NOT IN ('owner', 'admin', 'manager', 'member')
                   AND NOT EXISTS (
                        SELECT 1 FROM workspace_roles
                        WHERE tenant_id = NEW.tenant_id
                          AND workspace_id = NEW.workspace_id
                          AND role_key = NEW.role
                   ) THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Workspace membership role must belong to the same Tenant and Workspace';
                END IF;
            END
        SQL);
    }

    private function supportsRoleTriggers(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }
};
