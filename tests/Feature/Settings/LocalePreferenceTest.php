<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LocalePreferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_select_a_supported_locale_and_direction_updates(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.locale.update'), [
                'locale' => 'en',
            ])
            ->assertOk()
            ->assertJsonPath('preferences.locale', 'en');

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('locale', 'en')
                ->where('direction', 'ltr')
                ->where('uxPreferences.locale', 'en'),
            );
    }

    public function test_persian_locale_uses_right_to_left_direction(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.locale.update'), [
                'locale' => 'fa',
            ])
            ->assertOk();

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('locale', 'fa')
                ->where('direction', 'rtl'),
            );
    }

    public function test_locale_preferences_are_isolated_between_accounts(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.locale.update'), [
                'locale' => 'fr',
            ])
            ->assertOk();

        $this->actingAs($otherUser)
            ->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('locale', 'fa')
                ->where('direction', 'rtl'),
            );

        $storedLocale = DB::table('user_preferences')
            ->where('user_id', $user->getKey())
            ->where('preference_key', 'locale')
            ->value('value');

        $this->assertSame(
            'fr',
            json_decode((string) $storedLocale, true, 512, JSON_THROW_ON_ERROR),
        );
        $this->assertDatabaseMissing('user_preferences', [
            'user_id' => $otherUser->getKey(),
            'preference_key' => 'locale',
        ]);
    }

    public function test_unsupported_locales_are_rejected_without_writing_preferences(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.locale.update'), [
                'locale' => 'de',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('locale');

        $this->assertDatabaseMissing('user_preferences', [
            'user_id' => $user->getKey(),
            'preference_key' => 'locale',
        ]);
    }

    public function test_guests_cannot_change_locale_preferences(): void
    {
        $this->patchJson(route('settings.preferences.locale.update'), [
            'locale' => 'en',
        ])->assertUnauthorized();

        $this->assertDatabaseCount('user_preferences', 0);
    }
}
