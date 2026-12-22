<?php

use App\Http\Controllers\Api\V1\PublicApiController;
use App\Http\Controllers\Api\V1\PublicWebhookController;
use App\Http\Controllers\Api\V1\SmsDeliveryReportController;
use App\Http\Middleware\EnsureApiTokenActiveForMutation;
use App\Http\Middleware\SetUserLocale;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(['api.token', SetUserLocale::class, 'throttle:120,1'])->group(function (): void {
    Route::get('/workspaces/{workspace}/parties', [PublicApiController::class, 'parties'])
        ->middleware('api.scope:parties:read');
    Route::post('/workspaces/{workspace}/parties', [PublicApiController::class, 'storeParty'])
        ->middleware(['api.scope:parties:write', EnsureApiTokenActiveForMutation::class.':parties:write']);

    Route::patch('/workspaces/{workspace}/parties/{party}', [PublicApiController::class, 'updateParty'])
        ->middleware(['api.scope:parties:write', EnsureApiTokenActiveForMutation::class.':parties:write']);
    Route::patch('/workspaces/{workspace}/parties/{party}/status', [PublicApiController::class, 'setPartyStatus'])
        ->middleware(['api.scope:parties:write', EnsureApiTokenActiveForMutation::class.':parties:write']);
    Route::get('/workspaces/{workspace}/products', [PublicApiController::class, 'products'])
        ->middleware('api.scope:products:read');

    Route::post('/workspaces/{workspace}/products', [PublicApiController::class, 'storeProduct'])
        ->middleware(['api.scope:products:write', EnsureApiTokenActiveForMutation::class.':products:write']);
    Route::patch('/workspaces/{workspace}/products/{product}', [PublicApiController::class, 'updateProduct'])
        ->middleware(['api.scope:products:write', EnsureApiTokenActiveForMutation::class.':products:write']);
    Route::patch('/workspaces/{workspace}/products/{product}/status', [PublicApiController::class, 'setProductStatus'])
        ->middleware(['api.scope:products:write', EnsureApiTokenActiveForMutation::class.':products:write']);
    Route::get('/workspaces/{workspace}/sales', [PublicApiController::class, 'sales'])
        ->middleware('api.scope:sales:read');

    Route::post('/workspaces/{workspace}/loyalty/members', [PublicApiController::class, 'enrollLoyaltyMember'])
        ->middleware(['api.scope:loyalty:write', EnsureApiTokenActiveForMutation::class.':loyalty:write']);

    Route::patch('/workspaces/{workspace}/loyalty/members/{membership}/status', [PublicApiController::class, 'setLoyaltyMemberStatus'])
        ->middleware(['api.scope:loyalty:write', EnsureApiTokenActiveForMutation::class.':loyalty:write']);
    Route::get('/workspaces/{workspace}/loyalty/members', [PublicApiController::class, 'loyaltyMembers'])
        ->middleware('api.scope:loyalty:read');
    Route::get('/workspaces/{workspace}/loyalty/members/{membership}/ledger', [PublicApiController::class, 'loyaltyMemberLedger'])
        ->middleware('api.scope:loyalty:read');

    Route::post('/workspaces/{workspace}/imports', [PublicApiController::class, 'createImport'])
        ->middleware(['api.scope:imports:write', EnsureApiTokenActiveForMutation::class.':imports:write']);
    Route::get('/workspaces/{workspace}/imports/{import}/preview', [PublicApiController::class, 'importPreview'])
        ->middleware('api.scope:imports:read');
    Route::get('/workspaces/{workspace}/imports/{import}', [PublicApiController::class, 'importStatus'])
        ->middleware('api.scope:imports:read');

    Route::post('/workspaces/{workspace}/imports/{import}/confirm', [PublicApiController::class, 'confirmImport'])
        ->middleware(['api.scope:imports:write', EnsureApiTokenActiveForMutation::class.':imports:write']);
    Route::patch('/workspaces/{workspace}/imports/{import}/mapping', [PublicApiController::class, 'updateImportMapping'])
        ->middleware(['api.scope:imports:write', EnsureApiTokenActiveForMutation::class.':imports:write']);

    Route::post('/workspaces/{workspace}/exports', [PublicApiController::class, 'createExport'])
        ->middleware(['api.scope:exports:request', EnsureApiTokenActiveForMutation::class.':exports:request']);
    Route::get('/workspaces/{workspace}/exports/{export}', [PublicApiController::class, 'exportStatus'])
        ->middleware('api.scope:exports:read');
    Route::get('/workspaces/{workspace}/exports/{export}/download', [PublicApiController::class, 'downloadExport'])
        ->middleware('api.scope:exports:read');

    Route::get('/workspaces/{workspace}/webhooks', [PublicWebhookController::class, 'index'])
        ->middleware('api.scope:webhooks:manage');
    Route::post('/workspaces/{workspace}/webhooks', [PublicWebhookController::class, 'store'])
        ->middleware('api.scope:webhooks:manage');

    Route::post('/workspaces/{workspace}/webhooks/{endpoint}/activate', [PublicWebhookController::class, 'activate'])
        ->middleware(['api.scope:webhooks:manage', 'throttle:10,1']);
    Route::post('/workspaces/{workspace}/webhooks/{endpoint}/rotate-secret', [PublicWebhookController::class, 'rotateSecret'])
        ->middleware(['api.scope:webhooks:manage', 'throttle:5,1']);
    Route::delete('/workspaces/{workspace}/webhooks/{endpoint}', [PublicWebhookController::class, 'destroy'])
        ->middleware('api.scope:webhooks:manage');
    Route::post('/workspaces/{workspace}/webhooks/deliveries/{delivery}/retry', [PublicWebhookController::class, 'retry'])
        ->middleware('api.scope:webhooks:manage');
});

Route::post('/v1/sms/delivery-report', SmsDeliveryReportController::class)
    ->middleware(['sms.delivery-signature', 'throttle:120,1'])
    ->name('api.v1.sms.delivery-report');
