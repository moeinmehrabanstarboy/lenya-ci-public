<?php

namespace App\Http\Controllers\PlatformAdmin;

use App\Http\Controllers\Controller;
use App\Models\PlatformBackgroundSetting;
use App\Support\Backgrounds\DashboardBackgroundConfiguration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class PlatformBackgroundController extends Controller
{
    public function edit(): Response
    {
        $setupRequired = ! Schema::hasTable('platform_background_settings');

        return Inertia::render('admin/growth/backgrounds/index', [
            'settings' => DashboardBackgroundConfiguration::current(),
            'defaults' => DashboardBackgroundConfiguration::defaults(),
            'presets' => DashboardBackgroundConfiguration::presets(),
            'setupRequired' => $setupRequired,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless(Schema::hasTable('platform_background_settings'), 503);

        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'preset' => ['required', 'string', Rule::in(['default', 'ink', 'purple', 'beach', 'custom'])],
            'colors' => ['required', 'array', 'min:2', 'max:6'],
            'colors.*' => ['required', 'string', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
            'speed' => ['required', 'numeric', 'between:0,2'],
            'scale' => ['required', 'numeric', 'between:0.25,3'],
            'distortion' => ['required', 'numeric', 'between:0,1'],
            'swirl' => ['required', 'numeric', 'between:0,1'],
            'grainMixer' => ['required', 'numeric', 'between:0,1'],
            'grainOverlay' => ['required', 'numeric', 'between:0,1'],
            'offsetX' => ['required', 'numeric', 'between:-1,1'],
            'offsetY' => ['required', 'numeric', 'between:-1,1'],
            'rotation' => ['required', 'numeric', 'between:-360,360'],
        ]);

        PlatformBackgroundSetting::query()->updateOrCreate(
            ['id' => 1],
            [
                'configuration' => DashboardBackgroundConfiguration::normalize($data),
                'updated_by' => $request->user()?->getKey(),
            ],
        );

        return back()->with('success', 'تنظیمات پس‌زمینه ذخیره شد.');
    }
}
