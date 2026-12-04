<?php

use App\Http\Controllers\Workspaces\LoyaltyController;
use Illuminate\Support\Facades\Route;

Route::middleware($dashboardMiddleware)->prefix('/workspaces/{workspace}/loyalty')->group(function (): void {
    Route::get('/', [LoyaltyController::class, 'index'])->name('workspaces.loyalty.index');
    Route::patch('/program', [LoyaltyController::class, 'configure'])->middleware('throttle:10,1')->name('workspaces.loyalty.program.update');
    Route::post('/tiers', [LoyaltyController::class, 'storeTier'])->middleware('throttle:20,1')->name('workspaces.loyalty.tiers.store');
    Route::post('/memberships', [LoyaltyController::class, 'enroll'])->middleware('throttle:20,1')->name('workspaces.loyalty.memberships.store');
});
