<?php

namespace Tests\Feature\LenyaClub;

use App\Models\LenyaClubPoster;
use App\Models\LenyaClubPosterTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LenyaClubPosterStudioTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_save_and_download_a_private_vector_poster(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/club/posters', [
            'title' => 'پوستر محصول',
            'template_key' => 'product',
            'canvas_size' => 'portrait',
            'brand' => 'لنیا',
            'headline' => 'محصول تازه ما',
            'body' => 'کیفیت و تجربه‌ای متفاوت',
            'call_to_action' => 'مشاهده محصول',
            'foreground_color' => '#172554',
            'background_color' => '#FFFFFF',
            'accent_color' => '#8B5CF6',
        ]);

        $poster = LenyaClubPoster::query()->firstOrFail();

        $response->assertRedirect(route('club.poster.index', ['selected' => $poster->getKey()]));
        $this->assertSame((int) $user->getKey(), (int) $poster->user_id);
        $this->assertSame('محصول تازه ما', $poster->design_data['headline']);

        $download = $this->actingAs($user)
            ->get('/club/posters/'.$poster->getKey().'/download')
            ->assertOk()
            ->assertHeader('content-type', 'image/svg+xml; charset=UTF-8');

        $svg = $download->streamedContent();
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('محصول تازه ما', $svg);
    }

    public function test_user_cannot_download_or_delete_another_users_poster(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $template = LenyaClubPosterTemplate::query()->where('template_key', 'product')->firstOrFail();
        $poster = LenyaClubPoster::query()->create([
            'user_id' => $owner->getKey(),
            'template_id' => $template->getKey(),
            'title' => 'طرح خصوصی',
            'canvas_size' => 'portrait',
            'design_data' => [
                'brand' => 'LENYA',
                'headline' => 'خصوصی',
                'body' => '',
                'call_to_action' => 'بیشتر بدانید',
                'foreground_color' => '#172554',
                'background_color' => '#FFFFFF',
                'accent_color' => '#8B5CF6',
                'canvas_size' => 'portrait',
            ],
        ]);

        $this->actingAs($other)->get('/club/posters/'.$poster->getKey().'/download')->assertNotFound();
        $this->actingAs($other)->delete('/club/posters/'.$poster->getKey())->assertNotFound();

        $this->assertDatabaseHas('lenya_club_posters', ['id' => $poster->getKey()]);
    }

    public function test_guest_cannot_open_the_personal_poster_studio(): void
    {
        $this->get('/club/posters')->assertRedirect();
    }
}
