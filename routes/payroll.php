<?php

use App\Http\Controllers\Workspaces\WorkspacePayrollComponentController;
use App\Http\Controllers\Workspaces\WorkspacePayrollController;
use App\Http\Controllers\Workspaces\WorkspacePayrollCorrectionController;
use App\Http\Controllers\Workspaces\WorkspacePayrollReportController;
use App\Http\Controllers\Workspaces\WorkspacePayrollTimeEntryController;
use Illuminate\Support\Facades\Route;

Route::middleware([...$dashboardMiddleware, 'workspace.module:finance'])
    ->prefix('/workspaces/{workspace}/payroll')
    ->group(function (): void {
        Route::get('/', [WorkspacePayrollController::class, 'index'])
            ->name('workspaces.payroll.index');

        Route::get('/components', [WorkspacePayrollComponentController::class, 'index'])
            ->name('workspaces.payroll.components.index');
        Route::post('/components', [WorkspacePayrollComponentController::class, 'store'])
            ->middleware('throttle:20,1')
            ->name('workspaces.payroll.components.store');
        Route::put('/components/{component}', [WorkspacePayrollComponentController::class, 'update'])
            ->whereNumber('component')
            ->middleware('throttle:20,1')
            ->name('workspaces.payroll.components.update');
        Route::delete('/components/{component}', [WorkspacePayrollComponentController::class, 'destroy'])
            ->whereNumber('component')
            ->middleware('throttle:10,1')
            ->name('workspaces.payroll.components.destroy');

        Route::get('/reports', WorkspacePayrollReportController::class)
            ->middleware('throttle:30,1')
            ->name('workspaces.payroll.reports.index');

        Route::get('/corrections', [WorkspacePayrollCorrectionController::class, 'index'])
            ->name('workspaces.payroll.corrections.index');
        Route::post('/corrections', [WorkspacePayrollCorrectionController::class, 'store'])
            ->middleware('throttle:5,1')
            ->name('workspaces.payroll.corrections.store');
        Route::post('/corrections/{correction}/cancel', [WorkspacePayrollCorrectionController::class, 'cancel'])
            ->whereNumber('correction')
            ->middleware('throttle:5,1')
            ->name('workspaces.payroll.corrections.cancel');
        Route::post('/corrections/{correction}/submit', [WorkspacePayrollCorrectionController::class, 'submit'])
            ->whereNumber('correction')
            ->middleware('throttle:5,1')
            ->name('workspaces.payroll.corrections.submit');
        Route::post('/corrections/{correction}/approve', [WorkspacePayrollCorrectionController::class, 'approve'])
            ->whereNumber('correction')
            ->middleware('throttle:5,1')
            ->name('workspaces.payroll.corrections.approve');
        Route::post('/corrections/{correction}/reject', [WorkspacePayrollCorrectionController::class, 'reject'])
            ->whereNumber('correction')
            ->middleware('throttle:5,1')
            ->name('workspaces.payroll.corrections.reject');
        Route::post('/corrections/{correction}/post-ledger', [WorkspacePayrollCorrectionController::class, 'post'])
            ->whereNumber('correction')
            ->middleware('throttle:3,1')
            ->name('workspaces.payroll.corrections.post-ledger');

        Route::get('/time-entries', [WorkspacePayrollTimeEntryController::class, 'index'])
            ->name('workspaces.payroll.time-entries.index');
        Route::post('/time-entries', [WorkspacePayrollTimeEntryController::class, 'store'])
            ->middleware('throttle:30,1')
            ->name('workspaces.payroll.time-entries.store');
        Route::post('/time-entries/{entry}/approve', [WorkspacePayrollTimeEntryController::class, 'approve'])
            ->whereNumber('entry')
            ->middleware('throttle:20,1')
            ->name('workspaces.payroll.time-entries.approve');
        Route::post('/time-entries/{entry}/reject', [WorkspacePayrollTimeEntryController::class, 'reject'])
            ->whereNumber('entry')
            ->middleware('throttle:20,1')
            ->name('workspaces.payroll.time-entries.reject');

        Route::post('/employees', [WorkspacePayrollController::class, 'storeEmployee'])
            ->middleware('throttle:20,1')
            ->name('workspaces.payroll.employees.store');
        Route::post('/contracts', [WorkspacePayrollController::class, 'storeContract'])
            ->middleware('throttle:20,1')
            ->name('workspaces.payroll.contracts.store');
        Route::post('/contracts/{contract}/activate', [WorkspacePayrollController::class, 'activateContract'])
            ->whereNumber('contract')
            ->middleware('throttle:10,1')
            ->name('workspaces.payroll.contracts.activate');

        Route::get('/contract-revisions', [WorkspacePayrollController::class, 'contractRevisions'])
            ->name('workspaces.payroll.contract-revisions.index');
        Route::post('/contracts/{contract}/revise', [WorkspacePayrollController::class, 'reviseContract'])
            ->whereNumber('contract')
            ->middleware('throttle:5,1')
            ->name('workspaces.payroll.contracts.revise');
        Route::post('/contracts/{contract}/terminate', [WorkspacePayrollController::class, 'terminateContract'])
            ->whereNumber('contract')
            ->middleware('throttle:5,1')
            ->name('workspaces.payroll.contracts.terminate');

        Route::post('/rule-sets', [WorkspacePayrollController::class, 'storeRuleSet'])
            ->middleware('throttle:10,1')
            ->name('workspaces.payroll.rule-sets.store');
        Route::post('/rule-sets/{ruleSet}/activate', [WorkspacePayrollController::class, 'activateRuleSet'])
            ->whereNumber('ruleSet')
            ->middleware('throttle:5,1')
            ->name('workspaces.payroll.rule-sets.activate');

        Route::post('/periods', [WorkspacePayrollController::class, 'storePeriod'])
            ->middleware('throttle:10,1')
            ->name('workspaces.payroll.periods.store');
        Route::post('/periods/{period}/lock', [WorkspacePayrollController::class, 'lockPeriod'])
            ->whereNumber('period')
            ->middleware('throttle:5,1')
            ->name('workspaces.payroll.periods.lock');

        Route::post('/runs', [WorkspacePayrollController::class, 'storeRun'])
            ->middleware('throttle:10,1')
            ->name('workspaces.payroll.runs.store');
        Route::post('/runs/{run}/calculate', [WorkspacePayrollController::class, 'calculateRun'])
            ->whereNumber('run')
            ->middleware('throttle:5,1')
            ->name('workspaces.payroll.runs.calculate');
        Route::post('/runs/{run}/approve', [WorkspacePayrollController::class, 'approveRun'])
            ->whereNumber('run')
            ->middleware('throttle:5,1')
            ->name('workspaces.payroll.runs.approve');
        Route::post('/runs/{run}/post-ledger', [WorkspacePayrollController::class, 'postRun'])
            ->whereNumber('run')
            ->middleware('throttle:5,1')
            ->name('workspaces.payroll.runs.post-ledger');

        Route::get('/slips/{slip}', [WorkspacePayrollController::class, 'showSlip'])
            ->whereNumber('slip')
            ->name('workspaces.payroll.slips.show');

        Route::get('/slips/{slip}/calculation-snapshot', [WorkspacePayrollController::class, 'downloadCalculationSnapshot'])
            ->whereNumber('slip')
            ->middleware('throttle:10,1')
            ->name('workspaces.payroll.slips.calculation-snapshot');
    });
