<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 80);
            $table->string('tagline', 160);
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('level')->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('plan_entitlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->string('feature_key', 80);
            $table->json('value');
            $table->timestamps();

            $table->unique(
                ['plan_id', 'feature_key'],
                'plan_entitlements_plan_feature_unique'
            );
            $table->index('feature_key');
        });

        $timestamp = now();

        DB::table('plans')->insert([
            [
                'code' => 'personal',
                'name' => 'شخصی',
                'tagline' => 'شروعی ساده برای نظم مالی',
                'description' => 'برای مدیریت امور مالی شخصی، بدون پیچیدگی ابزارهای کسب‌وکار.',
                'level' => 1,
                'is_active' => true,
                'sort_order' => 1,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'code' => 'business',
                'name' => 'کسب‌وکار',
                'tagline' => 'امور شخصی و یک کسب‌وکار، کنار هم',
                'description' => 'برای کسانی که علاوه بر امور شخصی، یک کسب‌وکار را هم مدیریت می‌کنند.',
                'level' => 2,
                'is_active' => true,
                'sort_order' => 2,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'code' => 'growth',
                'name' => 'توسعه',
                'tagline' => 'برای مدیریت چند کسب‌وکار و رشد فعالیت‌ها',
                'description' => 'برای مدیریت چند کسب‌وکار در یک فضای حساب و توسعه مرحله‌به‌مرحله فعالیت‌ها.',
                'level' => 3,
                'is_active' => true,
                'sort_order' => 3,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
        ]);

        $planIds = DB::table('plans')->pluck('id', 'code');
        $entitlements = [
            'personal' => [
                'personal_finance' => ['enabled' => true],
                'business_workspaces' => ['limit' => 0],
            ],
            'business' => [
                'personal_finance' => ['enabled' => true],
                'business_workspaces' => ['limit' => 1],
            ],
            'growth' => [
                'personal_finance' => ['enabled' => true],
                'business_workspaces' => ['mode' => 'multi'],
            ],
        ];

        $rows = [];

        foreach ($entitlements as $planCode => $features) {
            foreach ($features as $featureKey => $value) {
                $rows[] = [
                    'plan_id' => $planIds[$planCode],
                    'feature_key' => $featureKey,
                    'value' => json_encode(
                        $value,
                        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
                    ),
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];
            }
        }

        DB::table('plan_entitlements')->insert($rows);
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_entitlements');
        Schema::dropIfExists('plans');
    }
};
