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

        DB::unprepared('DROP TRIGGER IF EXISTS tenants_preserve_owner_identity');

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

        DB::unprepared('DROP TRIGGER IF EXISTS tenants_preserve_owner_identity');
    }

    private function supportsRoleTriggers(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }
};
