<?php

use App\Http\Controllers\Workspaces\GamingCenterController;
use Illuminate\Support\Facades\Route;

Route::middleware([...$dashboardMiddleware, 'workspace.profile:commercial,gaming'])
    ->get('/workspaces/{workspace}/gaming', [GamingCenterController::class, 'workspaceEntry'])
    ->name('workspaces.gaming.entry');

Route::middleware([...$dashboardMiddleware, 'workspace.profile:commercial,gaming'])
    ->prefix('/workspaces/{workspace}/branches/{branch}/gaming')
    ->group(function (): void {
        Route::get('/', [GamingCenterController::class, 'show'])
            ->name('workspaces.gaming.show');

        Route::post('/tariffs', [GamingCenterController::class, 'storeTariff'])
            ->middleware('throttle:20,1')
            ->name('workspaces.gaming.tariffs.store');

        Route::post('/time-packages', [GamingCenterController::class, 'storeTimePackage'])
            ->middleware('throttle:20,1')->name('workspaces.gaming.time-packages.store');
        Route::post('/services', [GamingCenterController::class, 'storeCatalogService'])
            ->middleware('throttle:20,1')->name('workspaces.gaming.services.store');
        Route::post('/sessions/{session}/services', [GamingCenterController::class, 'addSessionService'])
            ->middleware('throttle:20,1')->name('workspaces.gaming.sessions.services.store');

        Route::put('/tariffs/{tariff}', [GamingCenterController::class, 'updateTariff'])
            ->middleware('throttle:20,1')
            ->name('workspaces.gaming.tariffs.update');

        Route::patch('/tariffs/{tariff}/status', [GamingCenterController::class, 'updateTariffStatus'])
            ->middleware('throttle:20,1')
            ->name('workspaces.gaming.tariffs.status');

        Route::get('/data', [GamingCenterController::class, 'index'])
            ->name('workspaces.gaming.data');

        Route::get('/reports/data', [GamingCenterController::class, 'reportsData'])
            ->name('workspaces.gaming.reports.data');

        Route::get('/sessions', [GamingCenterController::class, 'sessionsPage'])->name('workspaces.gaming.sessions');
        Route::get('/stations', [GamingCenterController::class, 'stationsPage'])->name('workspaces.gaming.stations');
        Route::get('/tariffs', [GamingCenterController::class, 'tariffsPage'])->name('workspaces.gaming.tariffs');

        Route::get('/reservations', [GamingCenterController::class, 'reservationsPage'])
            ->name('workspaces.gaming.reservations.page');
        Route::get('/reservations/data', [GamingCenterController::class, 'reservationsData'])
            ->name('workspaces.gaming.reservations.data');
        Route::post('/reservations', [GamingCenterController::class, 'storeReservation'])
            ->middleware('throttle:20,1')->name('workspaces.gaming.reservations.store');
        Route::post('/reservations/{reservation}/confirm', [GamingCenterController::class, 'confirmReservation'])
            ->middleware('throttle:20,1')->name('workspaces.gaming.reservations.confirm');
        Route::patch('/reservations/{reservation}/status', [GamingCenterController::class, 'transitionReservation'])
            ->middleware('throttle:20,1')->name('workspaces.gaming.reservations.status');

        Route::get('/waitlist', [GamingCenterController::class, 'waitlistPage'])
            ->name('workspaces.gaming.waitlist.page');
        Route::get('/waitlist/data', [GamingCenterController::class, 'waitlistData'])
            ->name('workspaces.gaming.waitlist.data');
        Route::post('/waitlist', [GamingCenterController::class, 'storeWaitlistEntry'])
            ->middleware('throttle:20,1')->name('workspaces.gaming.waitlist.store');
        Route::patch('/waitlist/{entry}/status', [GamingCenterController::class, 'transitionWaitlistEntry'])
            ->middleware('throttle:20,1')->name('workspaces.gaming.waitlist.status');

        Route::post('/stations', [GamingCenterController::class, 'storeStation'])
            ->middleware('throttle:20,1')
            ->name('workspaces.gaming.stations.store');

        Route::put('/stations/{station}', [GamingCenterController::class, 'updateStation'])
            ->middleware('throttle:20,1')
            ->name('workspaces.gaming.stations.update');

        Route::patch('/stations/{station}/status', [GamingCenterController::class, 'updateStationStatus'])
            ->middleware('throttle:20,1')
            ->name('workspaces.gaming.stations.status');

        Route::post('/stations/{station}/sessions', [GamingCenterController::class, 'startSession'])
            ->middleware('throttle:20,1')
            ->name('workspaces.gaming.sessions.start');

        Route::post('/sessions/{session}/settlement', [GamingCenterController::class, 'settleSession'])
            ->middleware('throttle:20,1')
            ->name('workspaces.gaming.sessions.settlement');
        Route::post('/sessions/{session}/bills/{bill}/payments', [GamingCenterController::class, 'paySessionBill'])
            ->middleware('throttle:20,1')->name('workspaces.gaming.sessions.bills.payments.store');

        Route::post('/sessions/{session}/result/corrections', [GamingCenterController::class, 'correctSessionResult'])
            ->middleware('throttle:10,1')
            ->name('workspaces.gaming.sessions.results.correct');

        Route::patch('/sessions/{session}/end', [GamingCenterController::class, 'endSession'])
            ->middleware('throttle:20,1')
            ->name('workspaces.gaming.sessions.end');
    });
