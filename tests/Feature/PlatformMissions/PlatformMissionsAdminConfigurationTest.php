<?php

namespace Tests\Feature\PlatformMissions;

use App\Models\Plan;
use App\Models\PlatformMission;
use App\Models\PlatformReward;
use App\Models\User;
use App\Models\UserMissionProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformMissionsAdminConfigurationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_a_reward_for_any_active_plan_with_entitlements(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);
        $plan = $this->plan('professional-'.str()->random(8), 'Professional', 30);

        $this->actingAs($admin)->post('/admin/growth/rewards', [
            'title' => 'دسترسی حرفه‌ای',
            'description' => 'امکانات حرفه‌ای برای مدت محدود',
            'target_plan_id' => $plan->getKey(),
            'points_cost' => 1200,
            'duration_days' => 14,
            'max_total_redemptions' => 100,
            'max_per_user' => 1,
            'status' => 'draft',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('platform_rewards', [
            'title' => 'دسترسی حرفه‌ای',
            'target_plan_id' => $plan->getKey(),
            'status' => 'draft',
        ]);
    }

    public function test_admin_can_change_an_existing_reward_to_a_non_business_plan(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);
        $businessPlan = $this->plan('business-test-'.str()->random(8), 'Business test', 20);
        $professionalPlan = $this->plan('professional-'.str()->random(8), 'Professional', 30);
        $reward = PlatformReward::query()->create([
            'code' => 'editable-reward-'.str()->random(8),
            'title' => 'پاداش قابل ویرایش',
            'reward_type' => 'temporary_plan',
            'target_plan_id' => $businessPlan->getKey(),
            'points_cost' => 1000,
            'duration_days' => 30,
            'max_per_user' => 1,
            'status' => 'draft',
        ]);

        $this->actingAs($admin)->patch('/admin/growth/rewards/'.$reward->getKey(), [
            'title' => 'پاداش حرفه‌ای',
            'description' => 'تغییر پلن هدف به حرفه‌ای',
            'target_plan_id' => $professionalPlan->getKey(),
            'points_cost' => 1500,
            'duration_days' => 14,
            'max_total_redemptions' => 50,
            'max_per_user' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('platform_rewards', [
            'id' => $reward->getKey(),
            'target_plan_id' => $professionalPlan->getKey(),
            'title' => 'پاداش حرفه‌ای',
        ]);
    }

    public function test_admin_can_create_and_update_scheduled_reward_limits(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);
        $plan = $this->plan('scheduled-'.str()->random(8), 'Scheduled', 35);

        $this->actingAs($admin)->post('/admin/growth/rewards', [
            'title' => 'پاداش کمپینی زمان‌دار',
            'target_plan_id' => $plan->getKey(),
            'points_cost' => 1800,
            'duration_days' => 21,
            'max_total_redemptions' => 75,
            'max_per_user' => 1,
            'starts_at' => '2026-12-20 09:00:00',
            'ends_at' => '2027-01-20 18:00:00',
            'status' => 'draft',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $reward = PlatformReward::query()
            ->where('title', 'پاداش کمپینی زمان‌دار')
            ->firstOrFail();

        $this->assertSame(75, (int) $reward->max_total_redemptions);
        $this->assertNotNull($reward->starts_at);
        $this->assertNotNull($reward->ends_at);

        $this->actingAs($admin)->patch('/admin/growth/rewards/'.$reward->getKey(), [
            'title' => 'پاداش کمپینی تمدیدشده',
            'target_plan_id' => $plan->getKey(),
            'points_cost' => 1900,
            'duration_days' => 28,
            'max_total_redemptions' => 90,
            'max_per_user' => 1,
            'starts_at' => '2026-12-21 09:00:00',
            'ends_at' => '2027-01-25 18:00:00',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('platform_rewards', [
            'id' => $reward->getKey(),
            'title' => 'پاداش کمپینی تمدیدشده',
            'max_total_redemptions' => 90,
        ]);
    }

    public function test_admin_can_create_mission_with_schedule_and_global_completion_limit(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $this->actingAs($admin)->post('/admin/growth/missions', [
            'title' => 'مأموریت زمان‌بندی‌شده',
            'description' => 'مأموریت محدود به بازه زمانی',
            'instructions' => 'مراحل انجام را دنبال کنید.',
            'evidence_title' => 'مدرک تکمیل',
            'evidence_hint' => 'نتیجه قابل مشاهده باشد.',
            'evidence_types' => ['image'],
            'category' => 'activation',
            'mission_type' => 'manual',
            'verification_method' => 'manual',
            'points_reward' => 300,
            'recurrence' => 'once',
            'cooldown_hours' => 12,
            'per_user_limit' => 1,
            'max_completions' => 125,
            'points_expire_days' => 365,
            'evidence_required' => true,
            'evidence_retention_days' => 30,
            'starts_at' => '2026-12-20 09:00:00',
            'ends_at' => '2027-01-20 18:00:00',
            'target_user_ids' => [],
            'status' => 'draft',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $mission = PlatformMission::query()
            ->where('title', 'مأموریت زمان‌بندی‌شده')
            ->firstOrFail();
        $this->assertSame(0, (int) $mission->xp_reward);

        $this->assertSame(125, (int) $mission->max_completions);
        $this->assertNotNull($mission->starts_at);
        $this->assertNotNull($mission->ends_at);
    }

    public function test_admin_review_queue_is_paginated_and_searchable_beyond_the_first_page(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $mission = PlatformMission::query()->create([
            'code' => 'review-queue-'.str()->random(8),
            'title' => 'مأموریت بررسی صف',
            'category' => 'general',
            'mission_type' => 'manual',
            'verification_method' => 'manual',
            'points_reward' => 100,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'requirements' => [],
            'evidence_required' => false,
            'evidence_retention_days' => 30,
            'status' => 'active',
        ]);

        for ($index = 1; $index <= 12; $index++) {
            $user = User::factory()->create([
                'name' => 'Review Applicant '.$index,
                'email' => 'review-applicant-'.$index.'@example.test',
            ]);

            UserMissionProgress::query()->create([
                'user_id' => $user->getKey(),
                'platform_mission_id' => $mission->getKey(),
                'period_key' => 'once',
                'progress_value' => 0,
                'target_value' => 1,
                'status' => 'submitted',
                'submitted_at' => now()->addSeconds($index),
            ]);
        }

        $this->actingAs($admin)
            ->get('/admin/growth/missions')
            ->assertInertia(fn ($page) => $page
                ->component('admin/missions/index')
                ->where('submissions.total', 12)
                ->has('submissions.data', 10));

        $this->actingAs($admin)
            ->get('/admin/growth/missions?submission_search=review-applicant-12@example.test')
            ->assertInertia(fn ($page) => $page
                ->component('admin/missions/index')
                ->where('submissions.total', 1)
                ->where('submissions.data.0.user.email', 'review-applicant-12@example.test'));
    }

    public function test_admin_cannot_create_a_reward_for_an_inactive_target_plan(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);
        $plan = $this->plan('inactive-pro-'.str()->random(8), 'Inactive Professional', 40);
        $plan->forceFill(['is_active' => false])->save();

        $this->actingAs($admin)->post('/admin/growth/rewards', [
            'title' => 'پاداش پلن غیرفعال',
            'target_plan_id' => $plan->getKey(),
            'points_cost' => 500,
            'duration_days' => 7,
            'max_per_user' => 1,
            'status' => 'draft',
        ])->assertRedirect()->assertSessionHasErrors('target_plan_id');

        $this->assertDatabaseMissing('platform_rewards', [
            'title' => 'پاداش پلن غیرفعال',
        ]);
    }

    public function test_admin_can_define_mission_instructions_and_mission_specific_evidence_channels(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $this->actingAs($admin)->post('/admin/growth/missions', [
            'title' => 'ثبت سفارش آزمایشی',
            'description' => 'یک سفارش آزمایشی در فضای شخصی ایجاد کنید.',
            'instructions' => "وارد فضای شخصی شوید.\nبخش سفارش‌ها را باز کنید.\nیک سفارش آزمایشی ثبت کنید.",
            'evidence_title' => 'اسکرین‌شات سفارش ثبت‌شده',
            'evidence_hint' => 'شماره سفارش و وضعیت ثبت موفق باید مشخص باشد.',
            'evidence_types' => ['image', 'video'],
            'category' => 'activation',
            'mission_type' => 'manual',
            'verification_method' => 'manual',
            'event_key' => null,
            'points_reward' => 250,
            'recurrence' => 'once',
            'cooldown_hours' => 0,
            'per_user_limit' => 1,
            'max_completions' => 50,
            'points_expire_days' => 365,
            'evidence_required' => true,
            'evidence_retention_days' => 30,
            'starts_at' => null,
            'ends_at' => null,
            'target_user_ids' => [],
            'status' => 'active',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $mission = PlatformMission::query()
            ->where('title', 'ثبت سفارش آزمایشی')
            ->firstOrFail();

        $this->assertSame(
            implode("\n", [
                'وارد فضای شخصی شوید.',
                'بخش سفارش‌ها را باز کنید.',
                'یک سفارش آزمایشی ثبت کنید.',
            ]),
            $mission->requirements['instructions'],
        );
        $this->assertSame('اسکرین‌شات سفارش ثبت‌شده', $mission->requirements['evidence_title']);
        $this->assertSame(
            ['image', 'video'],
            $mission->requirements['evidence_types'],
        );
        $this->assertTrue($mission->evidence_required);
    }

    private function plan(string $code, string $name, int $level): Plan
    {
        $plan = Plan::query()->create([
            'code' => $code,
            'name' => $name,
            'tagline' => $name.' plan',
            'level' => $level,
            'is_active' => true,
            'is_published' => true,
            'sort_order' => $level,
            'price_amount' => 0,
            'yearly_price_amount' => 0,
            'price_currency' => 'IRR',
            'billing_interval' => 'monthly',
            'tax_inclusive' => false,
        ]);

        $plan->entitlements()->create([
            'feature_key' => 'test_'.$code.'_feature',
            'value' => ['enabled' => true, 'limit' => 2],
        ]);

        return $plan;
    }
}
