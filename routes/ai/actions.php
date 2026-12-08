<?php

use App\Http\Controllers\Ai\Actions\ActionController;
use App\Http\Controllers\Ai\Actions\ToolController;
use Illuminate\Support\Facades\Route;

// Loaded by the Core AI provider under /api/ai/v1 and authenticated context middleware.
Route::get('/tools', ToolController::class)->name('ai.tools.index');

Route::post('/actions/preview', [ActionController::class, 'preview'])
    ->name('ai.actions.preview');
Route::get('/actions/{action}', [ActionController::class, 'show'])
    ->where('action', '[0-9a-fA-F-]{36}')
    ->name('ai.actions.show');
Route::post('/actions/{action}/approve', [ActionController::class, 'approve'])
    ->where('action', '[0-9a-fA-F-]{36}')
    ->name('ai.actions.approve');
Route::post('/actions/{action}/execute', [ActionController::class, 'execute'])
    ->where('action', '[0-9a-fA-F-]{36}')
    ->name('ai.actions.execute');
