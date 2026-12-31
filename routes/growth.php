<?php

use App\Http\Controllers\Growth\GrowthCampaignController;
use App\Http\Controllers\Growth\GrowthContentController;
use App\Http\Controllers\Growth\GrowthDashboardController;
use App\Http\Controllers\Growth\GrowthDemoController;
use App\Http\Controllers\Growth\GrowthExperimentAssignmentController;
use App\Http\Controllers\Growth\GrowthExperimentController;
use App\Http\Controllers\Growth\GrowthIndustryController;
use App\Http\Controllers\Growth\GrowthLandingPageController;
use App\Http\Controllers\Growth\GrowthLeadController;
use App\Http\Controllers\Growth\GrowthLeadConversionController;
use App\Http\Controllers\Growth\GrowthLeadSubmissionController;
use App\Http\Controllers\Growth\GrowthMarketingAgentController;
use App\Http\Controllers\Growth\GrowthMediaController;
use App\Http\Controllers\Growth\GrowthPlanCatalogController;
use App\Http\Controllers\Growth\GrowthTrackingController;
use App\Http\Controllers\Growth\LenyaClubAdminController;
use App\Http\Controllers\Growth\PlatformAnnouncementController;
use App\Http\Controllers\Growth\PlatformArticleAdminController;
use App\Http\Controllers\Growth\PlatformMissionsAdminController;
use App\Http\Controllers\Growth\PublicArticleController;
use App\Http\Controllers\PlatformAdmin\AccountDeletionRequestController;
use App\Http\Controllers\PlatformAdmin\PlatformAdminDashboardController;
use App\Http\Controllers\PlatformAdmin\PlatformIntelligenceController;
use App\Http\Controllers\PlatformAdmin\PlatformIntelligenceEventController;
use App\Http\Controllers\PlatformAdmin\PlatformBackgroundController;
use App\Http\Middleware\EnsureGrowthPlatformAdmin;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/articles', [PublicArticleController::class, 'index'])->name('articles.index');
Route::get('/articles/{slug}/cover', [PublicArticleController::class, 'legacyCover'])
    ->where('slug', '[a-z0-9][a-z0-9-]*')
    ->middleware('throttle:120,1')
    ->name('articles.cover');
Route::get('/articles/{slug}', [PublicArticleController::class, 'show'])
    ->where('slug', '[a-z0-9][a-z0-9-]*')
    ->name('articles.show');

Route::get('/solutions/{slug}', GrowthLandingPageController::class)
    ->where('slug', '[a-z0-9-]+')
    ->name('growth.landing.show');

Route::get('/growth/media/{asset}/published-preview', [GrowthMediaController::class, 'publicPreview'])
    ->whereNumber('asset')
    ->middleware('throttle:120,1')
    ->name('growth.media.public');

Route::post('/growth/leads', [GrowthLeadSubmissionController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('growth.leads.store');

Route::post('/growth/experiments/{slug}/assign', GrowthExperimentAssignmentController::class)
    ->where('slug', '[a-z0-9-]+')
    ->middleware('throttle:60,1')
    ->name('growth.experiments.assign');

Route::post('/growth/events', GrowthTrackingController::class)
    ->middleware('throttle:90,1')
    ->name('growth.events.store');

// Authenticated product telemetry is deliberately separate from public Growth acquisition tracking.
Route::post('/intelligence/events', PlatformIntelligenceEventController::class)
    ->middleware(['auth', 'throttle:90,1'])
    ->name('intelligence.events.store');

// This global overview is platform-scoped, not tied to the active tenant or workspace.
Route::get('/admin', PlatformAdminDashboardController::class)
    ->middleware(['auth', EnsureGrowthPlatformAdmin::class, 'throttle:growth-admin'])
    ->name('admin.dashboard');

Route::get('/admin/intelligence/{section}/export', [PlatformIntelligenceController::class, 'export'])
    ->where('section', 'overview|behavior|needs|products|growth|flame|health|opportunities|personalization|feedback|trends|experiments|reports')
    ->middleware(['auth', EnsureGrowthPlatformAdmin::class, 'throttle:growth-admin'])
    ->name('admin.intelligence.export');

Route::get('/admin/intelligence/{section?}', PlatformIntelligenceController::class)
    ->where('section', 'overview|customers|behavior|needs|products|growth|flame|health|opportunities|personalization|feedback|trends|experiments|privacy|reports')
    ->middleware(['auth', EnsureGrowthPlatformAdmin::class, 'throttle:growth-admin'])
    ->name('admin.intelligence');

Route::get('/admin/intelligence/customers/{userId}', [PlatformIntelligenceController::class, 'customer'])
    ->whereNumber('userId')
    ->middleware(['auth', EnsureGrowthPlatformAdmin::class, 'throttle:growth-admin'])
    ->name('admin.intelligence.customers.show');

Route::get('/admin/account-deletion-requests', [AccountDeletionRequestController::class, 'index'])
    ->middleware(['auth', EnsureGrowthPlatformAdmin::class, 'throttle:growth-admin'])
    ->name('admin.account-deletion-requests.index');
Route::patch('/admin/account-deletion-requests/{deletionRequest}', [AccountDeletionRequestController::class, 'review'])
    ->whereNumber('deletionRequest')
    ->middleware(['auth', EnsureGrowthPlatformAdmin::class, 'throttle:growth-admin'])
    ->name('admin.account-deletion-requests.review');

Route::prefix('admin/growth')
    ->name('admin.growth.')
    ->middleware(['auth', EnsureGrowthPlatformAdmin::class, 'throttle:growth-admin'])
    ->group(function (): void {
        Route::get('/', GrowthDashboardController::class)->name('dashboard');

        Route::get('/backgrounds', [PlatformBackgroundController::class, 'edit'])->name('backgrounds.index');
        Route::patch('/backgrounds', [PlatformBackgroundController::class, 'update'])->middleware('throttle:10,1')->name('backgrounds.update');

        Route::get('/announcements', [PlatformAnnouncementController::class, 'index'])->name('announcements.index');
        Route::get('/articles', [PlatformArticleAdminController::class, 'index'])->name('articles.index');
        Route::post('/articles/media', [PlatformArticleAdminController::class, 'uploadMedia'])->middleware('throttle:20,1')->name('articles.media.store');
        Route::get('/articles/{article}/preview', [PlatformArticleAdminController::class, 'preview'])->whereNumber('article')->middleware('throttle:60,1')->name('articles.preview');
        Route::get('/articles/{article}/cover', [PlatformArticleAdminController::class, 'cover'])->whereNumber('article')->middleware('throttle:120,1')->name('articles.cover');
        Route::get('/articles/{article}/revisions', [PlatformArticleAdminController::class, 'revisions'])->whereNumber('article')->name('articles.revisions');
        Route::post('/articles/{article}/revisions/{revision}/restore', [PlatformArticleAdminController::class, 'restoreRevision'])->whereNumber('article')->whereNumber('revision')->middleware('throttle:10,1')->name('articles.revisions.restore');
        Route::post('/articles', [PlatformArticleAdminController::class, 'store'])->middleware('throttle:10,1')->name('articles.store');
        Route::patch('/articles/{article}/autosave', [PlatformArticleAdminController::class, 'autosaveDraft'])->whereNumber('article')->middleware('throttle:60,1')->name('articles.autosave');
        Route::patch('/articles/{article}/status', [PlatformArticleAdminController::class, 'updateStatus'])->whereNumber('article')->middleware('throttle:20,1')->name('articles.status');
        Route::patch('/articles/{article}', [PlatformArticleAdminController::class, 'update'])->whereNumber('article')->middleware('throttle:10,1')->name('articles.update');

        Route::post('/announcements', [PlatformAnnouncementController::class, 'store'])->middleware('throttle:5,1')->name('announcements.store');

        Route::get('/plans', [GrowthPlanCatalogController::class, 'index'])->name('plans.index');
        Route::patch('/plans/{plan}/quotas', [GrowthPlanCatalogController::class, 'update'])
            ->whereNumber('plan')
            ->middleware('throttle:10,1')
            ->name('plans.update');
        Route::patch('/plans/{plan}/storage', [GrowthPlanCatalogController::class, 'updateStorageQuota'])
            ->whereNumber('plan')
            ->middleware('throttle:10,1')
            ->name('plans.storage');
        Route::patch('/plans/tenants/{tenant}/storage', [GrowthPlanCatalogController::class, 'updateTenantStorageQuota'])
            ->whereNumber('tenant')
            ->middleware('throttle:10,1')
            ->name('plans.tenants.storage');
        Route::patch('/plans/{plan}/commercial', [GrowthPlanCatalogController::class, 'updateCommercial'])
            ->whereNumber('plan')
            ->middleware('throttle:10,1')
            ->name('plans.commercial.update');
        Route::get('/leads', [GrowthLeadController::class, 'index'])->name('leads.index');
        Route::get('/experiments', [GrowthExperimentController::class, 'index'])->name('experiments.index');
        Route::post('/experiments', [GrowthExperimentController::class, 'store'])->middleware('throttle:10,1')->name('experiments.store');
        Route::patch('/experiments/{experiment}/status', [GrowthExperimentController::class, 'updateStatus'])->middleware('throttle:20,1')->name('experiments.status');
        Route::get('/experiments/{experiment}/report', [GrowthExperimentController::class, 'report'])->name('experiments.report');
        Route::get('/demos', [GrowthDemoController::class, 'index'])->name('demos.index');
        Route::get('/demos/{scenario}/run', [GrowthDemoController::class, 'redirectGetRun'])->name('demos.run.get');
        Route::post('/demos/{scenario}/run', [GrowthDemoController::class, 'run'])->middleware('throttle:20,1')->name('demos.run');
        Route::get('/agent', fn () => Inertia::render('admin/growth/agent/index', ['prompt' => '', 'response' => null, 'runtime_status' => 'idle', 'data_window' => null]))->name('agent.index');
        Route::post('/agent', GrowthMarketingAgentController::class)->middleware('throttle:10,1')->name('agent.ask');
        Route::get('/media', [GrowthMediaController::class, 'index'])->name('media.index');
        Route::post('/media', [GrowthMediaController::class, 'store'])->middleware('throttle:10,1')->name('media.store');
        Route::patch('/media/{asset}', [GrowthMediaController::class, 'update'])->middleware('throttle:20,1')->name('media.update');
        Route::get('/media/{asset}/preview', [GrowthMediaController::class, 'preview'])->middleware('throttle:60,1')->name('media.preview');
        Route::get('/media/{asset}/download', [GrowthMediaController::class, 'download'])->middleware('throttle:30,1')->name('media.download');
        Route::delete('/media/{asset}', [GrowthMediaController::class, 'destroy'])->middleware('throttle:10,1')->name('media.destroy');
        Route::get('/content', [GrowthContentController::class, 'index'])->name('content.index');
        Route::patch('/content/{page}', [GrowthContentController::class, 'update'])->middleware('throttle:20,1')->name('content.update');
        Route::get('/content/{page}/versions', [GrowthContentController::class, 'versions'])->name('content.versions');
        Route::post('/content/{page}/versions/{version}/restore', [GrowthContentController::class, 'restoreVersion'])->middleware('throttle:10,1')->name('content.versions.restore');
        Route::post('/content/{page}/versions/{version}/submit', [GrowthContentController::class, 'submitVersion'])->middleware('throttle:growth-content-submit')->name('content.versions.submit');
        Route::patch('/content/{page}/versions/{version}/review', [GrowthContentController::class, 'reviewVersion'])->middleware('throttle:growth-content-review')->name('content.versions.review');
        Route::get('/content/{page}/preview', [GrowthContentController::class, 'preview'])->name('content.preview');
        Route::get('/content/{page}/artifacts/{format}', [GrowthContentController::class, 'artifact'])
            ->where('format', 'poster|catalog')
            ->name('content.artifacts.show');
        Route::get('/industries', [GrowthIndustryController::class, 'index'])->name('industries.index');
        Route::patch('/industries/{industry}', [GrowthIndustryController::class, 'update'])->middleware('throttle:30,1')->name('industries.update');
        Route::get('/campaigns', [GrowthCampaignController::class, 'index'])->name('campaigns.index');
        Route::post('/campaigns', [GrowthCampaignController::class, 'store'])->middleware('throttle:10,1')->name('campaigns.store');
        Route::post('/campaigns/{campaign}/spends', [GrowthCampaignController::class, 'recordSpend'])->middleware('throttle:20,1')->name('campaigns.spends.store');
        Route::post('/campaigns/{campaign}/spends/{spend}/receipts', [GrowthCampaignController::class, 'uploadSpendReceipt'])->middleware('throttle:10,1')->name('campaigns.spends.receipts.store');
        Route::get('/campaigns/{campaign}/spends/{spend}/receipts/{receipt}/download', [GrowthCampaignController::class, 'downloadSpendReceipt'])->middleware('throttle:30,1')->name('campaigns.spends.receipts.download');
        Route::post('/campaigns/{campaign}/spends/{spend}/reversals', [GrowthCampaignController::class, 'reverseSpend'])->middleware('throttle:20,1')->name('campaigns.spends.reversals.store');
        Route::patch('/campaigns/{campaign}/status', [GrowthCampaignController::class, 'updateStatus'])->middleware('throttle:20,1')->name('campaigns.status');
        Route::post('/leads/{lead}/conversions', [GrowthLeadConversionController::class, 'store'])->middleware('throttle:growth-conversion-record')->name('leads.conversions.store');
        Route::post('/leads/{lead}/conversions/{conversion}/reversals', [GrowthLeadConversionController::class, 'reverse'])->middleware('throttle:growth-conversion-reversal')->name('leads.conversions.reversals.store');
        Route::post('/leads/bulk', [GrowthLeadController::class, 'bulkUpdate'])->middleware('throttle:30,1')->name('leads.bulk');
        Route::patch('/leads/{lead}/assignment', [GrowthLeadController::class, 'assign'])->middleware('throttle:30,1')->name('leads.assignment');
        Route::patch('/leads/{lead}/follow-up', [GrowthLeadController::class, 'scheduleFollowUp'])->middleware('throttle:30,1')->name('leads.follow-up');
        Route::post('/leads/{lead}/follow-up/complete', [GrowthLeadController::class, 'completeFollowUp'])->middleware('throttle:30,1')->name('leads.follow-up.complete');
        Route::post('/leads/reminders/{notification}/read', [GrowthLeadController::class, 'markReminderRead'])->middleware('throttle:30,1')->name('leads.reminders.read');
        Route::patch('/leads/{lead}/stage', [GrowthLeadController::class, 'updateStage'])->middleware('throttle:30,1')->name('leads.stage');
        Route::post('/leads/{lead}/notes', [GrowthLeadController::class, 'addNote'])->middleware('throttle:20,1')->name('leads.notes.store');

        Route::get('/club', [LenyaClubAdminController::class, 'index'])->name('club.index');
        Route::post('/club/levels', [LenyaClubAdminController::class, 'storeLevel'])->middleware('throttle:10,1')->name('club.levels.store');
        Route::patch('/club/levels/{level}', [LenyaClubAdminController::class, 'updateLevel'])->whereNumber('level')->middleware('throttle:20,1')->name('club.levels.update');
        Route::patch('/club/settings', [LenyaClubAdminController::class, 'updateSettings'])->middleware('throttle:10,1')->name('club.settings.update');
        Route::post('/club/badges', [LenyaClubAdminController::class, 'storeBadge'])->middleware('throttle:10,1')->name('club.badges.store');
        Route::patch('/club/badges/{badge}', [LenyaClubAdminController::class, 'updateBadge'])->whereNumber('badge')->middleware('throttle:20,1')->name('club.badges.update');
        Route::post('/club/game-scenarios', [LenyaClubAdminController::class, 'storeGameScenario'])->middleware('throttle:10,1')->name('club.game-scenarios.store');
        Route::patch('/club/game-scenarios/{scenario}', [LenyaClubAdminController::class, 'updateGameScenario'])->whereNumber('scenario')->middleware('throttle:20,1')->name('club.game-scenarios.update');
        Route::post('/club/poster-templates', [LenyaClubAdminController::class, 'storePosterTemplate'])->middleware('throttle:10,1')->name('club.poster-templates.store');
        Route::patch('/club/poster-templates/{template}', [LenyaClubAdminController::class, 'updatePosterTemplate'])->whereNumber('template')->middleware('throttle:20,1')->name('club.poster-templates.update');

        Route::get('/missions', [PlatformMissionsAdminController::class, 'index'])->name('missions.index');
        Route::post('/missions', [PlatformMissionsAdminController::class, 'storeMission'])->middleware('throttle:10,1')->name('missions.store');
        Route::patch('/missions/{mission}', [PlatformMissionsAdminController::class, 'updateMission'])->whereNumber('mission')->middleware('throttle:20,1')->name('missions.update');
        Route::patch('/missions/{mission}/status', [PlatformMissionsAdminController::class, 'missionStatus'])->whereNumber('mission')->middleware('throttle:20,1')->name('missions.status');
        Route::patch('/missions/submissions/{submission}/review', [PlatformMissionsAdminController::class, 'review'])->whereNumber('submission')->middleware('throttle:30,1')->name('missions.submissions.review');
        Route::get('/missions/submissions/{submission}/evidence', [PlatformMissionsAdminController::class, 'downloadEvidence'])->whereNumber('submission')->middleware('throttle:20,1')->name('missions.submissions.evidence');
        Route::get('/missions/users', [PlatformMissionsAdminController::class, 'users'])->name('missions.users.index');
        Route::get('/missions/users/{user}', [PlatformMissionsAdminController::class, 'userDetail'])->whereNumber('user')->name('missions.users.show');
        Route::post('/missions/users/{user}/points', [PlatformMissionsAdminController::class, 'adjustPoints'])->whereNumber('user')->middleware('throttle:10,1')->name('missions.users.points');
        Route::post('/rewards', [PlatformMissionsAdminController::class, 'storeReward'])->middleware('throttle:10,1')->name('rewards.store');
        Route::patch('/rewards/{reward}', [PlatformMissionsAdminController::class, 'updateReward'])->whereNumber('reward')->middleware('throttle:20,1')->name('rewards.update');
        Route::patch('/rewards/{reward}/status', [PlatformMissionsAdminController::class, 'updateRewardStatus'])->whereNumber('reward')->middleware('throttle:20,1')->name('rewards.status');
    });
