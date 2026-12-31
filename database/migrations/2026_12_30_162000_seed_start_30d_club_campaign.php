<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CAMPAIGN = 'start-30d-route-v1';

    private const MISSIONS = [
        ['email', 'تأیید ایمیل', 'ایمیل حساب را از پیوند رسمی تأیید کن.', 'auth.email_verified', 100, false, 10],
        ['profile', 'تکمیل پروفایل', 'اطلاعات پایه پروفایل حساب را کامل و ذخیره کن.', 'user.profile_completed', 100, false, 20],
        ['guide', 'راهنمای تعاملی باشگاه', 'راهنمای تعاملی را بخوان و به پرسش‌های آموزشی آن پاسخ بده.', 'club.learning_guide.completed', 100, false, 30],
        ['financial', 'هوش مالی', 'یک سناریوی بازی هوش مالی را با پاسخ صحیح به پایان برسان.', 'club.game.financial_succeeded', 150, false, 40],
        ['inventory', 'مدیریت انبار', 'یک سناریوی بازی مدیریت انبار را با پاسخ صحیح به پایان برسان.', 'club.game.inventory_succeeded', 150, false, 50],
        ['business-profile', 'انتخاب نوع کسب‌وکار', 'در صورت دسترسی به ساخت فضای کسب‌وکار، نوع فعالیت را انتخاب و ذخیره کن.', 'club.business_profile.saved', 100, true, 60],
        ['qr', 'ساخت QR', 'یک کد QR معتبر بساز و ذخیره کن.', 'club.qr.saved', 100, false, 70],
        ['poster', 'ذخیره پوستر', 'یک پوستر را در استودیوی باشگاه بساز و ذخیره کن.', 'club.poster.saved', 100, false, 80],
        ['module', 'اولین فعالیت واقعی در یک ماژول', 'در صورت دسترسی، یک عملیات واقعی و موفق در یکی از ماژول‌های مجاز انجام بده.', 'club.first_module_activity', 100, true, 90],
        ['three-days', 'فعالیت معنادار در سه روز متفاوت', 'در سه روز جداگانه یک فعالیت واقعی در باشگاه یا محصول انجام بده؛ ورود روزانه لازم نیست.', 'club.meaningful_activity', 150, true, 100],
        ['feedback', 'ثبت بازخورد', 'بازخورد ساختاریافته خود را ثبت کن.', 'club.feedback.submitted', 50, true, 110],
        ['extra-scenario', 'سناریوی آموزشی اضافه', 'یک سناریوی دیگر از بازی‌های آموزشی را با پاسخ صحیح به پایان برسان.', 'club.game.succeeded', 100, true, 120],
    ];

    public function up(): void
    {
        if (! Schema::hasColumn('platform_missions', 'xp_reward')) {
            Schema::table('platform_missions', function (Blueprint $table): void {
                $table->unsignedInteger('xp_reward')->default(0);
            });
        }

        if (! Schema::hasTable('lenya_club_learning_guide_completions')) {
            Schema::create('lenya_club_learning_guide_completions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained()->restrictOnDelete();
                $table->string('guide_version', 32);
                $table->unsignedTinyInteger('correct_answers');
                $table->timestamp('completed_at');
                $table->timestamps();

                $table->unique(['user_id', 'guide_version'], 'club_learning_guide_user_version_unique');
                $table->index(['guide_version', 'completed_at'], 'club_learning_guide_version_completed_idx');
            });
        }

        $plan = DB::table('plans')
            ->where('code', 'start')
            ->where('is_active', true)
            ->first(['id']);

        if ($plan === null || ! DB::table('plan_entitlements')->where('plan_id', $plan->id)->exists()) {
            throw new RuntimeException('The active Start plan and its entitlements are required before seeding the Club campaign.');
        }

        $now = now();

        foreach (self::MISSIONS as [$suffix, $title, $description, $eventKey, $points, $optional, $order]) {
            DB::table('platform_missions')->insertOrIgnore([
                'code' => 'start-30d-'.$suffix,
                'title' => $title,
                'description' => $description,
                'category' => 'club',
                'mission_type' => 'event',
                'verification_method' => 'automatic',
                'event_key' => $eventKey,
                'points_reward' => $points,
                'xp_reward' => 0,
                'recurrence' => 'once',
                'cooldown_hours' => 0,
                'max_completions' => null,
                'per_user_limit' => 1,
                'target_user_ids' => null,
                'requirements' => json_encode([
                    'campaign' => self::CAMPAIGN,
                    'required_points' => 1000,
                    'maximum_points' => 1300,
                    'optional' => $optional,
                    'sort_order' => $order,
                    'instructions' => $description,
                    'access_policy' => $optional ? 'may_be_skipped_when_unavailable' : 'available_to_all_accounts',
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'points_expire_days' => null,
                'evidence_required' => false,
                'evidence_retention_days' => 30,
                'starts_at' => null,
                'ends_at' => null,
                'status' => 'active',
                'published_at' => $now,
                'created_by' => null,
                'updated_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('platform_rewards')->insertOrIgnore([
            'code' => self::CAMPAIGN,
            'title' => '۳۰ روز پلن Start',
            'description' => 'جایزه اصلی مسیر ۳۰ روزه Lenya Club؛ فعال‌سازی فقط با اقدام صریح کاربر و روی فضای شخصی.',
            'reward_type' => 'temporary_plan',
            'target_plan_id' => $plan->id,
            'points_cost' => 1000,
            'duration_days' => 30,
            'max_total_redemptions' => null,
            'max_per_user' => 1,
            'starts_at' => null,
            'ends_at' => null,
            'entitlement_restrictions' => null,
            'status' => 'active',
            'created_by' => null,
            'updated_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        $codes = array_map(
            static fn (array $mission): string => 'start-30d-'.$mission[0],
            self::MISSIONS,
        );

        if (DB::table('platform_missions')->whereIn('code', $codes)->exists()) {
            $missionIds = DB::table('platform_missions')->whereIn('code', $codes)->pluck('id');
            if (DB::table('user_mission_progress')->whereIn('platform_mission_id', $missionIds)->exists()) {
                throw new RuntimeException('Cannot roll back the Start Club campaign after users have made progress.');
            }
        }

        $rewardId = DB::table('platform_rewards')->where('code', self::CAMPAIGN)->value('id');
        if ($rewardId !== null && DB::table('reward_redemptions')->where('platform_reward_id', $rewardId)->exists()) {
            throw new RuntimeException('Cannot roll back the Start Club reward after a user has redeemed it.');
        }

        if (DB::table('subscription_reward_grants')->exists() && $rewardId !== null) {
            $hasGrant = DB::table('subscription_reward_grants')
                ->whereIn('source_redemption_id', DB::table('reward_redemptions')
                    ->where('platform_reward_id', $rewardId)
                    ->select('id'))
                ->exists();
            if ($hasGrant) {
                throw new RuntimeException('Cannot roll back the Start Club reward while subscription grants remain.');
            }
        }

        DB::table('platform_missions')->whereIn('code', $codes)->delete();
        DB::table('platform_rewards')->where('code', self::CAMPAIGN)->delete();

        if (Schema::hasTable('lenya_club_learning_guide_completions')
            && DB::table('lenya_club_learning_guide_completions')->exists()) {
            throw new RuntimeException('Cannot remove the learning guide completion history during rollback.');
        }

        Schema::dropIfExists('lenya_club_learning_guide_completions');

        // xp_reward is retained because it is now a supported platform mission
        // domain field and other mission configurations may depend on it.
    }
};
