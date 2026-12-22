<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** @var list<string> */
    private const TRIGGERS = [
        'workspace_user_validate_role_insert',
        'workspace_user_validate_role_update',
        'workspace_invitation_validate_role_insert',
        'workspace_invitation_validate_role_update',
    ];

    public function up(): void
    {
        if (! $this->supportsRoleTriggers()) {
            return;
        }

        $this->dropTriggers();
        $this->createTriggers();
    }

    public function down(): void
    {
        if (! $this->supportsRoleTriggers()) {
            return;
        }

        // These four triggers already existed in the original Workspace-role
        // migration. Restore them so rolling back only this migration does not
        // silently remove Tenant/Workspace role-key integrity protections.
        $this->dropTriggers();
        $this->createTriggers();
    }

    private function supportsRoleTriggers(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }

    private function dropTriggers(): void
    {
        foreach (self::TRIGGERS as $trigger) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
        }
    }

    private function createTriggers(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER workspace_user_validate_role_insert
            BEFORE INSERT ON workspace_user
            FOR EACH ROW
            BEGIN
                IF NEW.role NOT IN ('owner', 'admin', 'manager', 'member')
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

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER workspace_user_validate_role_update
            BEFORE UPDATE ON workspace_user
            FOR EACH ROW
            BEGIN
                IF (
                    NEW.role <> OLD.role
                    OR NEW.tenant_id <> OLD.tenant_id
                    OR NEW.workspace_id <> OLD.workspace_id
                ) AND NEW.role NOT IN ('owner', 'admin', 'manager', 'member')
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

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER workspace_invitation_validate_role_insert
            BEFORE INSERT ON workspace_invitations
            FOR EACH ROW
            BEGIN
                IF NEW.role NOT IN ('owner', 'admin', 'manager', 'member')
                   AND NOT EXISTS (
                        SELECT 1 FROM workspace_roles
                        WHERE tenant_id = NEW.tenant_id
                          AND workspace_id = NEW.workspace_id
                          AND role_key = NEW.role
                   ) THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Workspace invitation role must belong to the same Tenant and Workspace';
                END IF;
            END
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER workspace_invitation_validate_role_update
            BEFORE UPDATE ON workspace_invitations
            FOR EACH ROW
            BEGIN
                IF (
                    NEW.role <> OLD.role
                    OR NEW.tenant_id <> OLD.tenant_id
                    OR NEW.workspace_id <> OLD.workspace_id
                ) AND NEW.role NOT IN ('owner', 'admin', 'manager', 'member')
                   AND NOT EXISTS (
                        SELECT 1 FROM workspace_roles
                        WHERE tenant_id = NEW.tenant_id
                          AND workspace_id = NEW.workspace_id
                          AND role_key = NEW.role
                   ) THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Workspace invitation role must belong to the same Tenant and Workspace';
                END IF;
            END
        SQL);
    }
};
