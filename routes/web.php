<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\Tenancy\SwitchCurrentTenantController;

Route::get('/', LandingController::class)->name('home');

$dashboardMiddleware = app()->environment('local')
    ? ['auth']
    : ['auth', 'verified'];

Route::middleware($dashboardMiddleware)->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    Route::post('/tenant/switch', SwitchCurrentTenantController::class)
        ->name('tenant.switch');
});

require __DIR__.'/settings.php';