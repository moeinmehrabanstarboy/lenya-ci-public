<?php

use App\Http\Controllers\Workspaces\WorkspaceIntegrationHealthController;
use App\Http\Controllers\Workspaces\WorkspaceIntegrationCredentialsController;
use App\Http\Controllers\Workspaces\WorkspaceCommerceSettlementController;
use Illuminate\Support\Facades\Route;

Route::middleware($dashboardMiddleware)
    ->prefix('/workspaces/{workspace}/integrations')
    ->group(function (): void {
        Route::get('/health', [WorkspaceIntegrationHealthController::class, 'index'])
            ->middleware('throttle:60,1')
            ->name('workspaces.integrations.health');
        Route::get('/commerce-settlements', [WorkspaceCommerceSettlementController::class, 'index'])
            ->middleware('throttle:60,1')
            ->name('workspaces.integrations.commerce-settlements.index');
        Route::get('/commerce-settlements/{batch}', [WorkspaceCommerceSettlementController::class, 'show'])
            ->whereNumber('batch')
            ->middleware('throttle:60,1')
            ->name('workspaces.integrations.commerce-settlements.show');
        Route::get('/credentials', [WorkspaceIntegrationCredentialsController::class, 'index'])
            ->middleware('throttle:60,1')
            ->name('workspaces.integrations.credentials');
        Route::post('/credentials', [WorkspaceIntegrationCredentialsController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('workspaces.integrations.credentials.store');
        Route::delete('/credentials/{credential}', [WorkspaceIntegrationCredentialsController::class, 'revoke'])
            ->middleware('throttle:20,1')
            ->name('workspaces.integrations.credentials.revoke');
        Route::post('/commerce-settlements', [WorkspaceCommerceSettlementController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('workspaces.integrations.commerce-settlements.store');
        Route::post('/commerce-settlements/{batch}/lines/{line}/match-sale', [WorkspaceCommerceSettlementController::class, 'matchSaleLine'])
            ->middleware('throttle:30,1')
            ->name('workspaces.integrations.commerce-settlements.match-sale');
        Route::post('/commerce-settlements/{batch}/lines/{line}/match-refund', [WorkspaceCommerceSettlementController::class, 'matchCreditNoteRefundLine'])
            ->middleware('throttle:30,1')
            ->name('workspaces.integrations.commerce-settlements.match-refund');
        Route::post('/commerce-settlements/{batch}/bank-payout', [WorkspaceCommerceSettlementController::class, 'linkBankPayout'])
            ->middleware('throttle:30,1')
            ->name('workspaces.integrations.commerce-settlements.bank-payout');
        Route::post('/commerce-settlements/{batch}/lines/{line}/match-refund-record', [WorkspaceCommerceSettlementController::class, 'matchRefundRecordLine'])
            ->middleware('throttle:30,1')
            ->name('workspaces.integrations.commerce-settlements.match-refund-record');
    });
