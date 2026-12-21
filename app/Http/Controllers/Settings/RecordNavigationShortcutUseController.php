<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UserPreferences\UserPreferenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class RecordNavigationShortcutUseController extends Controller
{
    public function __invoke(
        Request $request,
        UserPreferenceService $preferences,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $validated = $request->validate([
            'href' => ['required', 'string', 'max:256'],
        ]);

        if (! $preferences->isAllowedNavigationHref($validated['href'])) {
            throw ValidationException::withMessages([
                'href' => 'مسیر میانبر معتبر نیست.',
            ]);
        }

        $updated = $preferences->recordNavigationShortcutUse(
            $user,
            $validated['href'],
        );

        return response()->json([
            'accepted' => true,
            'recentCount' => count($updated['navigation']['recent']),
        ], 202);
    }
}
