<?php

namespace Tests\Feature\LenyaClub;

use App\Models\User;
use App\Services\PlatformMissions\PointsLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class LenyaClubLearningGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_learning_guide_requires_correct_server_checked_answers_and_awards_once(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/club/guide')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('club/guide/index')
                ->where('completion', null));

        $wrongAnswers = [
            'answers' => [
                'profit' => 'revenue',
                'reorder' => '46',
                'points' => 'separate',
            ],
        ];

        $this->actingAs($user)
            ->post('/club/guide/complete', $wrongAnswers)
            ->assertSessionHasErrors('answers');

        $this->assertDatabaseCount('lenya_club_learning_guide_completions', 0);
        $this->assertSame(0, app(PointsLedgerService::class)->balance($user));

        $correctAnswers = [
            'answers' => [
                'profit' => 'net-profit',
                'reorder' => '46',
                'points' => 'separate',
            ],
        ];

        $this->actingAs($user)
            ->post('/club/guide/complete', $correctAnswers)
            ->assertRedirect('/club/guide');

        $this->assertDatabaseHas('lenya_club_learning_guide_completions', [
            'user_id' => $user->getKey(),
            'guide_version' => 'club-finance-inventory-v1',
            'correct_answers' => 3,
        ]);
        $this->assertSame(100, app(PointsLedgerService::class)->balance($user));
        $this->assertDatabaseCount('user_mission_progress', 1);
        $this->assertDatabaseCount('user_points_ledger', 1);
        $this->assertDatabaseHas('platform_mission_activity_days', [
            'user_id' => $user->getKey(),
            'source_type' => 'guide',
        ]);
        $this->assertDatabaseCount('platform_mission_activity_days', 1);

        $this->actingAs($user)
            ->post('/club/guide/complete', $correctAnswers)
            ->assertRedirect('/club/guide');

        $this->assertSame(100, app(PointsLedgerService::class)->balance($user));
        $this->assertDatabaseCount('lenya_club_learning_guide_completions', 1);
        $this->assertDatabaseCount('user_mission_progress', 1);
        $this->assertDatabaseCount('user_points_ledger', 1);
        $this->assertDatabaseCount('platform_mission_activity_days', 1);

        $this->actingAs($user)
            ->get('/club/guide')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('completion.correctAnswers', 3));
    }

    public function test_learning_guide_rejects_unknown_answer_fields(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/club/guide/complete', [
                'answers' => [
                    'profit' => 'net-profit',
                    'reorder' => '46',
                    'points' => 'separate',
                    'is_complete' => true,
                ],
            ])
            ->assertSessionHasErrors('answers');

        $this->assertDatabaseCount('lenya_club_learning_guide_completions', 0);
        $this->assertDatabaseCount('user_points_ledger', 0);
    }

    public function test_guests_cannot_access_or_complete_the_learning_guide(): void
    {
        $this->get('/club/guide')->assertRedirect('/login');
        $this->post('/club/guide/complete', [
            'answers' => [
                'profit' => 'net-profit',
                'reorder' => '46',
                'points' => 'separate',
            ],
        ])->assertRedirect('/login');

        $this->assertDatabaseCount('lenya_club_learning_guide_completions', 0);
    }
}
