<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UserPreferences\UserPreferenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class UpdateNavigationShortcutPinController extends Controller
{
    public function __invoke(
        Request $request,
        UserPreferenceService $preferences,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $validated = $request->validate([
            'href' => ['required', 'string', 'max:256'],
            'pinned' => ['required', 'boolean'],
        ]);

        if (! $preferences->isAllowedNavigationHref($validated['href'])) {
            throw ValidationException::withMessages([
                'href' => 'مسیر میانبر معتبر نیست.',
            ]);
        }

        try {
            $updated = $preferences->setNavigationShortcutPinned(
                $user,
                $validated['href'],
                (bool) $validated['pinned'],
            );
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'pinned' => $exception->getMessage(),
            ]);
        }

        return response()->json([
            'navigation' => $updated['navigation'],
        ]);
    }
}
