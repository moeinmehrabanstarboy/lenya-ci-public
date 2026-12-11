<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared("CREATE TRIGGER subscription_events_block_update BEFORE UPDATE ON subscription_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Subscription history is append-only'");
            DB::unprepared("CREATE TRIGGER subscription_events_block_delete BEFORE DELETE ON subscription_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Subscription history is append-only'");
            DB::unprepared("CREATE TRIGGER subscriptions_block_delete_with_history BEFORE DELETE ON subscriptions FOR EACH ROW BEGIN IF EXISTS (SELECT 1 FROM subscription_events WHERE tenant_id = OLD.tenant_id AND subscription_id = OLD.id) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Subscriptions with history cannot be deleted'; END IF; END");
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER subscription_events_block_update BEFORE UPDATE ON subscription_events BEGIN SELECT RAISE(ABORT, 'Subscription history is append-only'); END");
            DB::unprepared("CREATE TRIGGER subscription_events_block_delete BEFORE DELETE ON subscription_events BEGIN SELECT RAISE(ABORT, 'Subscription history is append-only'); END");
            DB::unprepared("CREATE TRIGGER subscriptions_block_delete_with_history BEFORE DELETE ON subscriptions WHEN EXISTS (SELECT 1 FROM subscription_events WHERE tenant_id = OLD.tenant_id AND subscription_id = OLD.id) BEGIN SELECT RAISE(ABORT, 'Subscriptions with history cannot be deleted'); END");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql' || DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS subscription_events_block_update');
            DB::unprepared('DROP TRIGGER IF EXISTS subscription_events_block_delete');
            DB::unprepared('DROP TRIGGER IF EXISTS subscriptions_block_delete_with_history');
        }
    }
};
