<?php

use App\Http\Controllers\PersonalFinance\PersonalFinanceRecurringController;
use Illuminate\Support\Facades\Route;

Route::middleware([...$dashboardMiddleware, 'entitlement.personal-finance'])
    ->prefix('/personal-finance/recurring')
    ->group(function (): void {
        Route::get('/', [PersonalFinanceRecurringController::class, 'index'])
            ->name('personal-finance.recurring.index');
        Route::post('/', [PersonalFinanceRecurringController::class, 'store'])
            ->middleware('throttle:20,1')->name('personal-finance.recurring.store');

        Route::put('/{rule}', [PersonalFinanceRecurringController::class, 'update'])
            ->middleware('throttle:20,1')->name('personal-finance.recurring.update');
        Route::get('/{rule}/preview', [PersonalFinanceRecurringController::class, 'preview'])
            ->name('personal-finance.recurring.preview');
        Route::patch('/{rule}/status', [PersonalFinanceRecurringController::class, 'updateStatus'])
            ->middleware('throttle:20,1')->name('personal-finance.recurring.status');
        Route::patch('/{rule}/automatic-posting', [PersonalFinanceRecurringController::class, 'updateAutomaticPosting'])
            ->middleware('throttle:10,1')->name('personal-finance.recurring.automatic-posting');
        Route::patch('/notifications/{notification}/read', [PersonalFinanceRecurringController::class, 'markNotificationRead'])
            ->middleware('throttle:30,1')->name('personal-finance.recurring.notifications.read');
        Route::post('/{rule}/occurrences', [PersonalFinanceRecurringController::class, 'reviewOccurrence'])
            ->middleware('throttle:20,1')->name('personal-finance.recurring.occurrences.store');
    });
