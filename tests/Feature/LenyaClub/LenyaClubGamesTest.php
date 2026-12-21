<?php

namespace Tests\Feature\LenyaClub;

use App\Models\User;
use App\Services\LenyaClub\LenyaClubExperienceService;
use App\Services\LenyaClub\LenyaClubGameService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LenyaClubGamesTest extends TestCase
{
    use RefreshDatabase;

    public function test_correct_inventory_decision_awards_server_verified_xp_once(): void
    {
        $user = User::factory()->create();
        $games = app(LenyaClubGameService::class);
        $attempt = $games->start($user, 'inventory');

        $correctOption = (string) $attempt->scenario->correct_option;
        $first = $games->submit($user, $attempt, $correctOption);
        $retry = $games->submit($user, $first, 'not-the-same-answer');

        $this->assertSame('completed', $first->status);
        $this->assertTrue((bool) $first->is_correct);
        $this->assertSame($first->getKey(), $retry->getKey());
        $this->assertSame((int) $first->xp_awarded, app(LenyaClubExperienceService::class)->profile($user)['totalXp']);
        $this->assertDatabaseCount('lenya_club_game_attempts', 1);
        $this->assertDatabaseCount('lenya_club_xp_ledger', 1);
    }

    public function test_wrong_financial_answer_does_not_award_xp_in_the_simulation(): void
    {
        $user = User::factory()->create();
        $games = app(LenyaClubGameService::class);
        $attempt = $games->start($user, 'financial');
        $wrongOption = collect($attempt->scenario->options)
            ->first(fn (array $option): bool => $option['key'] !== $attempt->scenario->correct_option)['key'];

        $completed = $games->submit($user, $attempt, $wrongOption);

        $this->assertFalse((bool) $completed->is_correct);
        $this->assertSame(0, (int) $completed->xp_awarded);
        $this->assertSame(0, app(LenyaClubExperienceService::class)->profile($user)['totalXp']);
        $this->assertDatabaseCount('lenya_club_xp_ledger', 0);
    }
    public function test_disabled_account_cannot_start_or_submit_a_lenya_club_game(): void
    {
        $user = User::factory()->create();
        $games = app(LenyaClubGameService::class);
        $attempt = $games->start($user, 'inventory');

        $user->forceFill(['disabled_at' => now()])->save();

        try {
            $games->submit($user, $attempt, (string) $attempt->scenario->correct_option);
            $this->fail('A disabled account must not complete a game or earn XP.');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            $this->assertDatabaseHas('lenya_club_game_attempts', [
                'id' => $attempt->getKey(),
                'status' => 'in_progress',
            ]);
            $this->assertDatabaseCount('lenya_club_xp_ledger', 0);
        }

        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        $games->start($user, 'financial');
    }


}
