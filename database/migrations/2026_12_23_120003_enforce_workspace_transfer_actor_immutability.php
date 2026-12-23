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

        DB::unprepared('DROP TRIGGER IF EXISTS workspace_ownership_transfer_preserve_actor_identity');

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER workspace_ownership_transfer_preserve_actor_identity
            BEFORE UPDATE ON workspace_ownership_transfers
            FOR EACH ROW
            BEGIN
                IF NOT (NEW.from_user_id <=> OLD.from_user_id)
                   OR NOT (NEW.to_user_id <=> OLD.to_user_id) THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Workspace ownership transfer sender and recipient identity cannot be changed directly';
                END IF;
            END
        SQL);
    }

    public function down(): void
    {
        if (! $this->supportsRoleTriggers()) {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS workspace_ownership_transfer_preserve_actor_identity');
    }

    private function supportsRoleTriggers(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }
};
