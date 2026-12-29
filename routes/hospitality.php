<?php

use App\Http\Controllers\Workspaces\HospitalityController;
use Illuminate\Support\Facades\Route;

Route::middleware([...$dashboardMiddleware, 'workspace.profile:commercial,hospitality'])
    ->get('/workspaces/{workspace}/hospitality', [HospitalityController::class, 'workspaceEntry'])
    ->name('workspaces.hospitality.entry');

Route::middleware([...$dashboardMiddleware, 'workspace.profile:commercial,hospitality'])
    ->prefix('/workspaces/{workspace}/branches/{branch}/hospitality')
    ->group(function (): void {
        Route::get('/', [HospitalityController::class, 'show'])->name('workspaces.hospitality.show');
        Route::get('/data', [HospitalityController::class, 'data'])->name('workspaces.hospitality.data');
        Route::get('/availability', [HospitalityController::class, 'availability'])->name('workspaces.hospitality.availability');
        Route::get('/availability/calendar', [HospitalityController::class, 'availabilityCalendar'])->name('workspaces.hospitality.availability.calendar');

        // Dedicated operational subpages reuse the persisted, branch-scoped contract.
        Route::get('/reservations', [HospitalityController::class, 'reservationsPage'])
            ->name('workspaces.hospitality.reservations');
        Route::get('/reservations/new', [HospitalityController::class, 'reservationWizardPage'])
            ->name('workspaces.hospitality.reservations.create');
        Route::get('/folio', [HospitalityController::class, 'folioPage'])
            ->name('workspaces.hospitality.folio');
        Route::get('/housekeeping', [HospitalityController::class, 'housekeepingPage'])
            ->name('workspaces.hospitality.housekeeping');

        foreach (['rooms', 'room-types', 'rates', 'check-in'] as $section) {
            Route::get('/'.$section, [HospitalityController::class, 'show'])
                ->name('workspaces.hospitality.'.$section);
        }

        Route::post('/room-types', [HospitalityController::class, 'storeRoomType'])
            ->middleware('throttle:hospitality-write')->name('workspaces.hospitality.room-types.store');
        Route::post('/rooms', [HospitalityController::class, 'storeRoom'])
            ->middleware('throttle:hospitality-write')->name('workspaces.hospitality.rooms.store');
        Route::post('/rates', [HospitalityController::class, 'storeRate'])
            ->middleware('throttle:hospitality-write')->name('workspaces.hospitality.rates.store');

        Route::post('/reservations', [HospitalityController::class, 'storeReservation'])
            ->middleware('throttle:hospitality-write')->name('workspaces.hospitality.reservations.store');
        Route::patch('/reservations/{reservation}/dates', [HospitalityController::class, 'updateReservationDates'])
            ->middleware('throttle:hospitality-write')->name('workspaces.hospitality.reservations.dates');
        Route::post('/reservations/{reservation}/cancel', [HospitalityController::class, 'cancelReservation'])
            ->middleware('throttle:hospitality-critical')->name('workspaces.hospitality.reservations.cancel');
        Route::post('/reservations/{reservation}/deposit-refunds', [HospitalityController::class, 'refundReservationDeposit'])
            ->middleware('throttle:hospitality-critical')->name('workspaces.hospitality.reservations.deposit-refunds');
        Route::post('/reservations/{reservation}/check-in', [HospitalityController::class, 'checkIn'])
            ->middleware('throttle:hospitality-critical')->name('workspaces.hospitality.reservations.check-in');
        Route::post('/stays/{stay}/check-out', [HospitalityController::class, 'checkOut'])
            ->middleware('throttle:hospitality-critical')->name('workspaces.hospitality.stays.check-out');

        Route::post('/stays/{stay}/folio-items', [HospitalityController::class, 'addFolioItem'])
            ->middleware('throttle:hospitality-write')->name('workspaces.hospitality.folio-items.store');
        Route::post('/folios/{folio}/settlement', [HospitalityController::class, 'settleFolio'])
            ->middleware('throttle:hospitality-critical')->name('workspaces.hospitality.folios.settlement');

        Route::post('/housekeeping/tasks', [HospitalityController::class, 'storeHousekeepingTask'])
            ->middleware('throttle:hospitality-write')->name('workspaces.hospitality.housekeeping.store');

        Route::patch('/housekeeping/tasks/{task}/assignee', [HospitalityController::class, 'assignHousekeepingTask'])
            ->middleware('throttle:hospitality-write')->name('workspaces.hospitality.housekeeping.assignee');
        Route::patch('/housekeeping/tasks/{task}/status', [HospitalityController::class, 'transitionHousekeepingTask'])
            ->middleware('throttle:hospitality-write')->name('workspaces.hospitality.housekeeping.status');
    });
