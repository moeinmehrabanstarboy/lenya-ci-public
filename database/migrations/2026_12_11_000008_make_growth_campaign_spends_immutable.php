<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared("CREATE TRIGGER growth_campaign_spends_no_update BEFORE UPDATE ON growth_campaign_spends FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Growth campaign spend entries are immutable'");
            DB::unprepared("CREATE TRIGGER growth_campaign_spends_no_delete BEFORE DELETE ON growth_campaign_spends FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Growth campaign spend entries are immutable'");
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER growth_campaign_spends_no_update BEFORE UPDATE ON growth_campaign_spends BEGIN SELECT RAISE(ABORT, 'Growth campaign spend entries are immutable'); END");
            DB::unprepared("CREATE TRIGGER growth_campaign_spends_no_delete BEFORE DELETE ON growth_campaign_spends BEGIN SELECT RAISE(ABORT, 'Growth campaign spend entries are immutable'); END");
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'sqlite'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS growth_campaign_spends_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS growth_campaign_spends_no_delete');
        }
    }
};
