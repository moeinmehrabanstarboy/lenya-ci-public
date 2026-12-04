<?php

use App\Http\Controllers\Api\V1\PublicApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(['api.token', 'throttle:120,1'])->group(function (): void {
    Route::get('/workspaces/{workspace}/parties', [PublicApiController::class, 'parties'])
        ->middleware('api.scope:parties:read');
    Route::post('/workspaces/{workspace}/parties', [PublicApiController::class, 'storeParty'])
        ->middleware('api.scope:parties:write');
    Route::get('/workspaces/{workspace}/products', [PublicApiController::class, 'products'])
        ->middleware('api.scope:products:read');
    Route::get('/workspaces/{workspace}/sales', [PublicApiController::class, 'sales'])
        ->middleware('api.scope:sales:read');

    Route::post('/workspaces/{workspace}/imports', [PublicApiController::class, 'createImport'])
        ->middleware('api.scope:imports:write');
    Route::get('/workspaces/{workspace}/imports/{import}', [PublicApiController::class, 'importStatus'])
        ->middleware('api.scope:imports:read');
    Route::patch('/workspaces/{workspace}/imports/{import}/mapping', [PublicApiController::class, 'updateImportMapping'])
        ->middleware('api.scope:imports:write');

    Route::post('/workspaces/{workspace}/exports', [PublicApiController::class, 'createExport'])
        ->middleware('api.scope:exports:request');
    Route::get('/workspaces/{workspace}/exports/{export}', [PublicApiController::class, 'exportStatus'])
        ->middleware('api.scope:exports:read');
    Route::get('/workspaces/{workspace}/exports/{export}/download', [PublicApiController::class, 'downloadExport'])
        ->middleware('api.scope:exports:read');

    Route::get('/workspaces/{workspace}/webhooks', [\App\Http\Controllers\Api\V1\PublicWebhookController::class, 'index'])
        ->middleware('api.scope:webhooks:manage');
    Route::post('/workspaces/{workspace}/webhooks', [\App\Http\Controllers\Api\V1\PublicWebhookController::class, 'store'])
        ->middleware('api.scope:webhooks:manage');
    Route::delete('/workspaces/{workspace}/webhooks/{endpoint}', [\App\Http\Controllers\Api\V1\PublicWebhookController::class, 'destroy'])
        ->middleware('api.scope:webhooks:manage');
    Route::post('/workspaces/{workspace}/webhooks/deliveries/{delivery}/retry', [\App\Http\Controllers\Api\V1\PublicWebhookController::class, 'retry'])
        ->middleware('api.scope:webhooks:manage');
});


Route::post('/v1/sms/delivery-report', \App\Http\Controllers\Api\V1\SmsDeliveryReportController::class)
    ->middleware(['sms.delivery-signature', 'throttle:120,1'])
    ->name('api.v1.sms.delivery-report');
