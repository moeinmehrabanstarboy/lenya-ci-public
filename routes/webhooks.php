<?php

use App\Http\Controllers\Workspaces\WebhookController;
use Illuminate\Support\Facades\Route;

Route::middleware([...$dashboardMiddleware, 'workspace.module:operations'])->prefix('/workspaces/{workspace}/webhooks')->group(function (): void {
    Route::get('/', [WebhookController::class, 'index'])->name('workspaces.webhooks.index');
    Route::post('/', [WebhookController::class, 'store'])->middleware('throttle:10,1')->name('workspaces.webhooks.store');
    Route::post('/{endpoint}/activate', [WebhookController::class, 'activate'])->middleware('throttle:10,1')->name('workspaces.webhooks.activate');
    Route::post('/{endpoint}/rotate-secret', [WebhookController::class, 'rotateSecret'])->middleware('throttle:5,1')->name('workspaces.webhooks.rotate-secret');
    Route::delete('/{endpoint}', [WebhookController::class, 'destroy'])->middleware('throttle:10,1')->name('workspaces.webhooks.destroy');
    Route::post('/deliveries/{delivery}/retry', [WebhookController::class, 'retry'])->middleware('throttle:10,1')->name('workspaces.webhooks.deliveries.retry');
});
