<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER fixed_asset_events_no_update
BEFORE UPDATE ON fixed_asset_events
BEGIN
    SELECT RAISE(ABORT, 'fixed asset event history is immutable');
END;
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER fixed_asset_events_no_delete
BEFORE DELETE ON fixed_asset_events
BEGIN
    SELECT RAISE(ABORT, 'fixed asset event history is immutable');
END;
SQL);
        } elseif (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER fixed_asset_events_no_update
BEFORE UPDATE ON fixed_asset_events
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fixed asset event history is immutable'
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER fixed_asset_events_no_delete
BEFORE DELETE ON fixed_asset_events
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fixed asset event history is immutable'
SQL);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('fixed_asset_events') && DB::table('fixed_asset_events')->exists()) {
            throw new RuntimeException(
                'Fixed asset event history is immutable audit evidence; retain/export it before rollback.',
            );
        }

        if (DB::getDriverName() === 'sqlite' || DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS fixed_asset_events_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS fixed_asset_events_no_delete');
        }
    }
};
