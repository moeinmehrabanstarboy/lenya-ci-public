<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateContextualHelpPreferenceRequest;
use App\Models\User;
use App\Services\UserPreferences\UserPreferenceService;
use Illuminate\Http\JsonResponse;

final class UpdateContextualHelpPreferenceController extends Controller
{
    public function __invoke(
        UpdateContextualHelpPreferenceRequest $request,
        UserPreferenceService $preferences,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $updated = $preferences->setContextualHelpDismissed(
            $user,
            (string) $request->validated('guide'),
            $request->boolean('dismissed'),
        );

        return response()->json([
            'preferences' => $updated,
        ]);
    }
}
