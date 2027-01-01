<?php

use App\Http\Controllers\Ai\Core\AiBootstrapController;
use App\Http\Controllers\Ai\Core\AiConversationController;
use App\Http\Controllers\Ai\Core\AiMessageController;
use App\Http\Controllers\Ai\Core\AiRequestController;
use App\Http\Controllers\Ai\Core\AiRuntimeHealthController;
use App\Http\Controllers\Ai\Core\AiToolPrefetchController;
use Illuminate\Support\Facades\Route;

Route::get('/bootstrap', AiBootstrapController::class)->name('ai.core.bootstrap');
Route::get('/runtime/health', AiRuntimeHealthController::class)->name('ai.core.runtime.health');
Route::post('/prefetch', AiToolPrefetchController::class)->name('ai.core.prefetch');

Route::get('/conversations', [AiConversationController::class, 'index'])
    ->name('ai.core.conversations.index');
Route::post('/conversations', [AiConversationController::class, 'store'])
    ->name('ai.core.conversations.store');
Route::get('/conversations/{conversation}', [AiConversationController::class, 'show'])
    ->whereNumber('conversation')
    ->name('ai.core.conversations.show');
Route::delete('/conversations/{conversation}', [AiConversationController::class, 'destroy'])
    ->whereNumber('conversation')
    ->name('ai.core.conversations.destroy');

Route::post('/conversations/{conversation}/messages', [AiMessageController::class, 'store'])
    ->whereNumber('conversation')
    ->name('ai.core.messages.store');

Route::get('/requests/{requestId}', [AiRequestController::class, 'show'])
    ->whereUuid('requestId')
    ->name('ai.core.requests.show');
Route::post('/requests/{requestId}/cancel', [AiRequestController::class, 'cancel'])
    ->whereUuid('requestId')
    ->name('ai.core.requests.cancel');
