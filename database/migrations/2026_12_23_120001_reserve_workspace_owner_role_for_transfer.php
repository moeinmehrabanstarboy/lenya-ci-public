<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private const TRIGGERS = [
        'workspace_user_validate_role_insert',
        'workspace_user_validate_role_update',
        'workspace_invitation_validate_role_insert',
        'workspace_invitation_validate_role_update',
        'workspace_user_prevent_owner_delete',
        'workspace_ownership_transfer_validate_insert',
        'workspace_ownership_transfer_validate_update',
        'workspace_ownership_transfer_prevent_delete',
        'workspaces_preserve_ownership_transfer_history',
        'tenant_user_prevent_pending_owner_recipient_suspend',
        'tenant_user_prevent_pending_owner_recipient_delete',
        'tenant_user_prevent_role_update',
    ];

    public function up(): void
    {
        // Do not let a Workspace cascade erase ownership-transfer history.
        // This FK is restricted on every supported database driver, not just
        // MySQL/MariaDB where the additional lifecycle triggers are installed.
        $this->restrictWorkspaceDeletion();

        if (! $this->supportsRoleTriggers()) {
            return;
        }

        $this->dropTriggers();
        $this->createTriggers(reserveOwner: true);
    }

    public function down(): void
    {
        if ($this->supportsRoleTriggers()) {
            // Restore the role-integrity trigger behavior from migration 120005.
            $this->dropTriggers();
            $this->createTriggers(reserveOwner: false);
        }

        $this->restoreWorkspaceCascadeDeletion();
    }

    private function restrictWorkspaceDeletion(): void
    {
        Schema::table('workspace_ownership_transfers', function (Blueprint $table): void {
            $table->dropForeign('workspace_ownership_transfers_workspace_fk');
            $table->foreign(
                ['tenant_id', 'workspace_id'],
                'workspace_ownership_transfers_workspace_fk',
            )
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->restrictOnDelete();
        });
    }

    private function restoreWorkspaceCascadeDeletion(): void
    {
        Schema::table('workspace_ownership_transfers', function (Blueprint $table): void {
            $table->dropForeign('workspace_ownership_transfers_workspace_fk');
            $table->foreign(
                ['tenant_id', 'workspace_id'],
                'workspace_ownership_transfers_workspace_fk',
            )
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->cascadeOnDelete();
        });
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

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER workspace_user_validate_role_update
                BEFORE UPDATE ON workspace_user
                FOR EACH ROW
                BEGIN
                    IF (
                        NEW.user_id <> OLD.user_id
                        OR NEW.tenant_id <> OLD.tenant_id
                        OR NEW.workspace_id <> OLD.workspace_id
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Workspace membership identity and scope are immutable';
                    ELSEIF (
                        NEW.role <> OLD.role
                        OR (OLD.role = 'owner' AND NEW.role = 'owner' AND NEW.status <> 'active')
                        OR (
                            OLD.status = 'active'
                            AND NEW.status <> 'active'
                            AND EXISTS (
                                SELECT 1 FROM workspace_ownership_transfers AS pending_recipient
                                WHERE pending_recipient.tenant_id = OLD.tenant_id
                                  AND pending_recipient.workspace_id = OLD.workspace_id
                                  AND pending_recipient.to_user_id = OLD.user_id
                                  AND pending_recipient.status = 'pending'
                                  AND pending_recipient.expires_at > CURRENT_TIMESTAMP
                            )
                        )
                    ) THEN
                        IF OLD.status = 'active'
                           AND NEW.status <> 'active'
                           AND EXISTS (
                                SELECT 1 FROM workspace_ownership_transfers AS pending_recipient
                                WHERE pending_recipient.tenant_id = OLD.tenant_id
                                  AND pending_recipient.workspace_id = OLD.workspace_id
                                  AND pending_recipient.to_user_id = OLD.user_id
                                  AND pending_recipient.status = 'pending'
                                  AND pending_recipient.expires_at > CURRENT_TIMESTAMP
                           ) THEN
                            SIGNAL SQLSTATE '45000'
                                SET MESSAGE_TEXT = 'Cancel a pending ownership transfer before deactivating its recipient';
                        ELSEIF OLD.role = 'owner'
                           AND (
                                NEW.role <> 'owner'
                                OR NEW.status <> 'active'
                                OR NEW.tenant_id <> OLD.tenant_id
                                OR NEW.workspace_id <> OLD.workspace_id
                           )
                           AND NOT EXISTS (
                                SELECT 1 FROM workspace_ownership_transfers AS ownership_request
                                WHERE ownership_request.tenant_id = OLD.tenant_id
                                  AND ownership_request.workspace_id = OLD.workspace_id
                                  AND ownership_request.from_user_id = OLD.user_id
                                  AND ownership_request.status = 'accepted'
                                  AND ownership_request.accepted_at IS NOT NULL
                                  AND ownership_request.accepted_at <= ownership_request.expires_at
                                  AND EXISTS (
                                      SELECT 1 FROM tenant_user
                                      WHERE tenant_id = ownership_request.tenant_id
                                        AND user_id = ownership_request.to_user_id
                                        AND status = 'active'
                                  )
                                  AND EXISTS (
                                      SELECT 1 FROM users
                                      WHERE id = ownership_request.to_user_id
                                        AND disabled_at IS NULL
                                  )
                           ) THEN
                            SIGNAL SQLSTATE '45000'
                                SET MESSAGE_TEXT = 'An active Workspace owner can only be demoted through an accepted ownership transfer';
                        ELSEIF NEW.role = 'owner'
                           AND (
                                OLD.role <> 'owner'
                                OR OLD.status <> 'active'
                                OR NEW.status <> 'active'
                                OR NEW.tenant_id <> OLD.tenant_id
                                OR NEW.workspace_id <> OLD.workspace_id
                           )
                           AND (
                                NOT EXISTS (
                                    SELECT 1 FROM workspace_ownership_transfers
                                    WHERE tenant_id = NEW.tenant_id
                                      AND workspace_id = NEW.workspace_id
                                      AND to_user_id = NEW.user_id
                                      AND status = 'pending'
                                      AND expires_at > CURRENT_TIMESTAMP
                                )
                                OR NOT EXISTS (
                                    SELECT 1 FROM tenant_user
                                    WHERE tenant_id = NEW.tenant_id
                                      AND user_id = NEW.user_id
                                      AND status = 'active'
                                )
                                OR NOT EXISTS (
                                    SELECT 1 FROM users
                                    WHERE id = NEW.user_id
                                      AND disabled_at IS NULL
                                )
                           ) THEN
                            SIGNAL SQLSTATE '45000'
                                SET MESSAGE_TEXT = 'Workspace ownership can only be granted to an enabled active Tenant member through a pending ownership transfer';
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
                CREATE TRIGGER workspace_user_prevent_owner_delete
                BEFORE DELETE ON workspace_user
                FOR EACH ROW
                BEGIN
                    IF (OLD.role = 'owner' AND OLD.status = 'active')
                       OR EXISTS (
                            SELECT 1 FROM workspace_ownership_transfers AS pending_recipient
                            WHERE pending_recipient.tenant_id = OLD.tenant_id
                              AND pending_recipient.workspace_id = OLD.workspace_id
                              AND pending_recipient.to_user_id = OLD.user_id
                              AND pending_recipient.status = 'pending'
                              AND pending_recipient.expires_at > CURRENT_TIMESTAMP
                       ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Active owners and pending ownership recipients must use the authorized membership lifecycle';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER workspace_ownership_transfer_validate_insert
                BEFORE INSERT ON workspace_ownership_transfers
                FOR EACH ROW
                BEGIN
                    IF NEW.status <> 'pending'
                       OR NEW.accepted_at IS NOT NULL
                       OR NEW.declined_at IS NOT NULL
                       OR NEW.cancelled_at IS NOT NULL
                       OR NEW.expired_at IS NOT NULL
                       OR NEW.from_user_id IS NULL
                       OR NEW.to_user_id IS NULL
                       OR NEW.from_user_id = NEW.to_user_id
                       OR NEW.expires_at <= CURRENT_TIMESTAMP
                       OR NOT EXISTS (
                            SELECT 1 FROM users
                            WHERE id = NEW.from_user_id
                              AND disabled_at IS NULL
                       )
                       OR NOT EXISTS (
                            SELECT 1 FROM users
                            WHERE id = NEW.to_user_id
                              AND disabled_at IS NULL
                       )
                       OR NOT EXISTS (
                            SELECT 1 FROM tenant_user
                            WHERE tenant_id = NEW.tenant_id
                              AND user_id = NEW.from_user_id
                              AND status = 'active'
                       )
                       OR NOT EXISTS (
                            SELECT 1 FROM tenant_user
                            WHERE tenant_id = NEW.tenant_id
                              AND user_id = NEW.to_user_id
                              AND status = 'active'
                       )
                       OR NOT EXISTS (
                            SELECT 1 FROM workspace_user
                            WHERE tenant_id = NEW.tenant_id
                              AND workspace_id = NEW.workspace_id
                              AND user_id = NEW.from_user_id
                              AND role = 'owner'
                              AND status = 'active'
                       )
                       OR NOT EXISTS (
                            SELECT 1 FROM workspace_user
                            WHERE tenant_id = NEW.tenant_id
                              AND workspace_id = NEW.workspace_id
                              AND user_id = NEW.to_user_id
                              AND role <> 'owner'
                              AND status = 'active'
                       )
                       OR (
                            SELECT COUNT(*) FROM workspace_user
                            WHERE tenant_id = NEW.tenant_id
                              AND workspace_id = NEW.workspace_id
                              AND role = 'owner'
                              AND status = 'active'
                       ) <> 1 THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Ownership transfers require one active owner and an enabled active Workspace recipient';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER workspace_ownership_transfer_validate_update
                BEFORE UPDATE ON workspace_ownership_transfers
                FOR EACH ROW
                BEGIN
                    IF (
                        NEW.tenant_id <> OLD.tenant_id
                        OR NEW.workspace_id <> OLD.workspace_id
                        OR NEW.expires_at <> OLD.expires_at
                        OR NEW.created_at <> OLD.created_at
                        OR (
                            OLD.from_user_id IS NOT NULL
                            AND NEW.from_user_id IS NOT NULL
                            AND NEW.from_user_id <> OLD.from_user_id
                        )
                        OR (
                            OLD.to_user_id IS NOT NULL
                            AND NEW.to_user_id IS NOT NULL
                            AND NEW.to_user_id <> OLD.to_user_id
                        )
                        OR (
                            OLD.status <> 'pending'
                            AND (
                                NOT (NEW.accepted_at <=> OLD.accepted_at)
                                OR NOT (NEW.declined_at <=> OLD.declined_at)
                                OR NOT (NEW.cancelled_at <=> OLD.cancelled_at)
                                OR NOT (NEW.expired_at <=> OLD.expired_at)
                            )
                        )
                        OR (
                            NEW.status = 'pending'
                            AND (
                                NEW.accepted_at IS NOT NULL
                                OR NEW.declined_at IS NOT NULL
                                OR NEW.cancelled_at IS NOT NULL
                                OR NEW.expired_at IS NOT NULL
                            )
                        )
                        OR (
                            NEW.status = 'accepted'
                            AND (
                                NEW.accepted_at IS NULL
                                OR NEW.declined_at IS NOT NULL
                                OR NEW.cancelled_at IS NOT NULL
                                OR NEW.expired_at IS NOT NULL
                            )
                        )
                        OR (
                            NEW.status = 'declined'
                            AND (
                                NEW.declined_at IS NULL
                                OR NEW.accepted_at IS NOT NULL
                                OR NEW.cancelled_at IS NOT NULL
                                OR NEW.expired_at IS NOT NULL
                            )
                        )
                        OR (
                            NEW.status = 'cancelled'
                            AND (
                                NEW.cancelled_at IS NULL
                                OR NEW.accepted_at IS NOT NULL
                                OR NEW.declined_at IS NOT NULL
                                OR NEW.expired_at IS NOT NULL
                            )
                        )
                        OR (
                            NEW.status = 'expired'
                            AND (
                                NEW.expired_at IS NULL
                                OR NEW.accepted_at IS NOT NULL
                                OR NEW.declined_at IS NOT NULL
                                OR NEW.cancelled_at IS NOT NULL
                            )
                        )
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Ownership transfer identity and expiry are immutable';
                    ELSEIF NEW.status <> OLD.status THEN
                        IF OLD.status <> 'pending'
                           OR NEW.status NOT IN ('accepted', 'declined', 'cancelled', 'expired')
                           OR (
                                NEW.status = 'accepted'
                                AND (
                                    NEW.accepted_at IS NULL
                                    OR NEW.accepted_at > NEW.expires_at
                                    OR NOT EXISTS (
                                        SELECT 1 FROM workspace_user AS current_owner
                                        WHERE current_owner.tenant_id = OLD.tenant_id
                                          AND current_owner.workspace_id = OLD.workspace_id
                                          AND current_owner.user_id = OLD.from_user_id
                                          AND current_owner.role = 'owner'
                                          AND current_owner.status = 'active'
                                    )
                                    OR NOT EXISTS (
                                        SELECT 1 FROM workspace_user AS new_owner
                                        WHERE new_owner.tenant_id = OLD.tenant_id
                                          AND new_owner.workspace_id = OLD.workspace_id
                                          AND new_owner.user_id = OLD.to_user_id
                                          AND new_owner.role = 'owner'
                                          AND new_owner.status = 'active'
                                    )
                                    OR (
                                        SELECT COUNT(*) FROM workspace_user
                                        WHERE tenant_id = OLD.tenant_id
                                          AND workspace_id = OLD.workspace_id
                                          AND role = 'owner'
                                          AND status = 'active'
                                    ) <> 2
                                    OR NOT EXISTS (
                                        SELECT 1 FROM tenant_user
                                        WHERE tenant_id = OLD.tenant_id
                                          AND user_id = OLD.from_user_id
                                          AND status = 'active'
                                    )
                                    OR NOT EXISTS (
                                        SELECT 1 FROM tenant_user
                                        WHERE tenant_id = OLD.tenant_id
                                          AND user_id = OLD.to_user_id
                                          AND status = 'active'
                                    )
                                    OR NOT EXISTS (
                                        SELECT 1 FROM users
                                        WHERE id = OLD.from_user_id
                                          AND disabled_at IS NULL
                                    )
                                    OR NOT EXISTS (
                                        SELECT 1 FROM users
                                        WHERE id = OLD.to_user_id
                                          AND disabled_at IS NULL
                                    )
                                )
                           )
                           OR (NEW.status = 'declined' AND NEW.declined_at IS NULL)
                           OR (NEW.status = 'cancelled' AND NEW.cancelled_at IS NULL)
                           OR (NEW.status = 'expired' AND NEW.expired_at IS NULL)
                        THEN
                            SIGNAL SQLSTATE '45000'
                                SET MESSAGE_TEXT = 'Ownership transfer state transition is invalid';
                        END IF;
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER workspace_ownership_transfer_prevent_delete
                BEFORE DELETE ON workspace_ownership_transfers
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Workspace ownership transfer history is immutable and cannot be deleted';
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER workspaces_preserve_ownership_transfer_history
                BEFORE DELETE ON workspaces
                FOR EACH ROW
                BEGIN
                    IF EXISTS (
                        SELECT 1 FROM workspace_ownership_transfers
                        WHERE tenant_id = OLD.tenant_id
                          AND workspace_id = OLD.id
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Workspace ownership transfer history must be retained before Workspace deletion';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tenant_user_prevent_role_update
                BEFORE UPDATE ON tenant_user
                FOR EACH ROW
                BEGIN
                    IF NEW.role <> OLD.role THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Tenant membership roles are immutable; Owner authority cannot be granted by direct membership updates';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tenant_user_prevent_pending_owner_recipient_suspend
                BEFORE UPDATE ON tenant_user
                FOR EACH ROW
                BEGIN
                    IF (
                        OLD.role = 'owner'
                        AND (
                            NEW.role <> OLD.role
                            OR (OLD.status = 'active' AND NEW.status <> 'active')
                        )
                    ) OR (
                        OLD.status = 'active'
                        AND NEW.status <> 'active'
                        AND EXISTS (
                            SELECT 1 FROM workspace_ownership_transfers AS pending_recipient
                            WHERE pending_recipient.tenant_id = OLD.tenant_id
                              AND pending_recipient.to_user_id = OLD.user_id
                              AND pending_recipient.status = 'pending'
                              AND pending_recipient.expires_at > CURRENT_TIMESTAMP
                        )
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Tenant owner identity is reserved; cancel pending ownership transfers before suspending a recipient';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tenant_user_prevent_pending_owner_recipient_delete
                BEFORE DELETE ON tenant_user
                FOR EACH ROW
                BEGIN
                    IF OLD.role = 'owner'
                       OR EXISTS (
                            SELECT 1 FROM workspace_user
                            WHERE tenant_id = OLD.tenant_id
                              AND user_id = OLD.user_id
                       )
                       OR EXISTS (
                            SELECT 1 FROM workspace_ownership_transfers AS pending_recipient
                            WHERE pending_recipient.tenant_id = OLD.tenant_id
                              AND pending_recipient.to_user_id = OLD.user_id
                              AND pending_recipient.status = 'pending'
                              AND pending_recipient.expires_at > CURRENT_TIMESTAMP
                       ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Tenant owners and memberships with Workspace history cannot be deleted directly';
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
