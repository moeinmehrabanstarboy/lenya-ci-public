<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UserPreferences\UserPreferenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class UpdateDashboardLayoutPreferenceController extends Controller
{
    public function __invoke(
        Request $request,
        UserPreferenceService $preferences,
    ): RedirectResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $validated = $request->validate([
            'layout' => ['required', 'array:activeProfileId,profiles'],
            'layout.activeProfileId' => [
                'required',
                'string',
                'regex:/^(default|profile-[a-z0-9-]{1,40})$/',
            ],
            'layout.profiles' => [
                'required',
                'array',
                'min:1',
                'max:'.UserPreferenceService::DASHBOARD_LAYOUT_MAX_PROFILES,
            ],
            'layout.profiles.*' => ['required', 'array:id,name,order,hidden,spans'],
            'layout.profiles.*.id' => [
                'required',
                'string',
                'distinct',
                'regex:/^(default|profile-[a-z0-9-]{1,40})$/',
            ],
            'layout.profiles.*.name' => ['required', 'string', 'min:1', 'max:32'],
            'layout.profiles.*.order' => [
                'required',
                'array',
                'size:'.count(UserPreferenceService::DASHBOARD_LAYOUT_WIDGETS),
            ],
            'layout.profiles.*.order.*' => [
                'required',
                'string',
                Rule::in(UserPreferenceService::DASHBOARD_LAYOUT_WIDGETS),
            ],
            'layout.profiles.*.hidden' => [
                'present',
                'array',
                'max:'.count(UserPreferenceService::DASHBOARD_LAYOUT_HIDEABLE_WIDGETS),
            ],
            'layout.profiles.*.hidden.*' => [
                'required',
                'string',
                Rule::in(UserPreferenceService::DASHBOARD_LAYOUT_HIDEABLE_WIDGETS),
            ],
            'layout.profiles.*.spans' => [
                'sometimes',
                'array',
                'max:'.count(UserPreferenceService::DASHBOARD_LAYOUT_WIDGETS),
            ],
            'layout.profiles.*.spans.*' => [
                'required',
                'string',
                Rule::in(['half', 'full']),
            ],
        ]);

        foreach ($validated['layout']['profiles'] as $index => $profile) {
            if (count(array_unique($profile['order'])) !== count($profile['order'])) {
                throw ValidationException::withMessages([
                    "layout.profiles.{$index}.order" => __('validation.distinct', [
                        'attribute' => __('ترتیب کارت‌ها'),
                    ]),
                ]);
            }

            if (count(array_unique($profile['hidden'])) !== count($profile['hidden'])) {
                throw ValidationException::withMessages([
                    "layout.profiles.{$index}.hidden" => __('validation.distinct', [
                        'attribute' => __('کارت‌های پنهان'),
                    ]),
                ]);
            }

            foreach (array_keys($profile['spans'] ?? []) as $widgetId) {
                if (
                    ! is_string($widgetId)
                    || ! in_array($widgetId, UserPreferenceService::DASHBOARD_LAYOUT_WIDGETS, true)
                ) {
                    $field = "layout.profiles.{$index}.spans.".(string) $widgetId;

                    throw ValidationException::withMessages([
                        $field => __('validation.in', [
                            'attribute' => __('عرض کارت'),
                        ]),
                    ]);
                }
            }
        }

        $profiles = collect($validated['layout']['profiles']);
        if (
            ! $profiles->contains('id', 'default')
            || ! $profiles->contains('id', $validated['layout']['activeProfileId'])
            || $profiles->firstWhere('id', 'default')['name'] !== 'Default'
        ) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'layout' => 'پروفایل پیش‌فرض و پروفایل فعال باید معتبر باشند.',
            ]);
        }

        $preferences->update($user, [
            'dashboard_layout' => $validated['layout'],
        ]);

        return back()->with('status', 'dashboard-layout-updated');
    }
}
