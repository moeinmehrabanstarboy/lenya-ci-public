<?php

use App\Http\Controllers\Workspaces\WorkspaceRentalController;
use Illuminate\Support\Facades\Route;

Route::middleware([...$dashboardMiddleware, 'workspace.profile:commercial,rental'])
    ->get('/workspaces/{workspace}/rental', [WorkspaceRentalController::class, 'workspaceEntry'])
    ->name('workspaces.rental.entry');

Route::middleware([...$dashboardMiddleware, 'workspace.profile:commercial,rental'])
    ->prefix('/workspaces/{workspace}/branches/{branch}/rental')
    ->group(function (): void {
        Route::get('/', [WorkspaceRentalController::class, 'show'])->name('workspaces.rental.show');
        Route::get('/assets', [WorkspaceRentalController::class, 'assets'])->name('workspaces.rental.assets');
        Route::get('/bookings', [WorkspaceRentalController::class, 'bookings'])->name('workspaces.rental.bookings');
        Route::get('/calendar', [WorkspaceRentalController::class, 'calendar'])->name('workspaces.rental.calendar');
        Route::get('/contracts', [WorkspaceRentalController::class, 'contracts'])->name('workspaces.rental.contracts');
        Route::get('/maintenance', [WorkspaceRentalController::class, 'maintenance'])->name('workspaces.rental.maintenance');
        Route::get('/reports/overdue-contracts.csv', [WorkspaceRentalController::class, 'exportOverdueContracts'])
            ->middleware('throttle:10,1')->name('workspaces.rental.reports.overdue-contracts.export');
        Route::get('/reports/upcoming-returns.csv', [WorkspaceRentalController::class, 'exportUpcomingContracts'])
            ->middleware('throttle:10,1')->name('workspaces.rental.reports.upcoming-returns.export');
        Route::get('/reports/contracts.csv', [WorkspaceRentalController::class, 'exportContracts'])
            ->middleware('throttle:10,1')->name('workspaces.rental.reports.contracts.export');
        Route::get('/reports/utilization.csv', [WorkspaceRentalController::class, 'exportUtilization'])
            ->middleware('throttle:10,1')->name('workspaces.rental.reports.utilization.export');
        Route::get('/reports/maintenance.csv', [WorkspaceRentalController::class, 'exportMaintenance'])
            ->middleware('throttle:10,1')->name('workspaces.rental.reports.maintenance.export');
        Route::get('/contracts/{contract}/print', [WorkspaceRentalController::class, 'printContract'])
            ->whereNumber('contract')->name('workspaces.rental.contracts.print');
        Route::post('/maintenance', [WorkspaceRentalController::class, 'storeMaintenance'])->middleware('throttle:hospitality-write')->name('workspaces.rental.maintenance.store');
        Route::patch('/maintenance/{maintenanceRecord}', [WorkspaceRentalController::class, 'updateMaintenance'])->middleware('throttle:hospitality-write')->name('workspaces.rental.maintenance.update');
        Route::patch('/maintenance/{maintenanceRecord}/status', [WorkspaceRentalController::class, 'transitionMaintenance'])->middleware('throttle:hospitality-critical')->name('workspaces.rental.maintenance.status');

        Route::post('/assets', [WorkspaceRentalController::class, 'storeAsset'])
            ->middleware('throttle:hospitality-write')->name('workspaces.rental.assets.store');
        Route::patch('/assets/{asset}', [WorkspaceRentalController::class, 'updateAsset'])
            ->middleware('throttle:hospitality-write')->name('workspaces.rental.assets.update');
        Route::patch('/assets/{asset}/status', [WorkspaceRentalController::class, 'transitionAsset'])
            ->middleware('throttle:hospitality-critical')->name('workspaces.rental.assets.status');
        Route::post('/assets/{asset}/transfer', [WorkspaceRentalController::class, 'transferAsset'])
            ->middleware('throttle:hospitality-write')->name('workspaces.rental.assets.transfer');

        Route::post('/bookings', [WorkspaceRentalController::class, 'storeBooking'])
            ->middleware('throttle:hospitality-write')->name('workspaces.rental.bookings.store');
        Route::post('/bookings/{booking}/cancel', [WorkspaceRentalController::class, 'cancelBooking'])
            ->middleware('throttle:hospitality-critical')->name('workspaces.rental.bookings.cancel');
        Route::post('/bookings/{booking}/handover', [WorkspaceRentalController::class, 'handover'])
            ->middleware('throttle:hospitality-critical')->name('workspaces.rental.bookings.handover');

        Route::post('/contracts/{contract}/return', [WorkspaceRentalController::class, 'returnContract'])
            ->middleware('throttle:hospitality-critical')->name('workspaces.rental.contracts.return');
        Route::post('/contracts/{contract}/deposit-refunds', [WorkspaceRentalController::class, 'refundDeposit'])
            ->middleware('throttle:hospitality-critical')->name('workspaces.rental.contracts.deposit-refunds');
        Route::post('/contracts/{contract}/payments', [WorkspaceRentalController::class, 'receiveBalance'])
            ->middleware('throttle:hospitality-critical')->name('workspaces.rental.contracts.payments');
    });
