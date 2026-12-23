<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! $this->supportsRoleTriggers()) {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS tenant_user_validate_owner_insert');
        DB::unprepared('DROP TRIGGER IF EXISTS tenants_preserve_owner_identity');

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER tenant_user_validate_owner_insert
            BEFORE INSERT ON tenant_user
            FOR EACH ROW
            BEGIN
                IF NEW.role = 'owner' AND (
                    NEW.status <> 'active'
                    OR EXISTS (
                        SELECT 1 FROM tenant_user
                        WHERE tenant_id = NEW.tenant_id
                          AND role = 'owner'
                    )
                    OR NOT EXISTS (
                        SELECT 1 FROM tenants
                        WHERE id = NEW.tenant_id
                          AND (
                              created_by = NEW.user_id
                              OR personal_owner_id = NEW.user_id
                          )
                    )
                    OR NOT EXISTS (
                        SELECT 1 FROM users
                        WHERE id = NEW.user_id
                          AND disabled_at IS NULL
                    )
                ) THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Tenant ownership can only be initialized once for its enabled creator or personal owner';
                ELSEIF NEW.role NOT IN ('owner', 'member') THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Tenant membership role is invalid';
                END IF;
            END
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER tenants_preserve_owner_identity
            BEFORE UPDATE ON tenants
            FOR EACH ROW
            BEGIN
                IF NEW.created_by <> OLD.created_by
                   OR NOT (NEW.personal_owner_id <=> OLD.personal_owner_id) THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Tenant creator and personal owner identity are immutable';
                END IF;
            END
        SQL);
    }

    public function down(): void
    {
        if (! $this->supportsRoleTriggers()) {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS tenant_user_validate_owner_insert');
        DB::unprepared('DROP TRIGGER IF EXISTS tenants_preserve_owner_identity');
    }

    private function supportsRoleTriggers(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }
};
