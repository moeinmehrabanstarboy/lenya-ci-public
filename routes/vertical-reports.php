<?php

use App\Http\Controllers\Workspaces\VerticalOperationalReportController;
use Illuminate\Support\Facades\Route;

Route::middleware([...$dashboardMiddleware, 'workspace.profile:commercial,store'])
    ->get('/workspaces/{workspace}/store/reports', [VerticalOperationalReportController::class, 'store'])
    ->name('workspaces.store.reports');

Route::middleware([...$dashboardMiddleware, 'workspace.profile:commercial,restaurant'])
    ->get('/workspaces/{workspace}/branches/{branch}/restaurant/reports', [VerticalOperationalReportController::class, 'restaurant'])
    ->name('workspaces.restaurant.reports');

Route::middleware([...$dashboardMiddleware, 'workspace.profile:commercial,gaming'])
    ->get('/workspaces/{workspace}/branches/{branch}/gaming/reports', [VerticalOperationalReportController::class, 'gaming'])
    ->name('workspaces.gaming.reports');

Route::middleware([...$dashboardMiddleware, 'workspace.profile:commercial,hospitality'])
    ->get('/workspaces/{workspace}/branches/{branch}/hospitality/reports', [VerticalOperationalReportController::class, 'hospitality'])
    ->name('workspaces.hospitality.reports');
