<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Backgrounds\DashboardThemeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class DashboardThemePreferenceController extends Controller
{
    public function update(Request $request, DashboardThemeService $themes): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $data = $request->validate([
            'theme' => ['required', 'string', Rule::in(DashboardThemeService::themeKeys())],
        ]);

        $themes->select($user, $data['theme']);

        return back()->with('success', 'پوسته پس‌زمینه برای حساب شما ذخیره شد.');
    }

    public function unlock(Request $request, DashboardThemeService $themes): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $data = $request->validate([
            'theme' => ['required', 'string', Rule::in(DashboardThemeService::themeKeys())],
        ]);

        $themes->unlock($user, $data['theme']);

        return back()->with('success', 'پوسته با موفقیت برای حساب شما باز شد.');
    }
}
