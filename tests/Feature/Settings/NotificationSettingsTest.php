<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use App\Services\UserPreferences\UserPreferenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class NotificationSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_defaults_are_enabled_and_security_is_not_a_setting(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('notifications.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/notifications')
                ->where('notificationPreferences.product', true)
                ->where('notificationPreferences.workspace', true)
                ->where('notificationPreferences.billing', true));

        $this->assertDatabaseMissing('user_preferences', [
            'user_id' => $user->getKey(),
            'preference_key' => 'notification_preferences',
        ]);
    }

    public function test_preferences_are_scoped_to_account_without_relying_on_json_key_order(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $expected = ['product' => false, 'workspace' => true, 'billing' => false];

        $this->actingAs($first)
            ->from(route('notifications.edit'))
            ->patch(route('notifications.preferences.update'), [
                'notification_preferences' => $expected,
            ])
            ->assertRedirect(route('notifications.edit'));

        $service = app(UserPreferenceService::class);
        $actual = $service->forUser($first)['notificationPreferences'];
        $otherAccount = $service->forUser($second)['notificationPreferences'];
        $stored = json_decode(
            (string) DB::table('user_preferences')
                ->where('user_id', $first->getKey())
                ->where('preference_key', 'notification_preferences')
                ->value('value'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        ksort($expected);
        ksort($actual);
        ksort($otherAccount);
        ksort($stored);

        $this->assertSame($expected, $actual);
        $this->assertSame([
            'billing' => true,
            'product' => true,
            'workspace' => true,
        ], $otherAccount);
        $this->assertSame($expected, $stored);
    }

    public function test_security_or_unknown_keys_are_rejected(): void
    {
        $user = User::factory()->create();

        foreach ([
            ['product' => false, 'workspace' => true, 'billing' => true, 'security' => false],
            ['product' => false, 'workspace' => true, 'billing' => true, 'unknown' => false],
        ] as $value) {
            $this->actingAs($user)
                ->patchJson(route('notifications.preferences.update'), [
                    'notification_preferences' => $value,
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('notification_preferences');
        }

        $this->assertDatabaseMissing('user_preferences', [
            'user_id' => $user->getKey(),
            'preference_key' => 'notification_preferences',
        ]);
    }

    public function test_guests_cannot_change_preferences(): void
    {
        $this->get(route('notifications.edit'))
            ->assertRedirect(route('login'));

        $this->patchJson(route('notifications.preferences.update'), [
            'notification_preferences' => [
                'product' => false,
                'workspace' => true,
                'billing' => true,
            ],
        ])->assertUnauthorized();

        $this->assertDatabaseCount('user_preferences', 0);
    }
}
