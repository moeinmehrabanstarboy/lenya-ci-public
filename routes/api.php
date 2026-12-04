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
});
