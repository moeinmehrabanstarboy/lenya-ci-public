<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UserPreferences\UserPreferenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class NotificationSettingsController extends Controller
{
    public function edit(Request $request, UserPreferenceService $preferences): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return Inertia::render('settings/notifications', [
            'notificationPreferences' => $preferences->forUser($user)['notificationPreferences'],
        ]);
    }

    public function update(Request $request, UserPreferenceService $preferences): RedirectResponse
    {
        $validated = $request->validate([
            'notification_preferences' => ['required', 'array:product,workspace,billing'],
            'notification_preferences.product' => ['required', 'boolean'],
            'notification_preferences.workspace' => ['required', 'boolean'],
            'notification_preferences.billing' => ['required', 'boolean'],
        ]);
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $preferences->update($user, [
            'notification_preferences' => $validated['notification_preferences'],
        ]);

        return to_route('notifications.edit');
    }
}
