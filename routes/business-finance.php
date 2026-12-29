<?php

use App\Http\Controllers\Workspaces\BusinessFinancialIntegrationController;
use Illuminate\Support\Facades\Route;

Route::middleware([
    ...$dashboardMiddleware,
    'workspace.profile:commercial,store',
    'workspace.module:store',
    'workspace.module:operations',
    'workspace.module:finance',
])
    ->prefix('/workspaces/{workspace}/store')
    ->group(function (): void {
        Route::get('/purchase-payments', [BusinessFinancialIntegrationController::class, 'purchasePayments'])
            ->name('workspaces.store.purchase-payments.index');

        Route::post('/purchases/{order}/payments', [BusinessFinancialIntegrationController::class, 'recordPurchasePayment'])
            ->middleware('throttle:20,1')
            ->name('workspaces.store.purchase-payments.store');
    });
