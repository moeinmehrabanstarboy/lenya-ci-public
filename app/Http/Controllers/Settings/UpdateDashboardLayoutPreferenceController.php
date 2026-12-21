<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UserPreferences\UserPreferenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class UpdateDashboardLayoutPreferenceController extends Controller
{
    public function __invoke(
        Request $request,
        UserPreferenceService $preferences,
    ): RedirectResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $validated = $request->validate([
            'layout' => ['required', 'array:order,hidden'],
            'layout.order' => [
                'required',
                'array',
                'size:'.count(UserPreferenceService::DASHBOARD_LAYOUT_WIDGETS),
            ],
            'layout.order.*' => [
                'required',
                'string',
                'distinct',
                Rule::in(UserPreferenceService::DASHBOARD_LAYOUT_WIDGETS),
            ],
            'layout.hidden' => ['required', 'array', 'max:'.count(UserPreferenceService::DASHBOARD_LAYOUT_HIDEABLE_WIDGETS)],
            'layout.hidden.*' => [
                'required',
                'string',
                'distinct',
                Rule::in(UserPreferenceService::DASHBOARD_LAYOUT_HIDEABLE_WIDGETS),
            ],
        ]);

        $preferences->update($user, [
            'dashboard_layout' => $validated['layout'],
        ]);

        return back()->with('status', 'dashboard-layout-updated');
    }
}
