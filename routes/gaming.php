<?php

use App\Http\Controllers\Workspaces\GamingCenterController;
use Illuminate\Support\Facades\Route;

Route::middleware($dashboardMiddleware)
    ->prefix('/workspaces/{workspace}/branches/{branch}/gaming')
    ->group(function (): void {
        Route::get('/', [GamingCenterController::class, 'show'])
            ->name('workspaces.gaming.show');

        Route::post('/tariffs', [GamingCenterController::class, 'storeTariff'])
            ->middleware('throttle:20,1')
            ->name('workspaces.gaming.tariffs.store');

        Route::get('/data', [GamingCenterController::class, 'index'])
            ->name('workspaces.gaming.data');

        Route::post('/stations', [GamingCenterController::class, 'storeStation'])
            ->middleware('throttle:20,1')
            ->name('workspaces.gaming.stations.store');

        Route::patch('/stations/{station}/status', [GamingCenterController::class, 'updateStationStatus'])
            ->middleware('throttle:20,1')
            ->name('workspaces.gaming.stations.status');

        Route::post('/stations/{station}/sessions', [GamingCenterController::class, 'startSession'])
            ->middleware('throttle:20,1')
            ->name('workspaces.gaming.sessions.start');

        Route::post('/sessions/{session}/settlement', [GamingCenterController::class, 'settleSession'])
            ->middleware('throttle:20,1')
            ->name('workspaces.gaming.sessions.settlement');

        Route::patch('/sessions/{session}/end', [GamingCenterController::class, 'endSession'])
            ->middleware('throttle:20,1')
            ->name('workspaces.gaming.sessions.end');
    });
