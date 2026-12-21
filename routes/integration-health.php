<?php

use App\Http\Controllers\Workspaces\WorkspaceIntegrationHealthController;
use Illuminate\Support\Facades\Route;

Route::middleware($dashboardMiddleware)
    ->prefix('/workspaces/{workspace}/integrations')
    ->group(function (): void {
        Route::get('/health', [WorkspaceIntegrationHealthController::class, 'index'])
            ->middleware('throttle:60,1')
            ->name('workspaces.integrations.health');
    });
