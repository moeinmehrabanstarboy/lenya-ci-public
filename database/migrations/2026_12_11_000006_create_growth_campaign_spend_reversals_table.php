<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('growth_campaign_spend_reversals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_spend_id')
                ->constrained('growth_campaign_spends')
                ->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('reason', 500);
            $table->string('reference', 160)->nullable();
            $table->uuid('idempotency_key')->unique();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['campaign_spend_id', 'created_at'], 'growth_spend_reversals_spend_created_idx');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::unprepared("CREATE TRIGGER growth_campaign_spend_reversals_no_update BEFORE UPDATE ON growth_campaign_spend_reversals FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Growth campaign spend reversals are immutable'");
            DB::unprepared("CREATE TRIGGER growth_campaign_spend_reversals_no_delete BEFORE DELETE ON growth_campaign_spend_reversals FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Growth campaign spend reversals are immutable'");
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER growth_campaign_spend_reversals_no_update BEFORE UPDATE ON growth_campaign_spend_reversals BEGIN SELECT RAISE(ABORT, 'Growth campaign spend reversals are immutable'); END");
            DB::unprepared("CREATE TRIGGER growth_campaign_spend_reversals_no_delete BEFORE DELETE ON growth_campaign_spend_reversals BEGIN SELECT RAISE(ABORT, 'Growth campaign spend reversals are immutable'); END");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS growth_campaign_spend_reversals_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS growth_campaign_spend_reversals_no_delete');
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS growth_campaign_spend_reversals_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS growth_campaign_spend_reversals_no_delete');
        }

        Schema::dropIfExists('growth_campaign_spend_reversals');
    }
};
