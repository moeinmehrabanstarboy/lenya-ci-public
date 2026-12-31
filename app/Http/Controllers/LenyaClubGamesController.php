<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\LenyaClub\LenyaClubGameService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class LenyaClubGamesController extends Controller
{
    public function index(Request $request, LenyaClubGameService $games): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return Inertia::render('club/games/index', [
            'games' => $games->catalog($user),
        ]);
    }

    public function show(Request $request, string $game, LenyaClubGameService $games): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return Inertia::render('club/games/show', [
            'game' => $games->game($game),
            'activeAttempt' => ($active = $games->activeAttempt($user, $game))
                ? $games->presentAttempt($active)
                : null,
            'recentAttempt' => ($recent = $games->recentAttempt($user, $game))
                ? $games->presentAttempt($recent)
                : null,
        ]);
    }

    public function start(Request $request, string $game, LenyaClubGameService $games): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $attempt = $games->start($user, $game);

        return to_route('club.games.attempt', [
            'game' => $game,
            'attempt' => $attempt->getKey(),
        ]);
    }

    public function attempt(Request $request, string $game, int $attempt, LenyaClubGameService $games): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $record = $games->findAttempt($user, $game, $attempt);

        return Inertia::render('club/games/attempt', [
            'attempt' => $games->presentAttempt($record),
            'game' => $games->game($game),
        ]);
    }

    public function submit(Request $request, string $game, int $attempt, LenyaClubGameService $games): RedirectResponse
    {
        $data = $request->validate([
            'answer_code' => ['required', 'string', 'min:1', 'max:80'],
            'step_index' => ['required', 'integer', 'min:0', 'max:11'],
        ]);

        $record = $games->findAttempt($request->user(), $game, $attempt);
        $games->submit($request->user(), $record, $data['answer_code'], (int) $data['step_index']);

        return to_route('club.games.attempt', [
            'game' => $game,
            'attempt' => $attempt,
        ]);
    }
}
