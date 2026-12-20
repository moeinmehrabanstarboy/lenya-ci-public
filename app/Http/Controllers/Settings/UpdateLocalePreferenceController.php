<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateLocalePreferenceRequest;
use App\Models\User;
use App\Services\UserPreferences\UserPreferenceService;
use Illuminate\Http\JsonResponse;

final class UpdateLocalePreferenceController extends Controller
{
    public function __invoke(
        UpdateLocalePreferenceRequest $request,
        UserPreferenceService $preferences,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $updated = $preferences->update($user, [
            'locale' => $request->validated('locale'),
        ]);

        return response()->json([
            'preferences' => $updated,
        ]);
    }
}
