<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lenya_club_poster_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('template_key', 60)->unique();
            $table->string('title', 120);
            $table->string('description', 500);
            $table->string('category', 40)->default('general');
            $table->char('accent_color', 7)->default('#8B5CF6');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['is_active', 'sort_order'], 'lenya_club_poster_templates_active_index');
        });

        Schema::create('lenya_club_posters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('template_id')->nullable()->constrained('lenya_club_poster_templates')->nullOnDelete();
            $table->string('title', 120);
            $table->string('canvas_size', 20)->default('portrait');
            $table->json('design_data');
            $table->timestamps();

            $table->index(['user_id', 'created_at'], 'lenya_club_posters_user_created_index');
        });

        $now = now();
        DB::table('lenya_club_poster_templates')->insert([
            [
                'template_key' => 'product',
                'title' => 'معرفی محصول',
                'description' => 'تمرکز روی نام، ویژگی و مزیت اصلی یک محصول.',
                'category' => 'product',
                'accent_color' => '#8B5CF6',
                'is_active' => true,
                'sort_order' => 10,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'template_key' => 'campaign',
                'title' => 'کمپین تبلیغاتی',
                'description' => 'قالب برجسته برای پیشنهاد و فراخوان اقدام.',
                'category' => 'campaign',
                'accent_color' => '#EA580C',
                'is_active' => true,
                'sort_order' => 20,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'template_key' => 'announcement',
                'title' => 'اطلاع‌رسانی',
                'description' => 'اطلاعیه، خبر یا پیام مهم برای مشتریان.',
                'category' => 'announcement',
                'accent_color' => '#0F766E',
                'is_active' => true,
                'sort_order' => 30,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('lenya_club_posters');
        Schema::dropIfExists('lenya_club_poster_templates');
    }
};
