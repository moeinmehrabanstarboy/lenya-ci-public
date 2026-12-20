<?php

namespace Tests\Feature\LenyaClub;

use App\Models\LenyaClubQrCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LenyaClubQrToolTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_generate_save_and_download_a_private_svg_qr_code(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/club/qr', [
            'title' => 'معرفی محصول',
            'payload' => 'https://example.com/products/coffee',
            'foreground_color' => '#172554',
            'background_color' => '#FFFFFF',
            'image_size' => 512,
        ]);

        $code = LenyaClubQrCode::query()->firstOrFail();

        $response->assertRedirect(route('club.qr.index', ['selected' => $code->getKey()]));
        $this->assertSame((int) $user->getKey(), (int) $code->user_id);

        $download = $this->actingAs($user)
            ->get('/club/qr/'.$code->getKey().'/download')
            ->assertOk()
            ->assertHeader('content-type', 'image/svg+xml; charset=UTF-8');

        $this->assertStringContainsString('<svg', $download->streamedContent());
    }

    public function test_user_cannot_download_or_delete_another_users_qr_code(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $code = LenyaClubQrCode::query()->create([
            'user_id' => $owner->getKey(),
            'title' => 'شخصی',
            'payload' => 'https://example.com/private',
            'foreground_color' => '#172554',
            'background_color' => '#FFFFFF',
            'image_size' => 256,
        ]);

        $this->actingAs($other)->get('/club/qr/'.$code->getKey().'/download')->assertNotFound();
        $this->actingAs($other)->delete('/club/qr/'.$code->getKey())->assertNotFound();

        $this->assertDatabaseHas('lenya_club_qr_codes', ['id' => $code->getKey()]);
    }

    public function test_unsafe_uri_schemes_and_low_contrast_colors_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/club/qr', [
            'title' => 'لینک ناامن',
            'payload' => 'javascript:alert(1)',
            'foreground_color' => '#172554',
            'background_color' => '#FFFFFF',
            'image_size' => 256,
        ])->assertSessionHasErrors('payload');

        $this->actingAs($user)->post('/club/qr', [
            'title' => 'کنتراست ضعیف',
            'payload' => 'https://example.com',
            'foreground_color' => '#EEEEEE',
            'background_color' => '#FFFFFF',
            'image_size' => 256,
        ])->assertSessionHasErrors('foreground_color');

        $this->assertDatabaseCount('lenya_club_qr_codes', 0);
    }

    public function test_guest_cannot_open_qr_studio(): void
    {
        $this->get('/club/qr')->assertRedirect();
    }
}
