<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_roles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('role_key', 64)->unique();
            $table->string('name', 100);
            $table->json('permissions');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'workspace_id', 'name'], 'workspace_roles_scope_name_unique');
            $table->index(['tenant_id', 'workspace_id']);

            $table->foreign(['tenant_id', 'workspace_id'], 'workspace_roles_workspace_fk')
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->cascadeOnDelete();
        });

        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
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
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER workspace_user_validate_role_insert
                BEFORE INSERT ON workspace_user
                FOR EACH ROW
                WHEN NEW.role NOT IN ('owner', 'admin', 'manager', 'member')
                  AND NOT EXISTS (
                        SELECT 1 FROM workspace_roles
                        WHERE tenant_id = NEW.tenant_id
                          AND workspace_id = NEW.workspace_id
                          AND role_key = NEW.role
                  )
                BEGIN
                    SELECT RAISE(ABORT, 'Workspace membership role must belong to the same Tenant and Workspace');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER workspace_user_validate_role_update
                BEFORE UPDATE ON workspace_user
                FOR EACH ROW
                WHEN (
                    NEW.role <> OLD.role
                    OR NEW.tenant_id <> OLD.tenant_id
                    OR NEW.workspace_id <> OLD.workspace_id
                ) AND NEW.role NOT IN ('owner', 'admin', 'manager', 'member')
                  AND NOT EXISTS (
                        SELECT 1 FROM workspace_roles
                        WHERE tenant_id = NEW.tenant_id
                          AND workspace_id = NEW.workspace_id
                          AND role_key = NEW.role
                  )
                BEGIN
                    SELECT RAISE(ABORT, 'Workspace membership role must belong to the same Tenant and Workspace');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER workspace_invitation_validate_role_insert
                BEFORE INSERT ON workspace_invitations
                FOR EACH ROW
                WHEN NEW.role NOT IN ('owner', 'admin', 'manager', 'member')
                  AND NOT EXISTS (
                        SELECT 1 FROM workspace_roles
                        WHERE tenant_id = NEW.tenant_id
                          AND workspace_id = NEW.workspace_id
                          AND role_key = NEW.role
                  )
                BEGIN
                    SELECT RAISE(ABORT, 'Workspace invitation role must belong to the same Tenant and Workspace');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER workspace_invitation_validate_role_update
                BEFORE UPDATE ON workspace_invitations
                FOR EACH ROW
                WHEN (
                    NEW.role <> OLD.role
                    OR NEW.tenant_id <> OLD.tenant_id
                    OR NEW.workspace_id <> OLD.workspace_id
                ) AND NEW.role NOT IN ('owner', 'admin', 'manager', 'member')
                  AND NOT EXISTS (
                        SELECT 1 FROM workspace_roles
                        WHERE tenant_id = NEW.tenant_id
                          AND workspace_id = NEW.workspace_id
                          AND role_key = NEW.role
                  )
                BEGIN
                    SELECT RAISE(ABORT, 'Workspace invitation role must belong to the same Tenant and Workspace');
                END
            SQL);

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

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER workspace_roles_protect_assigned_delete
                BEFORE DELETE ON workspace_roles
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
                    SELECT RAISE(ABORT, 'Assigned Workspace roles cannot be deleted');
                END
            SQL);
        }
    }

    public function down(): void
    {
        foreach ([
            'workspace_user_validate_role_insert',
            'workspace_user_validate_role_update',
            'workspace_invitation_validate_role_insert',
            'workspace_invitation_validate_role_update',
            'workspace_roles_protect_assigned_update',
            'workspace_roles_protect_assigned_delete',
        ] as $trigger) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
        }

        Schema::dropIfExists('workspace_roles');
    }
};
