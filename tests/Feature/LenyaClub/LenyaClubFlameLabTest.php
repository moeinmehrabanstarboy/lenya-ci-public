<?php

namespace Tests\Feature\LenyaClub;

use App\Models\User;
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
                ->has('prompts', 4));
    }

    public function test_guest_cannot_open_the_personal_flame_lab(): void
    {
        $this->get('/club/flame')->assertRedirect();
    }
}
