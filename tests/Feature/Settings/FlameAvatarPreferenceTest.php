<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class FlameAvatarPreferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_avatar_settings_page_lists_supported_figures_and_current_choice(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('profile.avatar.edit'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('selectedAvatar', 'flame')
                ->has('avatarOptions', 7)
                ->where('avatarOptions.0.key', 'keeper')
                ->where('avatarOptions.6.key', 'warden'),
            );
    }

    public function test_user_can_update_their_own_avatar_preference(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('profile.avatar.update'), [
                'flame_avatar_figure' => 'sentinel',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.avatar.edit'));

        $this->assertSame('sentinel', $user->fresh()->flame_avatar_figure);
    }

    public function test_unsupported_avatar_figures_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('profile.avatar.edit'))
            ->patch(route('profile.avatar.update'), [
                'flame_avatar_figure' => 'unknown-character',
            ])
            ->assertRedirect(route('profile.avatar.edit'))
            ->assertSessionHasErrors('flame_avatar_figure');

        $this->assertSame('flame', $user->fresh()->flame_avatar_figure);
    }

    public function test_avatar_preferences_are_only_available_to_authenticated_users(): void
    {
        $this->get(route('profile.avatar.edit'))
            ->assertRedirect(route('login'));

        $this->patch(route('profile.avatar.update'), [
            'flame_avatar_figure' => 'visitor',
        ])->assertRedirect(route('login'));
    }
}
