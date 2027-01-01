<?php

use App\Http\Controllers\Settings\DashboardThemePreferenceController;
use App\Http\Controllers\Settings\NotificationSettingsController;
use App\Http\Controllers\Settings\PrivacySettingsController;
use App\Http\Controllers\Settings\ProductFeedbackController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\RecordNavigationShortcutUseController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\UpdateContextualHelpPreferenceController;
use App\Http\Controllers\Settings\UpdateDashboardLayoutPreferenceController;
use App\Http\Controllers\Settings\UpdateDensityPreferenceController;
use App\Http\Controllers\Settings\UpdateLocalePreferenceController;
use App\Http\Controllers\Settings\UpdateNavigationShortcutPinController;
use App\Http\Controllers\Settings\UpdateOnboardingStepController;
use App\Http\Controllers\Settings\UpdatePalettePreferenceController;
/* @chisel-password-confirmation */
use Illuminate\Auth\Middleware\RequirePassword;
/* @end-chisel-password-confirmation */
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');
    Route::get('settings/notifications', [NotificationSettingsController::class, 'edit'])->name('notifications.edit');
    Route::patch('settings/preferences/notifications', [NotificationSettingsController::class, 'update'])
        ->middleware('throttle:10,1')->name('notifications.preferences.update');
    Route::patch('settings/preferences/locale', UpdateLocalePreferenceController::class)
        ->middleware('throttle:10,1')
        ->name('settings.preferences.locale.update');
    Route::patch('settings/preferences/palette', UpdatePalettePreferenceController::class)
        ->middleware('throttle:20,1')
        ->name('settings.preferences.palette.update');

    Route::patch('settings/preferences/dashboard-background', [DashboardThemePreferenceController::class, 'update'])
        ->middleware('throttle:20,1')
        ->name('settings.preferences.dashboard-background.update');
    Route::post('settings/preferences/dashboard-background/unlock', [DashboardThemePreferenceController::class, 'unlock'])
        ->middleware('throttle:10,1')
        ->name('settings.preferences.dashboard-background.unlock');
    Route::patch('settings/preferences/density', UpdateDensityPreferenceController::class)
        ->middleware('throttle:20,1')
        ->name('settings.preferences.density.update');
    Route::patch('settings/preferences/contextual-help', UpdateContextualHelpPreferenceController::class)
        ->middleware('throttle:20,1')
        ->name('settings.preferences.contextual-help.update');
    Route::patch('settings/preferences/onboarding', UpdateOnboardingStepController::class)
        ->middleware('throttle:20,1')
        ->name('settings.preferences.onboarding.update');
    Route::patch('settings/preferences/dashboard-layout', UpdateDashboardLayoutPreferenceController::class)
        ->middleware('throttle:20,1')
        ->name('settings.preferences.dashboard-layout.update');
    Route::patch('settings/preferences/navigation-pin', UpdateNavigationShortcutPinController::class)
        ->middleware('throttle:30,1')
        ->name('settings.preferences.navigation-pin.update');
    Route::post('settings/preferences/navigation-use', RecordNavigationShortcutUseController::class)
        ->middleware('throttle:90,1')
        ->name('settings.preferences.navigation-use.store');
    Route::get('settings/privacy', [PrivacySettingsController::class, 'edit'])->name('privacy.edit');
    Route::get('settings/feedback', [ProductFeedbackController::class, 'edit'])->name('feedback.edit');
    Route::post('settings/feedback', [ProductFeedbackController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('feedback.store');
    Route::get('settings/privacy/export', [PrivacySettingsController::class, 'export'])
        ->middleware([RequirePassword::class, 'throttle:2,1'])
        ->name('privacy.export');
    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::get('settings/avatar', [ProfileController::class, 'editAvatar'])->name('profile.avatar.edit');
    Route::patch('settings/avatar', [ProfileController::class, 'updateAvatar'])
        ->middleware('throttle:10,1')
        ->name('profile.avatar.update');
    Route::patch('settings/profile', [ProfileController::class, 'update'])
        ->middleware('throttle:10,1')
        ->name('profile.update');
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])
        ->middleware('throttle:6,1')
        ->name('profile.destroy');
    Route::post('settings/profile/deletion-request', [ProfileController::class, 'requestDeletionReview'])
        ->middleware([RequirePassword::class, 'throttle:2,1'])
        ->name('profile.deletion-request.store');
    Route::delete('settings/profile/deletion-request', [ProfileController::class, 'cancelDeletionReview'])
        ->middleware([RequirePassword::class, 'throttle:5,1'])
        ->name('profile.deletion-request.cancel');
});

$verifiedSettingsMiddleware = ['auth'];

if (config('auth.email_verification_required', true)) {
    $verifiedSettingsMiddleware[] = 'verified';
}

Route::middleware($verifiedSettingsMiddleware)->group(function () {
    Route::get('settings/security', [SecurityController::class, 'edit'])
        /* @chisel-password-confirmation */
        ->middleware(RequirePassword::class)
        /* @end-chisel-password-confirmation */
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::delete('settings/sessions', [SecurityController::class, 'destroyAllSessions'])
        ->middleware('throttle:3,1')
        ->name('sessions.destroy-all');

    Route::delete('settings/sessions/{reference}', [SecurityController::class, 'destroySession'])
        ->where('reference', '[a-f0-9]{64}')
        ->middleware('throttle:10,1')
        ->name('sessions.destroy');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
});

/* @chisel-passkeys */
Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
/* @end-chisel-passkeys */
