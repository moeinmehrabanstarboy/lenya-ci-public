<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateDensityPreferenceRequest;
use App\Models\User;
use App\Services\UserPreferences\UserPreferenceService;
use Illuminate\Http\JsonResponse;

final class UpdateDensityPreferenceController extends Controller
{
    public function __invoke(
        UpdateDensityPreferenceRequest $request,
        UserPreferenceService $preferences,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $updated = $preferences->update($user, $request->validated());

        return response()->json([
            'preferences' => $updated,
        ]);
    }
}
