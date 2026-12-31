<?php

namespace Tests\Feature\LenyaClub;

use App\Models\LenyaClubGameAttempt;
use App\Models\LenyaClubGameScenario;
use App\Models\PlatformReward;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class LenyaClubGameAdminTest extends TestCase
{
    use RefreshDatabase;

    private function platformAdmin(): User
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        return $admin;
    }

    public function test_platform_admin_can_manage_game_scenarios_from_the_club_center(): void
    {
        $admin = $this->platformAdmin();

        $participant = User::factory()->create();
        $pendingParticipant = User::factory()->create();
        $campaignMissionIds = DB::table('platform_missions')
            ->whereIn('code', ['start-30d-email', 'start-30d-profile'])
            ->pluck('id', 'code');

        DB::table('user_mission_progress')->insert([
            [
                'user_id' => $participant->getKey(),
                'platform_mission_id' => $campaignMissionIds['start-30d-email'],
                'period_key' => 'once',
                'progress_value' => 1,
                'target_value' => 1,
                'status' => 'completed',
                'completed_at' => now(),
                'submitted_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'user_id' => $pendingParticipant->getKey(),
                'platform_mission_id' => $campaignMissionIds['start-30d-profile'],
                'period_key' => 'once',
                'progress_value' => 0,
                'target_value' => 1,
                'status' => 'submitted',
                'completed_at' => null,
                'submitted_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $completedMissionId = (int) $campaignMissionIds['start-30d-email'];
        $missionAwardOperationKey = 'mission:'.$completedMissionId.':user:'.$participant->getKey().':period:once';
        DB::table('user_points_ledger')->insert([
            'user_id' => $participant->getKey(),
            'entry_type' => 'mission_award',
            'points_delta' => 75,
            'balance_after' => 75,
            'operation_key' => $missionAwardOperationKey,
            'idempotency_key' => $missionAwardOperationKey,
            'source_type' => 'platform_mission',
            'source_id' => $completedMissionId,
            'reason' => 'Verified campaign mission award',
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $campaignReward = PlatformReward::query()
            ->where('code', 'start-30d-route-v1')
            ->firstOrFail();
        DB::table('reward_redemptions')->insert([
            'user_id' => $participant->getKey(),
            'platform_reward_id' => $campaignReward->getKey(),
            'points_cost_snapshot' => 1000,
            'idempotency_key' => 'club-campaign-admin-report-0001',
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => now()->addDays(30),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get('/admin/growth/club')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/growth/club/index')
                ->has('gameScenarios', 10)
                ->has('campaign.missions', 12)
                ->where('campaign.key', 'start-30d-route-v1')
                ->where('campaign.goalPoints', 1000)
                ->where('campaign.maxPoints', 1300)
                ->where('campaign.reward.pointsCost', 1000)
                ->where('campaign.reward.durationDays', 30)
                ->where('campaign.participants', 2)
                ->where('campaign.participantsWithCompletedMission', 1)
                ->where('campaign.pointsAwarded', 75)
                ->where('campaign.reward.redemptions.active', 1)
                ->where('campaign.missions.0.participants', 1)
                ->where('campaign.missions.0.completed', 1)
                ->where('campaign.missions.1.submitted', 1)
                ->where('settings.inventoryGameEnabled', true)
                ->where('settings.financialGameEnabled', true));

        $this->actingAs($admin)->post('/admin/growth/club/game-scenarios', [
            'scenario_key' => 'inventory-admin-created',
            'game_key' => 'inventory',
            'difficulty' => 'medium',
            'title' => 'مدیریت سفارش جدید',
            'description' => 'یک تمرین تازه برای تصمیم سفارش.',
            'question' => 'با توجه به تقاضا و زمان تأمین چه تصمیمی می‌گیری؟',
            'scenario_data' => '{"onHand":40,"dailyDemand":8,"leadTimeDays":4}',
            'options' => '[{"key":"reorder","label":"اکنون سفارش بده"},{"key":"wait","label":"صبر کن"}]',
            'correct_option' => 'reorder',
            'explanation' => 'نقطه سفارش باید از داده تقاضا و زمان تأمین محاسبه شود.',
            'steps' => json_encode([
                [
                    'key' => 'calculate-point',
                    'title' => 'محاسبه نقطه سفارش',
                    'question' => 'نقطه سفارش را از روی داده‌های تمرین محاسبه کن.',
                    'scenario_data' => ['dailyDemand' => 8, 'leadTimeDays' => 4],
                    'options' => [
                        ['key' => '32', 'label' => '۳۲'],
                        ['key' => '12', 'label' => '۱۲'],
                    ],
                    'correct_option' => '32',
                    'explanation' => '۸ ضربدر ۴ برابر ۳۲ است.',
                ],
                [
                    'key' => 'choose-action',
                    'title' => 'انتخاب اقدام',
                    'question' => 'پس از رسیدن به نقطه سفارش چه تصمیمی می‌گیری؟',
                    'scenario_data' => ['reorderPoint' => 32],
                    'options' => [
                        ['key' => 'reorder', 'label' => 'سفارش بده'],
                        ['key' => 'wait', 'label' => 'صبر کن'],
                    ],
                    'correct_option' => 'reorder',
                    'explanation' => 'در نقطه سفارش، سفارش باید ثبت شود.',
                ],
            ], JSON_THROW_ON_ERROR),
            'xp_reward' => 40,
            'sort_order' => 50,
            'is_active' => true,
        ])->assertRedirect();

        $this->assertDatabaseHas('lenya_club_game_scenarios', [
            'scenario_key' => 'inventory-admin-created',
            'game_key' => 'inventory',
            'correct_option' => 'reorder',
            'xp_reward' => 40,
        ]);
        $this->assertDatabaseHas('lenya_club_game_scenarios', [
            'scenario_key' => 'inventory-admin-created',
            'scenario_version' => 1,
            'ruleset_version' => 1,
        ]);
    }

    public function test_used_scenario_can_be_edited_as_a_new_version_without_changing_existing_attempt_snapshot(): void
    {
        $admin = $this->platformAdmin();
        $scenario = LenyaClubGameScenario::query()->where('game_key', 'inventory')->firstOrFail();
        DB::table('lenya_club_game_scenarios')
            ->where('game_key', 'inventory')
            ->update(['is_active' => false]);
        $scenario->refresh();
        $scenario->forceFill(['is_active' => true])->save();

        $user = User::factory()->create();
        $attempt = app(\App\Services\LenyaClub\LenyaClubGameService::class)->start($user, 'inventory');
        $previousScenarioVersion = (int) $scenario->scenario_version;
        $previousRulesetVersion = (int) $scenario->ruleset_version;
        $previousTitle = $attempt->scenario_snapshot['title'];
        $previousQuestion = $attempt->scenario_snapshot['steps'][0]['question'];

        $payload = [
            'title' => $scenario->title.' نسخه دوم',
            'description' => $scenario->description,
            'question' => $scenario->question.' نسخه دوم',
            'scenario_data' => json_encode($scenario->scenario_data, JSON_THROW_ON_ERROR),
            'options' => json_encode($scenario->options, JSON_THROW_ON_ERROR),
            'steps' => json_encode([
                [
                    'key' => 'new-step-one',
                    'title' => 'نسخه دوم',
                    'question' => 'پرسش نسخه دوم برای این سناریو چیست؟',
                    'scenario_data' => ['version' => 2],
                    'options' => [
                        ['key' => 'new-a', 'label' => 'گزینه اول'],
                        ['key' => 'new-b', 'label' => 'گزینه دوم'],
                    ],
                    'correct_option' => 'new-a',
                    'explanation' => 'این پاسخ نسخه دوم است.',
                ],
                [
                    'key' => 'new-step-two',
                    'title' => 'مرحله دوم نسخه دوم',
                    'question' => 'برای ادامه سناریو کدام گزینه درست است؟',
                    'scenario_data' => ['version' => 2],
                    'options' => [
                        ['key' => 'new-c', 'label' => 'گزینه سوم'],
                        ['key' => 'new-d', 'label' => 'گزینه چهارم'],
                    ],
                    'correct_option' => 'new-c',
                    'explanation' => 'توضیح مرحله دوم.',
                ],
            ], JSON_THROW_ON_ERROR),
            'correct_option' => $scenario->correct_option,
            'explanation' => $scenario->explanation,
            'xp_reward' => (int) $scenario->xp_reward + 5,
            'sort_order' => (int) $scenario->sort_order,
            'is_active' => true,
        ];

        $this->actingAs($admin)
            ->patch('/admin/growth/club/game-scenarios/'.$scenario->getKey(), $payload)
            ->assertRedirect();

        $scenario->refresh();
        $attempt->refresh();

        $this->assertSame($previousScenarioVersion + 1, (int) $scenario->scenario_version);
        $this->assertSame($previousRulesetVersion + 1, (int) $scenario->ruleset_version);
        $this->assertSame($previousTitle, $attempt->scenario_snapshot['title']);
        $this->assertSame($previousQuestion, $attempt->scenario_snapshot['steps'][0]['question']);
        $this->assertSame($previousScenarioVersion, (int) $attempt->scenario_version_snapshot);
        $this->assertSame($previousRulesetVersion, (int) $attempt->ruleset_version_snapshot);

        $payload['title'] = $scenario->title;
        $payload['description'] = $scenario->description;
        $payload['question'] = $scenario->question;
        $payload['scenario_data'] = json_encode($scenario->scenario_data, JSON_THROW_ON_ERROR);
        $preservedSteps = $scenario->steps;
        unset($payload['steps']);
        $payload['options'] = json_encode($scenario->options, JSON_THROW_ON_ERROR);
        $payload['correct_option'] = $scenario->correct_option;
        $payload['explanation'] = $scenario->explanation;
        $payload['xp_reward'] = (int) $scenario->xp_reward;
        $payload['is_active'] = false;

        $this->actingAs($admin)
            ->patch('/admin/growth/club/game-scenarios/'.$scenario->getKey(), $payload)
            ->assertRedirect();

        $this->assertDatabaseHas('lenya_club_game_scenarios', [
            'id' => $scenario->getKey(),
            'is_active' => false,
        ]);
        $this->assertSame($preservedSteps, $scenario->fresh()->steps);
        $this->assertSame($previousTitle, app(\App\Services\LenyaClub\LenyaClubGameService::class)
            ->presentAttempt($attempt->fresh('scenario'))['scenario']['title']);
    }

    public function test_disabled_game_is_removed_from_the_user_catalog_and_cannot_be_opened(): void
    {
        DB::table('lenya_club_settings')
            ->where('setting_key', 'inventory_game_enabled')
            ->update(['setting_value' => 'false']);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/club/games')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('club/games/index')
                ->has('games', 1)
                ->where('games.0.key', 'financial'));

        $this->actingAs($user)
            ->get('/club/games/inventory')
            ->assertNotFound();
    }
}
