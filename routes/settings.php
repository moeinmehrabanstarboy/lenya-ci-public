<?php

use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\TenantOwnershipController;
/* @chisel-password-confirmation */
use Illuminate\Auth\Middleware\RequirePassword;
/* @end-chisel-password-confirmation */
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');
    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])
        ->middleware('throttle:10,1')
        ->name('profile.update');
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])
        ->middleware('throttle:6,1')
        ->name('profile.destroy');
});

$verifiedSettingsMiddleware = ['auth'];

if (config('auth.email_verification_required', true)) {
    $verifiedSettingsMiddleware[] = 'verified';
}

Route::middleware($verifiedSettingsMiddleware)->group(function () {
    Route::get('settings/tenant-ownership', [TenantOwnershipController::class, 'index'])
        ->name('tenant-ownership.index');
    Route::get('settings/tenant-ownership/{transfer}/open', [TenantOwnershipController::class, 'open'])
        ->whereNumber('transfer')
        ->middleware('throttle:10,1')->name('tenant-ownership.open');
    Route::post('settings/tenant-ownership', [TenantOwnershipController::class, 'request'])
        ->middleware('throttle:5,1')->name('tenant-ownership.request');
    Route::post('settings/tenant-ownership/{transfer}/accept', [TenantOwnershipController::class, 'accept'])
        ->middleware('throttle:5,1')->name('tenant-ownership.accept');
    Route::post('settings/tenant-ownership/{transfer}/decline', [TenantOwnershipController::class, 'decline'])
        ->middleware('throttle:5,1')->name('tenant-ownership.decline');
    Route::post('settings/tenant-ownership/{transfer}/cancel', [TenantOwnershipController::class, 'cancel'])
        ->middleware('throttle:5,1')->name('tenant-ownership.cancel');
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
