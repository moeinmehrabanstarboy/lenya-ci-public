<?php

namespace Tests\Feature\LenyaClub;

use App\Models\LenyaClubGameAttempt;
use App\Models\LenyaClubGameScenario;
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

        $this->actingAs($admin)
            ->get('/admin/growth/club')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/growth/club/index')
                ->has('gameScenarios', 6)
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
    }

    public function test_used_scenario_content_is_immutable_but_can_be_deactivated(): void
    {
        $admin = $this->platformAdmin();
        $scenario = LenyaClubGameScenario::query()->where('game_key', 'inventory')->firstOrFail();
        $user = User::factory()->create();

        LenyaClubGameAttempt::query()->create([
            'user_id' => $user->getKey(),
            'scenario_id' => $scenario->getKey(),
            'game_key' => 'inventory',
            'period_key' => now()->format('o-W'),
            'attempt_key' => (string) Str::uuid(),
            'status' => 'completed',
            'answer_code' => $scenario->correct_option,
            'is_correct' => true,
            'score' => 100,
            'xp_awarded' => 20,
            'started_at' => now()->subMinute(),
            'completed_at' => now(),
        ]);

        $payload = [
            'title' => $scenario->title.' (ویرایش)',
            'description' => $scenario->description,
            'question' => $scenario->question,
            'scenario_data' => json_encode($scenario->scenario_data, JSON_THROW_ON_ERROR),
            'options' => json_encode($scenario->options, JSON_THROW_ON_ERROR),
            'correct_option' => $scenario->correct_option,
            'explanation' => $scenario->explanation,
            'xp_reward' => (int) $scenario->xp_reward,
            'sort_order' => (int) $scenario->sort_order,
            'is_active' => true,
        ];

        $this->actingAs($admin)
            ->patch('/admin/growth/club/game-scenarios/'.$scenario->getKey(), $payload)
            ->assertSessionHasErrors('scenario');

        $payload['title'] = $scenario->title;
        $payload['is_active'] = false;

        $this->actingAs($admin)
            ->patch('/admin/growth/club/game-scenarios/'.$scenario->getKey(), $payload)
            ->assertRedirect();

        $this->assertDatabaseHas('lenya_club_game_scenarios', [
            'id' => $scenario->getKey(),
            'is_active' => false,
        ]);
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
