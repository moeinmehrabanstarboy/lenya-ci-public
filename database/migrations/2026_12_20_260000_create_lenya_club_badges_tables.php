<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lenya_club_badges', function (Blueprint $table): void {
            $table->id();
            $table->string('badge_key', 80)->unique();
            $table->string('title', 120);
            $table->string('description', 500);
            $table->string('icon', 60)->default('award');
            $table->json('criteria');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['is_active', 'sort_order'], 'lenya_club_badges_active_index');
        });

        Schema::create('lenya_club_user_badges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('badge_id')->constrained('lenya_club_badges')->restrictOnDelete();
            $table->timestamp('earned_at');
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'badge_id'], 'lenya_club_user_badge_unique');
            $table->index(['user_id', 'earned_at'], 'lenya_club_user_badges_earned_index');
        });

        $now = now();
        DB::table('lenya_club_badges')->insert([
            ['badge_key' => 'first-step', 'title' => 'اولین قدم', 'description' => 'اولین مأموریت معتبر خود را تکمیل کردی.', 'icon' => 'footprints', 'criteria' => json_encode(['completed_missions' => 1], JSON_THROW_ON_ERROR), 'sort_order' => 10, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['badge_key' => 'mission-builder', 'title' => 'سازنده مسیر', 'description' => 'پنج مأموریت معتبر را به پایان رساندی.', 'icon' => 'target', 'criteria' => json_encode(['completed_missions' => 5], JSON_THROW_ON_ERROR), 'sort_order' => 20, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['badge_key' => 'inventory-apprentice', 'title' => 'شاگرد انبار', 'description' => 'اولین تصمیم درست را در چالش انبار ثبت کردی.', 'icon' => 'boxes', 'criteria' => json_encode(['inventory_correct' => 1], JSON_THROW_ON_ERROR), 'sort_order' => 30, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['badge_key' => 'finance-minded', 'title' => 'ذهن مالی', 'description' => 'اولین مسئله هوش مالی را درست حل کردی.', 'icon' => 'calculator', 'criteria' => json_encode(['financial_correct' => 1], JSON_THROW_ON_ERROR), 'sort_order' => 40, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['badge_key' => 'game-enthusiast', 'title' => 'اهل تجربه', 'description' => 'پنج سناریوی آموزشی را با پاسخ درست پشت سر گذاشتی.', 'icon' => 'gamepad-2', 'criteria' => json_encode(['correct_games' => 5], JSON_THROW_ON_ERROR), 'sort_order' => 50, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['badge_key' => 'rising-star', 'title' => 'ستاره رو به رشد', 'description' => 'به ۳۰۰ امتیاز تجربه رسیدی.', 'icon' => 'star', 'criteria' => json_encode(['min_xp' => 300], JSON_THROW_ON_ERROR), 'sort_order' => 60, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['badge_key' => 'club-master', 'title' => 'استاد باشگاه', 'description' => 'به ۱۴۰۰ امتیاز تجربه رسیدی.', 'icon' => 'crown', 'criteria' => json_encode(['min_xp' => 1400], JSON_THROW_ON_ERROR), 'sort_order' => 70, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('lenya_club_user_badges');
        Schema::dropIfExists('lenya_club_badges');
    }
};
