<?php

use App\Http\Controllers\Workspaces\WorkspaceIndustryWorkflowController;
use Illuminate\Support\Facades\Route;

Route::middleware([
    ...$dashboardMiddleware,
    \\App\\Http\\Middleware\\IndustryWorkflowDebugTrace::class,
    'workspace.module:industry_workflows',
])
    ->get('/workspaces/{workspace}/industry-workflows', [WorkspaceIndustryWorkflowController::class, 'workspaceEntry'])
    ->name('workspaces.industry-workflows.entry');

Route::middleware([...$dashboardMiddleware, 'workspace.module:industry_workflows'])
    ->prefix('/workspaces/{workspace}/branches/{branch}/industry-workflows')
    ->group(function (): void {
        Route::get('/', [WorkspaceIndustryWorkflowController::class, 'show'])
            ->name('workspaces.industry-workflows.show');
        Route::get('/reports', [WorkspaceIndustryWorkflowController::class, 'report'])
            ->name('workspaces.industry-workflows.reports');
        Route::get('/reports.csv', [WorkspaceIndustryWorkflowController::class, 'exportReport'])
            ->middleware('throttle:10,1')
            ->name('workspaces.industry-workflows.reports.export');
        Route::get('/reports/distribution-delivery-lines.csv', [WorkspaceIndustryWorkflowController::class, 'exportDistributionDeliveryLines'])
            ->middleware('throttle:10,1')
            ->name('workspaces.industry-workflows.distribution-delivery-lines.export');
        Route::get('/reports/distribution-fulfilment.csv', [WorkspaceIndustryWorkflowController::class, 'exportDistributionFulfilment'])
            ->middleware('throttle:10,1')
            ->name('workspaces.industry-workflows.distribution-fulfilment.export');
        Route::get('/reports/recycling-evidence.csv', [WorkspaceIndustryWorkflowController::class, 'exportRecyclingOperationalEvidence'])
            ->middleware('throttle:10,1')
            ->name('workspaces.industry-workflows.recycling-evidence.export');
        Route::get('/reports/bakery-evidence.csv', [WorkspaceIndustryWorkflowController::class, 'exportBakeryOperationalEvidence'])
            ->middleware('throttle:10,1')
            ->name('workspaces.industry-workflows.bakery-evidence.export');
        Route::get('/reports/wood-mdf-evidence.csv', [WorkspaceIndustryWorkflowController::class, 'exportWoodMdfOperationalEvidence'])
            ->middleware('throttle:10,1')
            ->name('workspaces.industry-workflows.wood-mdf-evidence.export');
        Route::get('/reports/medical-administration.csv', [WorkspaceIndustryWorkflowController::class, 'exportMedicalAdministrativeEvidence'])
            ->middleware('throttle:10,1')
            ->name('workspaces.industry-workflows.medical-administration.export');
        Route::get('/reports/beauty-evidence.csv', [WorkspaceIndustryWorkflowController::class, 'exportBeautyOperationalEvidence'])
            ->middleware('throttle:10,1')
            ->name('workspaces.industry-workflows.beauty-evidence.export');
        Route::get('/reports/insurance-evidence.csv', [WorkspaceIndustryWorkflowController::class, 'exportInsuranceOperationalEvidence'])
            ->middleware('throttle:10,1')
            ->name('workspaces.industry-workflows.insurance-evidence.export');
        Route::get('/reports/sports-evidence.csv', [WorkspaceIndustryWorkflowController::class, 'exportSportsOperationalEvidence'])
            ->middleware('throttle:10,1')
            ->name('workspaces.industry-workflows.sports-evidence.export');
        Route::get('/reports/auto-service-evidence.csv', [WorkspaceIndustryWorkflowController::class, 'exportAutoServiceOperationalEvidence'])
            ->middleware('throttle:10,1')
            ->name('workspaces.industry-workflows.auto-service-evidence.export');
        Route::get('/reports/after-sales-evidence.csv', [WorkspaceIndustryWorkflowController::class, 'exportAfterSalesOperationalEvidence'])
            ->middleware('throttle:10,1')
            ->name('workspaces.industry-workflows.after-sales-evidence.export');
        Route::post('/items', [WorkspaceIndustryWorkflowController::class, 'store'])
            ->middleware('throttle:hospitality-write')
            ->name('workspaces.industry-workflows.items.store');
        Route::patch('/items/{item}/details', [WorkspaceIndustryWorkflowController::class, 'updateDetails'])
            ->middleware('throttle:hospitality-write')
            ->name('workspaces.industry-workflows.items.update-details');
        Route::post('/items/{item}/delivery-lines', [WorkspaceIndustryWorkflowController::class, 'updateDeliveryLines'])
            ->middleware('throttle:hospitality-write')
            ->name('workspaces.industry-workflows.items.update-delivery-lines');
        Route::post('/items/{item}/collect-payment', [WorkspaceIndustryWorkflowController::class, 'collectDeliveryStopPayment'])
            ->middleware('throttle:10,1')
            ->name('workspaces.industry-workflows.items.collect-payment');
        Route::post('/auto-service/resources', [WorkspaceIndustryWorkflowController::class, 'storeAutoServiceResource'])
            ->middleware('throttle:10,1')
            ->name('workspaces.industry-workflows.auto-service.resources.store');
        Route::put('/auto-service/resources/{resource}/calendar', [WorkspaceIndustryWorkflowController::class, 'updateAutoServiceResourceCalendar'])
            ->whereNumber('resource')
            ->middleware('throttle:10,1')
            ->name('workspaces.industry-workflows.auto-service.resources.calendar');
        Route::post('/items/{item}/transition', [WorkspaceIndustryWorkflowController::class, 'transition'])
            ->middleware('throttle:hospitality-critical')
            ->name('workspaces.industry-workflows.items.transition');
    });
