<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('growth_conversions', function (Blueprint $table): void {
            $table->uuid('idempotency_key')->nullable();
            $table->unique('idempotency_key', 'growth_conversions_idempotency_unique');
            $table->string('reference', 160)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->restrictOnDelete();
        });

        Schema::create('growth_conversion_reversals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('growth_conversion_id')->constrained('growth_conversions')->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('reason', 500);
            $table->string('reference', 160)->nullable();
            $table->uuid('idempotency_key')->unique();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['growth_conversion_id', 'created_at'], 'growth_conversion_reversals_conversion_created_idx');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::unprepared("CREATE TRIGGER growth_conversions_no_update BEFORE UPDATE ON growth_conversions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Growth conversion entries are immutable'");
            DB::unprepared("CREATE TRIGGER growth_conversions_no_delete BEFORE DELETE ON growth_conversions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Growth conversion entries are immutable'");
            DB::unprepared("CREATE TRIGGER growth_conversion_reversals_no_update BEFORE UPDATE ON growth_conversion_reversals FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Growth conversion reversals are immutable'");
            DB::unprepared("CREATE TRIGGER growth_conversion_reversals_no_delete BEFORE DELETE ON growth_conversion_reversals FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Growth conversion reversals are immutable'");
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER growth_conversions_no_update BEFORE UPDATE ON growth_conversions BEGIN SELECT RAISE(ABORT, 'Growth conversion entries are immutable'); END");
            DB::unprepared("CREATE TRIGGER growth_conversions_no_delete BEFORE DELETE ON growth_conversions BEGIN SELECT RAISE(ABORT, 'Growth conversion entries are immutable'); END");
            DB::unprepared("CREATE TRIGGER growth_conversion_reversals_no_update BEFORE UPDATE ON growth_conversion_reversals BEGIN SELECT RAISE(ABORT, 'Growth conversion reversals are immutable'); END");
            DB::unprepared("CREATE TRIGGER growth_conversion_reversals_no_delete BEFORE DELETE ON growth_conversion_reversals BEGIN SELECT RAISE(ABORT, 'Growth conversion reversals are immutable'); END");
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'sqlite'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS growth_conversions_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS growth_conversions_no_delete');
            DB::unprepared('DROP TRIGGER IF EXISTS growth_conversion_reversals_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS growth_conversion_reversals_no_delete');
        }

        Schema::dropIfExists('growth_conversion_reversals');

        Schema::table('growth_conversions', function (Blueprint $table): void {
            $table->dropForeign(['recorded_by']);
            $table->dropUnique('growth_conversions_idempotency_unique');
            $table->dropColumn(['idempotency_key', 'reference', 'recorded_by']);
        });
    }
};
