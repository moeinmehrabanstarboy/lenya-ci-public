<?php

namespace Tests\Feature\LenyaClub;

use App\Models\LenyaClubFlameUsage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LenyaClubFlameLabTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_open_the_personal_flame_lab(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/club/flame')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('club/flame/index')
                ->has('dailySuggestion.title')
                ->has('prompts', 4)
                ->has('quota.remaining'));
    }

    public function test_guest_cannot_open_the_personal_flame_lab(): void
    {
        $this->get('/club/flame')->assertRedirect();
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
