<?php

namespace Tests\Feature\PlatformMissions;

use App\Models\Plan;
use App\Models\PlatformMission;
use App\Models\PlatformReward;
use App\Models\User;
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
