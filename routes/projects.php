<?php

use App\Http\Controllers\Projects\ProjectAccountingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'tenant.current', 'workspace.profile:contracting,projects'])
    ->prefix('workspaces/{workspace}/projects')
    ->name('workspaces.projects.')
    ->group(function (): void {
        Route::get('/', [ProjectAccountingController::class, 'index'])->name('index');
        Route::get('/export', [ProjectAccountingController::class, 'exportSelected'])->name('export');
        Route::get('/reports/period', [ProjectAccountingController::class, 'periodReport'])->name('reports.period');
        Route::get('/{project}', [ProjectAccountingController::class, 'dashboard'])->whereNumber('project')->name('show');

        Route::post('/', [ProjectAccountingController::class, 'createProject'])->name('store');
        Route::post('/{project}/contracts', [ProjectAccountingController::class, 'createContract'])->whereNumber('project')->name('contracts.store');
        Route::post('/contracts/{contract}/revisions', [ProjectAccountingController::class, 'createContractRevision'])->whereNumber('contract')->name('contracts.revisions.store');
        Route::post('/contract-revisions/{revision}/approve', [ProjectAccountingController::class, 'approveContractRevision'])->whereNumber('revision')->name('contracts.revisions.approve');
        Route::post('/contract-revisions/{revision}/cancel', [ProjectAccountingController::class, 'cancelContractRevision'])->whereNumber('revision')->name('contracts.revisions.cancel');
        Route::post('/contracts/{contract}/guarantees', [ProjectAccountingController::class, 'issueContractGuarantee'])
            ->whereNumber('contract')->name('contracts.guarantees.store');
        Route::post('/guarantees/{guarantee}/release', [ProjectAccountingController::class, 'releaseContractGuarantee'])
            ->whereNumber('guarantee')->name('guarantees.release');

        Route::post('/{project}/wbs-revisions', [ProjectAccountingController::class, 'createWbsRevision'])->whereNumber('project')->name('wbs-revisions.store');
        Route::post('/wbs-revisions/{revision}/cancel', [ProjectAccountingController::class, 'cancelWbsRevision'])->whereNumber('revision')->name('wbs-revisions.cancel');
        Route::post('/{project}/stages', [ProjectAccountingController::class, 'createStage'])->whereNumber('project')->name('stages.store');
        Route::post('/{project}/stages/approve-weights', [ProjectAccountingController::class, 'approveStageWeights'])->whereNumber('project')->name('stages.approve-weights');
        Route::patch('/{project}/stages/{stage}', [ProjectAccountingController::class, 'updateStage'])->whereNumber('project')->whereNumber('stage')->name('stages.update');
        Route::patch('/{project}/stages/{stage}/assignee', [ProjectAccountingController::class, 'assignStage'])->whereNumber('project')->whereNumber('stage')->name('stages.assignee.update');
        Route::post('/{project}/progress', [ProjectAccountingController::class, 'submitProgress'])->whereNumber('project')->name('progress.store');
        Route::post('/progress-reports/{report}/approve', [ProjectAccountingController::class, 'approveProgress'])->whereNumber('report')->name('progress.approve');
        Route::post('/progress-reports/{report}/reject', [ProjectAccountingController::class, 'rejectProgress'])->whereNumber('report')->name('progress.reject');
        Route::post('/{project}/daily-logs', [ProjectAccountingController::class, 'createDailyLog'])->whereNumber('project')->name('daily-logs.store');

        Route::post('/{project}/transactions', [ProjectAccountingController::class, 'recordTransaction'])->whereNumber('project')->name('transactions.store');
        Route::post('/{project}/ledger-entries/{entry}/allocate', [ProjectAccountingController::class, 'allocateLedgerEntry'])
            ->whereNumber('project')->whereNumber('entry')->name('ledger-entries.allocate');

        Route::post('/{project}/contracts/{contract}/valuations', [ProjectAccountingController::class, 'createValuation'])
            ->whereNumber('project')->whereNumber('contract')->name('valuations.store');
        Route::post('/valuations/{valuation}/approve', [ProjectAccountingController::class, 'approveValuation'])->whereNumber('valuation')->name('valuations.approve');
        Route::post('/valuations/{valuation}/cancel', [ProjectAccountingController::class, 'cancelValuationDraft'])->whereNumber('valuation')->name('valuations.cancel');
        Route::post('/valuations/{valuation}/settlements', [ProjectAccountingController::class, 'settleValuation'])->whereNumber('valuation')->name('valuations.settlements.store');
        Route::post('/valuations/{valuation}/retention/release', [ProjectAccountingController::class, 'releaseValuationRetention'])
            ->whereNumber('valuation')->name('valuations.retention.release');

        Route::post('/{project}/documents', [ProjectAccountingController::class, 'uploadDocument'])->whereNumber('project')->name('documents.store');
        Route::get('/documents/{document}', [ProjectAccountingController::class, 'downloadDocument'])->whereNumber('document')->name('documents.download');
    });
