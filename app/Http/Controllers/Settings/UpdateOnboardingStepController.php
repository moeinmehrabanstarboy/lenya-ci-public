<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateOnboardingStepRequest;
use App\Models\User;
use App\Services\UserPreferences\UserPreferenceService;
use Illuminate\Http\JsonResponse;

final class UpdateOnboardingStepController extends Controller
{
    public function __invoke(
        UpdateOnboardingStepRequest $request,
        UserPreferenceService $preferences,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $updated = $preferences->setOnboardingStepState(
            $user,
            (string) $request->validated('step'),
            (string) $request->validated('state'),
        );

        return response()->json([
            'preferences' => $updated,
        ]);
    }
}
