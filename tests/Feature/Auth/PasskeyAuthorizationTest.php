<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Fortify\Features;
use Tests\TestCase;

class PasskeyAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::passkeys());
    }

    public function test_user_cannot_delete_another_users_passkey(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $passkey = $otherUser->passkeys()->create([
            'name' => 'Other account device',
            'credential_id' => Str::random(48),
            'credential' => ['id' => Str::random(48), 'publicKey' => 'test-public-key'],
        ]);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('passkey.destroy', ['passkey' => $passkey->getKey()]))
            ->assertForbidden();

        $this->assertDatabaseHas('passkeys', [
            'id' => $passkey->getKey(),
            'user_id' => $otherUser->getKey(),
        ]);
    }

    public function test_user_can_delete_their_own_passkey_after_password_confirmation(): void
    {
        $user = User::factory()->create();

        $passkey = $user->passkeys()->create([
            'name' => 'My device',
            'credential_id' => Str::random(48),
            'credential' => ['id' => Str::random(48), 'publicKey' => 'test-public-key'],
        ]);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('passkey.destroy', ['passkey' => $passkey->getKey()]))
            ->assertRedirect();

        $this->assertDatabaseMissing('passkeys', ['id' => $passkey->getKey()]);
    }
}
