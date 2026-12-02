<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        if (! in_array($driver, ['mysql', 'sqlite'], true)) {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS subscriptions_protect_tenant_update');

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER subscriptions_protect_tenant_update
                BEFORE UPDATE ON subscriptions
                FOR EACH ROW
                BEGIN
                    IF OLD.tenant_id <> NEW.tenant_id THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Subscription ownership cannot be transferred between tenants';
                    END IF;
                END
            SQL);

            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER subscriptions_protect_tenant_update
            BEFORE UPDATE ON subscriptions
            FOR EACH ROW
            WHEN OLD.tenant_id IS NOT NEW.tenant_id
            BEGIN
                SELECT RAISE(ABORT, 'Subscription ownership cannot be transferred between tenants');
            END
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS subscriptions_protect_tenant_update');
    }
};
