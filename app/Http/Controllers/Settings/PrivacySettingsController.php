<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class PrivacySettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('settings/privacy', [
            'analyticsEnabled' => $user->intelligence_analytics_consent_at !== null,
            'consentedAt' => $user->intelligence_analytics_consent_at?->toIso8601String(),
            'retentionDays' => (int) config('intelligence.retention_days', 180),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'analytics_consent' => ['required', 'boolean'],
        ]);

        $userId = (int) $request->user()->getAuthIdentifier();
        $enabled = (bool) $validated['analytics_consent'];

        DB::transaction(function () use ($userId, $enabled): void {
            $user = User::query()->lockForUpdate()->findOrFail($userId);

            if ($enabled) {
                $user->forceFill([
                    'intelligence_analytics_consent_at' => now(),
                ])->save();

                return;
            }

            $user->forceFill([
                'intelligence_analytics_consent_at' => null,
            ])->save();

            // Delete only product telemetry for this account.
            // Operational, financial, subscription, audit and AI conversation records remain untouched.
            DB::table('platform_intelligence_events')
                ->where('user_id', $userId)
                ->delete();
        }, 3);

        return to_route('privacy.edit');
    }
}
