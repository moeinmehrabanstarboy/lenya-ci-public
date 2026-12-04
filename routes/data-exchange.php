<?php

use App\Http\Controllers\Workspaces\DataExchangeController;
use Illuminate\Support\Facades\Route;

Route::middleware($dashboardMiddleware)->prefix('/workspaces/{workspace}/data-exchange')->group(function (): void {
    Route::get('/', [DataExchangeController::class, 'index'])->name('workspaces.data-exchange.index');
    Route::post('/imports', [DataExchangeController::class, 'store'])->middleware('throttle:10,1')->name('workspaces.data-exchange.imports.store');
    Route::get('/imports/{import}', [DataExchangeController::class, 'show'])->name('workspaces.data-exchange.imports.show');
    Route::patch('/imports/{import}/mapping', [DataExchangeController::class, 'mapping'])->middleware('throttle:10,1')->name('workspaces.data-exchange.imports.mapping');
    Route::post('/imports/{import}/confirm', [DataExchangeController::class, 'confirm'])->middleware('throttle:5,1')->name('workspaces.data-exchange.imports.confirm');
    Route::get('/imports/{import}/errors', [DataExchangeController::class, 'errorReport'])->name('workspaces.data-exchange.imports.errors');
    Route::post('/exports', [DataExchangeController::class, 'createExport'])->middleware('throttle:10,1')->name('workspaces.data-exchange.exports.store');
    Route::get('/exports/{export}/download', [DataExchangeController::class, 'exportDownload'])->name('workspaces.data-exchange.exports.download');
});
