<?php

use App\Http\Controllers\Workspaces\ApiTokenController;
use Illuminate\Support\Facades\Route;

Route::middleware([...$dashboardMiddleware, 'workspace.module:operations'])->prefix('/workspaces/{workspace}/api-tokens')->group(function (): void {
    Route::get('/', [ApiTokenController::class, 'index'])->name('workspaces.api-tokens.index');
    Route::post('/', [ApiTokenController::class, 'store'])->middleware('throttle:10,1')->name('workspaces.api-tokens.store');
    Route::delete('/{token}', [ApiTokenController::class, 'destroy'])->middleware('throttle:10,1')->name('workspaces.api-tokens.destroy');
});
