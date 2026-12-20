<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class UserPreferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_persist_their_palette_preference(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.palette.update'), [
                'palette' => 'orange',
            ])
            ->assertOk()
            ->assertJsonPath('preferences.palette', 'orange');

        $stored = DB::table('user_preferences')
            ->where('user_id', $user->getKey())
            ->where('preference_key', 'palette')
            ->value('value');

        $this->assertSame(
            'orange',
            json_decode((string) $stored, true, 512, JSON_THROW_ON_ERROR),
        );
    }

    public function test_unsupported_palette_values_are_rejected_without_writing_preferences(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson(route('settings.preferences.palette.update'), [
                'palette' => 'ultraviolet',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('palette');

        $this->assertDatabaseMissing('user_preferences', [
            'user_id' => $user->getKey(),
            'preference_key' => 'palette',
        ]);
    }

    public function test_preferences_are_scoped_to_the_authenticated_account(): void
    {
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();

        $this->actingAs($firstUser)
            ->patchJson(route('settings.preferences.palette.update'), [
                'palette' => 'green',
            ])
            ->assertOk();

        $this->actingAs($firstUser)
            ->get(route('profile.edit'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('uxPreferences.palette', 'green'),
            );

        $this->actingAs($secondUser)
            ->get(route('profile.edit'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('uxPreferences.palette', 'default'),
            );

        $this->assertDatabaseHas('user_preferences', [
            'user_id' => $firstUser->getKey(),
            'preference_key' => 'palette',
        ]);
        $this->assertDatabaseMissing('user_preferences', [
            'user_id' => $secondUser->getKey(),
            'preference_key' => 'palette',
        ]);
    }

    public function test_guests_cannot_update_palette_preferences(): void
    {
        $this->patchJson(route('settings.preferences.palette.update'), [
            'palette' => 'blue',
        ])->assertUnauthorized();

        $this->assertDatabaseCount('user_preferences', 0);
    }
}
