<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OnboardingChecklistPreferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_complete_skip_and_reopen_an_onboarding_step(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.onboarding.update'), [
                'step' => 'profile',
                'state' => 'completed',
            ])
            ->assertOk()
            ->assertJsonPath('preferences.onboardingChecklist.profile', 'completed');

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.onboarding.update'), [
                'step' => 'appearance',
                'state' => 'skipped',
            ])
            ->assertOk()
            ->assertJsonPath('preferences.onboardingChecklist.appearance', 'skipped');

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.onboarding.update'), [
                'step' => 'profile',
                'state' => 'pending',
            ])
            ->assertOk()
            ->assertJsonMissingPath('preferences.onboardingChecklist.profile');

        $this->assertDatabaseMissing('user_preferences', [
            'user_id' => $user->getKey(),
            'preference_key' => 'onboarding_checklist.profile',
        ]);
    }

    public function test_unknown_steps_and_states_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.onboarding.update'), [
                'step' => 'admin-access',
                'state' => 'completed',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('step');

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.onboarding.update'), [
                'step' => 'learning',
                'state' => 'deleted',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('state');

        $this->assertDatabaseCount('user_preferences', 0);
    }

    public function test_onboarding_progress_is_scoped_to_the_authenticated_account(): void
    {
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();

        $this->actingAs($firstUser)
            ->patchJson(route('settings.preferences.onboarding.update'), [
                'step' => 'workspace',
                'state' => 'completed',
            ])
            ->assertOk();

        $this->actingAs($secondUser)
            ->get(route('profile.edit'))
            ->assertInertia(fn ($page) => $page
                ->where('uxPreferences.onboardingChecklist', []),
            );

        $this->assertDatabaseHas('user_preferences', [
            'user_id' => $firstUser->getKey(),
            'preference_key' => 'onboarding_checklist.workspace',
        ]);
        $this->assertDatabaseMissing('user_preferences', [
            'user_id' => $secondUser->getKey(),
            'preference_key' => 'onboarding_checklist.workspace',
        ]);
    }

    public function test_guests_cannot_change_onboarding_progress(): void
    {
        $this->patchJson(route('settings.preferences.onboarding.update'), [
            'step' => 'profile',
            'state' => 'completed',
        ])->assertUnauthorized();

        $this->assertDatabaseCount('user_preferences', 0);
    }
}
