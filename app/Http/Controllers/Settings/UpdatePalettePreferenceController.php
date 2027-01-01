<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdatePalettePreferenceRequest;
use App\Models\User;
use App\Services\UserPreferences\UserPreferenceService;
use Illuminate\Http\JsonResponse;

final class UpdatePalettePreferenceController extends Controller
{
    public function __invoke(
        UpdatePalettePreferenceRequest $request,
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
