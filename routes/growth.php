<?php

use App\Http\Controllers\Growth\GrowthDashboardController;
use App\Http\Controllers\Growth\GrowthLandingPageController;
use App\Http\Controllers\Growth\GrowthLeadSubmissionController;
use App\Http\Controllers\Growth\GrowthTrackingController;
use App\Http\Middleware\EnsureGrowthPlatformAdmin;
use Illuminate\Support\Facades\Route;

Route::get('/solutions/{slug}', GrowthLandingPageController::class)
    ->where('slug', '[a-z0-9-]+')
    ->name('growth.landing.show');

Route::post('/growth/leads', [GrowthLeadSubmissionController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('growth.leads.store');

Route::post('/growth/experiments/{slug}/assign', GrowthExperimentAssignmentController::class)\n    ->where('slug', '[a-z0-9-]+')\n    ->middleware('throttle:60,1')\n    ->name('growth.experiments.assign');\n\nRoute::post('/growth/events', GrowthTrackingController::class)
    ->middleware('throttle:90,1')
    ->name('growth.events.store');

Route::prefix('admin/growth')
    ->name('admin.growth.')
    ->middleware(['auth', EnsureGrowthPlatformAdmin::class, 'throttle:120,1'])
    ->group(function (): void {
        Route::get('/', GrowthDashboardController::class)->name('dashboard');\n        Route::get('/leads', [GrowthLeadController::class, 'index'])->name('leads.index');\n        Route::get('/experiments', [GrowthExperimentController::class, 'index'])->name('experiments.index');\n        Route::post('/experiments', [GrowthExperimentController::class, 'store'])->middleware('throttle:10,1')->name('experiments.store');\n        Route::patch('/experiments/{experiment}/status', [GrowthExperimentController::class, 'updateStatus'])->middleware('throttle:20,1')->name('experiments.status');\n        Route::get('/experiments/{experiment}/report', [GrowthExperimentController::class, 'report'])->name('experiments.report');\n        Route::get('/demos', [GrowthDemoController::class, 'index'])->name('demos.index');\n        Route::post('/demos/{scenario}/run', [GrowthDemoController::class, 'run'])->middleware('throttle:20,1')->name('demos.run');\n        Route::get('/agent', fn () => \\Inertia\\Inertia::render('admin/growth/agent/index', ['prompt' => '', 'response' => null, 'runtime_status' => 'idle', 'data_window' => null]))->name('agent.index');\n        Route::post('/agent', GrowthMarketingAgentController::class)->middleware('throttle:10,1')->name('agent.ask');\n        Route::get('/content', [GrowthContentController::class, 'index'])->name('content.index');\n        Route::patch('/content/{page}', [GrowthContentController::class, 'update'])->middleware('throttle:20,1')->name('content.update');\n        Route::get('/content/{page}/preview', [GrowthContentController::class, 'preview'])->name('content.preview');\n        Route::get('/industries', [GrowthIndustryController::class, 'index'])->name('industries.index');\n        Route::patch('/industries/{industry}', [GrowthIndustryController::class, 'update'])->middleware('throttle:30,1')->name('industries.update');\n        Route::get('/campaigns', [GrowthCampaignController::class, 'index'])->name('campaigns.index');\n        Route::post('/campaigns', [GrowthCampaignController::class, 'store'])->middleware('throttle:10,1')->name('campaigns.store');\n        Route::patch('/campaigns/{campaign}/status', [GrowthCampaignController::class, 'updateStatus'])->middleware('throttle:20,1')->name('campaigns.status');\n        Route::patch('/leads/{lead}/stage', [GrowthLeadController::class, 'updateStage'])->middleware('throttle:30,1')->name('leads.stage');\n        Route::post('/leads/{lead}/notes', [GrowthLeadController::class, 'addNote'])->middleware('throttle:20,1')->name('leads.notes.store');
    });
