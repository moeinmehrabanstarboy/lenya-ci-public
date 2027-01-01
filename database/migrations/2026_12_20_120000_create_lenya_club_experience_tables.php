<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_missions', function (Blueprint $table): void {
            if (!Schema::hasColumn('platform_missions', 'xp_reward')) {
                $table->unsignedInteger('xp_reward')->default(0);
            }
        });
        Schema::create('lenya_club_levels', function (Blueprint $table): void {
            $table->id();
            $table->string('level_key', 80)->unique();
            $table->string('title', 120);
            $table->unsignedBigInteger('min_xp')->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['is_active', 'min_xp']);
        });
        Schema::create('lenya_club_xp_ledger', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->bigInteger('xp_delta');
            $table->string('operation_key', 190);
            $table->string('source_type', 80);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('description', 255);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'operation_key'], 'lenya_club_xp_user_operation_unique');
            $table->index(['user_id', 'created_at'], 'lenya_club_xp_user_created_index');
            $table->index(['source_type', 'source_id'], 'lenya_club_xp_source_index');
        });
        Schema::create('lenya_club_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('setting_key', 100)->unique();
            $table->text('setting_value');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $now = now();
        DB::table('lenya_club_levels')->insert([
            ['level_key' => 'sprout', 'title' => 'جوانه', 'min_xp' => 0, 'sort_order' => 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['level_key' => 'explorer', 'title' => 'کاوشگر', 'min_xp' => 100, 'sort_order' => 2, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['level_key' => 'builder', 'title' => 'سازنده', 'min_xp' => 300, 'sort_order' => 3, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['level_key' => 'entrepreneur', 'title' => 'کارآفرین', 'min_xp' => 700, 'sort_order' => 4, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['level_key' => 'lenya_master', 'title' => 'استاد لنیا', 'min_xp' => 1400, 'sort_order' => 5, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
        DB::table('lenya_club_settings')->insert([
            ['setting_key' => 'enabled', 'setting_value' => 'true', 'created_at' => $now, 'updated_at' => $now],
            ['setting_key' => 'daily_xp_cap', 'setting_value' => '500', 'created_at' => $now, 'updated_at' => $now],
            ['setting_key' => 'weekly_xp_cap', 'setting_value' => '2000', 'created_at' => $now, 'updated_at' => $now],
        ]);
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared("CREATE TRIGGER lenya_club_xp_ledger_block_update BEFORE UPDATE ON lenya_club_xp_ledger FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Lenya Club XP ledger is append-only'");
            DB::unprepared("CREATE TRIGGER lenya_club_xp_ledger_block_delete BEFORE DELETE ON lenya_club_xp_ledger FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Lenya Club XP ledger is append-only'");
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER lenya_club_xp_ledger_block_update BEFORE UPDATE ON lenya_club_xp_ledger BEGIN SELECT RAISE(ABORT, 'Lenya Club XP ledger is append-only'); END");
            DB::unprepared("CREATE TRIGGER lenya_club_xp_ledger_block_delete BEFORE DELETE ON lenya_club_xp_ledger BEGIN SELECT RAISE(ABORT, 'Lenya Club XP ledger is append-only'); END");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql' || DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS lenya_club_xp_ledger_block_update');
            DB::unprepared('DROP TRIGGER IF EXISTS lenya_club_xp_ledger_block_delete');
        }

        Schema::dropIfExists('lenya_club_settings');
        Schema::dropIfExists('lenya_club_xp_ledger');
        Schema::dropIfExists('lenya_club_levels');
        Schema::table('platform_missions', function (Blueprint $table): void {
            if (Schema::hasColumn('platform_missions', 'xp_reward')) {
                $table->dropColumn('xp_reward');
            }
        });
    }
};
