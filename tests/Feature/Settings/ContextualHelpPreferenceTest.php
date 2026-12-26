<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContextualHelpPreferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_dismiss_and_restore_a_contextual_guide(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.contextual-help.update'), [
                'guide' => 'account',
                'dismissed' => true,
            ])
            ->assertOk()
            ->assertJsonPath('preferences.contextualHelpDismissed.0', 'account');

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.contextual-help.update'), [
                'guide' => 'account',
                'dismissed' => false,
            ])
            ->assertOk()
            ->assertJsonPath('preferences.contextualHelpDismissed', []);
    }

    public function test_a_user_can_dismiss_the_daily_operations_guide(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.contextual-help.update'), [
                'guide' => 'operations',
                'dismissed' => true,
            ])
            ->assertOk()
            ->assertJsonPath('preferences.contextualHelpDismissed.0', 'operations');

        $this->assertDatabaseHas('user_preferences', [
            'user_id' => $user->getKey(),
            'preference_key' => 'contextual_help_dismissed.operations',
        ]);
    }

    public function test_a_user_can_dismiss_the_manufacturing_guide(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.contextual-help.update'), [
                'guide' => 'manufacturing',
                'dismissed' => true,
            ])
            ->assertOk()
            ->assertJsonPath('preferences.contextualHelpDismissed.0', 'manufacturing');

        $this->assertDatabaseHas('user_preferences', [
            'user_id' => $user->getKey(),
            'preference_key' => 'contextual_help_dismissed.manufacturing',
        ]);
    }

    public function test_business_vertical_guides_can_be_dismissed_for_the_current_account(): void
    {
        $user = User::factory()->create();

        foreach (['store', 'restaurant', 'hospitality', 'gaming'] as $guide) {
            $this->actingAs($user)
                ->patchJson(route('settings.preferences.contextual-help.update'), [
                    'guide' => $guide,
                    'dismissed' => true,
                ])
                ->assertOk();

            $this->assertDatabaseHas('user_preferences', [
                'user_id' => $user->getKey(),
                'preference_key' => 'contextual_help_dismissed.'.$guide,
            ]);
        }
    }

    public function test_unknown_contextual_guides_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.contextual-help.update'), [
                'guide' => 'unknown-admin-page',
                'dismissed' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('guide');

        $this->assertDatabaseCount('user_preferences', 0);
    }

    public function test_contextual_help_dismissal_belongs_to_the_current_account(): void
    {
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();

        $this->actingAs($firstUser)
            ->patchJson(route('settings.preferences.contextual-help.update'), [
                'guide' => 'appearance',
                'dismissed' => true,
            ])
            ->assertOk();

        $this->actingAs($secondUser)
            ->patchJson(route('settings.preferences.contextual-help.update'), [
                'guide' => 'appearance',
                'dismissed' => false,
            ])
            ->assertOk()
            ->assertJsonPath('preferences.contextualHelpDismissed', []);

        $this->assertDatabaseHas('user_preferences', [
            'user_id' => $firstUser->getKey(),
            'preference_key' => 'contextual_help_dismissed.appearance',
        ]);
        $this->assertDatabaseMissing('user_preferences', [
            'user_id' => $secondUser->getKey(),
            'preference_key' => 'contextual_help_dismissed.appearance',
        ]);
    }

    public function test_guests_cannot_change_contextual_help_preferences(): void
    {
        $this->patchJson(route('settings.preferences.contextual-help.update'), [
            'guide' => 'general',
            'dismissed' => true,
        ])->assertUnauthorized();

        $this->assertDatabaseCount('user_preferences', 0);
    }
}
