<?php

namespace Tests\Feature\LenyaClub;

use App\Models\AiConversation;
use App\Models\LenyaClubFlameUsage;
use App\Models\User;
use App\Services\LenyaClub\LenyaClubFlameLabQuota;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class LenyaClubFlameLabTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_receives_a_stable_server_owned_private_flame_conversation(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/club/flame')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('club/flame/index')
                ->has('dailySuggestion.title')
                ->has('prompts', 4)
                ->has('quota.remaining')
                ->has('conversationId'));

        $conversation = AiConversation::query()
            ->where('user_id', $user->getKey())
            ->where('scope', 'private')
            ->whereNull('tenant_id')
            ->whereNull('workspace_id')
            ->where('metadata->club_context', 'flame_lab')
            ->firstOrFail();

        $this->actingAs($user)
            ->get('/club/flame')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('conversationId', (string) $conversation->getKey()));

        $this->assertDatabaseCount('ai_conversations', 1);

        $this->actingAs($user)
            ->getJson('/club/flame/quota')
            ->assertOk()
            ->assertJsonStructure(['limit', 'used', 'remaining', 'resetsAt']);
    }

    public function test_guest_cannot_open_the_personal_flame_lab(): void
    {
        $this->get('/club/flame')->assertRedirect();
    }

    public function test_replaying_the_same_flame_reservation_does_not_consume_another_daily_request_or_award_rewards(): void
    {
        $user = User::factory()->create();
        $requestKey = (string) Str::uuid();
        $quota = app(LenyaClubFlameLabQuota::class);

        $first = $quota->reserve($user, $requestKey);
        $replay = $quota->reserve($user, $requestKey);

        $this->assertTrue($first['allowed']);
        $this->assertTrue($replay['allowed']);
        $this->assertSame(1, $first['used']);
        $this->assertSame(1, $replay['used']);
        $this->assertSame(1, LenyaClubFlameUsage::query()->where('user_id', $user->getKey())->count());

        // A quota reservation is not proof of a successful AI result or a mission completion.
        $this->assertDatabaseCount('lenya_club_xp_ledger', 0);
        $this->assertDatabaseCount('user_points_ledger', 0);
        $this->assertDatabaseCount('user_mission_progress', 0);
    }

    public function test_disabled_account_cannot_reserve_flame_lab_quota(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['disabled_at' => now()])->save();

        try {
            app(\App\Services\LenyaClub\LenyaClubFlameLabQuota::class)
                ->reserve($user, (string) Str::uuid());
            $this->fail('Disabled users must not reserve daily Flame quota.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('lenya_club_flame_usage', 0);
        }
    }

    public function test_private_flame_quota_is_server_enforced_and_scoped_to_the_user(): void
    {
        DB::table('lenya_club_settings')
            ->where('setting_key', 'daily_flame_lab_limit')
            ->update(['setting_value' => '1']);

        $owner = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($owner)
            ->postJson('/club/flame/reserve', ['request_key' => (string) Str::uuid()])
            ->assertOk()
            ->assertJsonPath('allowed', true)
            ->assertJsonPath('used', 1)
            ->assertJsonPath('remaining', 0);

        $this->actingAs($owner)
            ->postJson('/club/flame/reserve', ['request_key' => (string) Str::uuid()])
            ->assertStatus(429)
            ->assertJsonPath('allowed', false);

        $this->actingAs($other)
            ->postJson('/club/flame/reserve', ['request_key' => (string) Str::uuid()])
            ->assertOk()
            ->assertJsonPath('used', 1);

        $this->assertSame(2, LenyaClubFlameUsage::query()->count());
    }
}
