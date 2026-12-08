<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared("CREATE TRIGGER loyalty_points_ledger_block_update BEFORE UPDATE ON loyalty_points_ledger FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Loyalty points ledger is append-only'");
            DB::unprepared("CREATE TRIGGER loyalty_points_ledger_block_delete BEFORE DELETE ON loyalty_points_ledger FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Loyalty points ledger is append-only'");
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER loyalty_points_ledger_block_update BEFORE UPDATE ON loyalty_points_ledger BEGIN SELECT RAISE(ABORT, 'Loyalty points ledger is append-only'); END");
            DB::unprepared("CREATE TRIGGER loyalty_points_ledger_block_delete BEFORE DELETE ON loyalty_points_ledger BEGIN SELECT RAISE(ABORT, 'Loyalty points ledger is append-only'); END");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql' || DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS loyalty_points_ledger_block_update');
            DB::unprepared('DROP TRIGGER IF EXISTS loyalty_points_ledger_block_delete');
        }
    }
};
