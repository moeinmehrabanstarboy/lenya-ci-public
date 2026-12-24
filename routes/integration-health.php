<?php

use App\Http\Controllers\Workspaces\WorkspaceIntegrationHealthController;
use App\Http\Controllers\Workspaces\WorkspaceIntegrationCredentialsController;
use Illuminate\Support\Facades\Route;

Route::middleware($dashboardMiddleware)
    ->prefix('/workspaces/{workspace}/integrations')
    ->group(function (): void {
        Route::get('/health', [WorkspaceIntegrationHealthController::class, 'index'])
            ->middleware('throttle:60,1')
            ->name('workspaces.integrations.health');
        Route::get('/credentials', [WorkspaceIntegrationCredentialsController::class, 'index'])
            ->middleware('throttle:60,1')
            ->name('workspaces.integrations.credentials');
        Route::post('/credentials', [WorkspaceIntegrationCredentialsController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('workspaces.integrations.credentials.store');
        Route::delete('/credentials/{credential}', [WorkspaceIntegrationCredentialsController::class, 'revoke'])
            ->middleware('throttle:20,1')
            ->name('workspaces.integrations.credentials.revoke');
    });
