<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\LenyaClub\CompleteLenyaClubLearningGuide;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class LenyaClubLearningGuideController extends Controller
{
    public function index(Request $request, CompleteLenyaClubLearningGuide $guide): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return Inertia::render('club/guide/index', [
            'completion' => $guide->completionFor($user),
            'guideVersion' => CompleteLenyaClubLearningGuide::VERSION,
        ]);
    }

    public function complete(Request $request, CompleteLenyaClubLearningGuide $guide): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $data = $request->validate([
            'answers' => ['required', 'array:profit,reorder,points'],
            'answers.profit' => ['required', 'string', 'in:net-profit,revenue,costs'],
            'answers.reorder' => ['required', 'string', 'in:46,38,12'],
            'answers.points' => ['required', 'string', 'in:separate,shared,xp'],
        ]);

        $result = $guide->complete($user, $data['answers']);

        return back()->with(
            'success',
            $result['alreadyCompleted']
                ? 'راهنمای تعاملی قبلاً تکمیل شده است.'
                : 'راهنمای تعاملی با موفقیت تکمیل شد؛ ۱۰۰ امتیاز مسیر باشگاه ثبت شد.',
        );
    }
}
