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
        $this->createTriggers(reserveOwner: true);
    }

    public function down(): void
    {
        if (! $this->supportsRoleTriggers()) {
            return;
        }

        // Restore the role-integrity trigger behavior from migration 120005.
        $this->dropTriggers();
        $this->createTriggers(reserveOwner: false);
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

    private function createTriggers(bool $reserveOwner): void
    {
        if ($reserveOwner) {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER workspace_user_validate_role_insert
                BEFORE INSERT ON workspace_user
                FOR EACH ROW
                BEGIN
                    IF NEW.role = 'owner' AND NOT EXISTS (
                        SELECT 1 FROM tenant_user
                        WHERE tenant_id = NEW.tenant_id
                          AND user_id = NEW.user_id
                          AND role = 'owner'
                          AND status = 'active'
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

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER workspace_user_validate_role_update
                BEFORE UPDATE ON workspace_user
                FOR EACH ROW
                BEGIN
                    IF (
                        NEW.role <> OLD.role
                        OR NEW.tenant_id <> OLD.tenant_id
                        OR NEW.workspace_id <> OLD.workspace_id
                    ) THEN
                        IF NEW.role = 'owner'
                           AND (
                                OLD.role <> 'owner'
                                OR NEW.tenant_id <> OLD.tenant_id
                                OR NEW.workspace_id <> OLD.workspace_id
                           )
                           AND NOT EXISTS (
                                SELECT 1 FROM workspace_ownership_transfers
                                WHERE tenant_id = NEW.tenant_id
                                  AND workspace_id = NEW.workspace_id
                                  AND to_user_id = NEW.user_id
                                  AND status = 'pending'
                                  AND expires_at > CURRENT_TIMESTAMP
                           ) THEN
                            SIGNAL SQLSTATE '45000'
                                SET MESSAGE_TEXT = 'Workspace ownership can only be granted through a pending ownership transfer';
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
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER workspace_invitation_validate_role_insert
                BEFORE INSERT ON workspace_invitations
                FOR EACH ROW
                BEGIN
                    IF NEW.role = 'owner'
                       OR (
                            NEW.role NOT IN ('admin', 'manager', 'member')
                            AND NOT EXISTS (
                                SELECT 1 FROM workspace_roles
                                WHERE tenant_id = NEW.tenant_id
                                  AND workspace_id = NEW.workspace_id
                                  AND role_key = NEW.role
                            )
                       ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Workspace invitations cannot grant ownership and must use a valid scoped role';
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
                    ) AND (
                        NEW.role = 'owner'
                        OR (
                            NEW.role NOT IN ('admin', 'manager', 'member')
                            AND NOT EXISTS (
                                SELECT 1 FROM workspace_roles
                                WHERE tenant_id = NEW.tenant_id
                                  AND workspace_id = NEW.workspace_id
                                  AND role_key = NEW.role
                            )
                        )
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Workspace invitations cannot grant ownership and must use a valid scoped role';
                    END IF;
                END
            SQL);

            return;
        }

        // Legacy trigger definitions retained for a safe rollback.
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
