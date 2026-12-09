<?php

use App\Http\Controllers\Ai\Actions\ActionController;
use App\Http\Controllers\Ai\Actions\FormController;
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
Route::post('/actions/{action}/cancel', [ActionController::class, 'cancel'])
    ->where('action', '[0-9a-fA-F-]{36}')
    ->name('ai.actions.cancel');
Route::post('/actions/{action}/execute', [ActionController::class, 'execute'])
    ->where('action', '[0-9a-fA-F-]{36}')
    ->name('ai.actions.execute');

Route::get('/forms', [FormController::class, 'index'])
    ->name('ai.forms.index');
Route::get('/forms/{formKey}', [FormController::class, 'show'])
    ->where('formKey', '[a-z0-9_.-]{2,100}')
    ->name('ai.forms.show');
Route::post('/forms/{formKey}/drafts', [FormController::class, 'createDraft'])
    ->where('formKey', '[a-z0-9_.-]{2,100}')
    ->name('ai.forms.drafts.store');
Route::patch('/form-drafts/{draft}', [FormController::class, 'updateDraft'])
    ->where('draft', '[0-9a-fA-F-]{36}')
    ->name('ai.forms.drafts.update');
Route::post('/form-drafts/{draft}/preview', [FormController::class, 'previewDraft'])
    ->where('draft', '[0-9a-fA-F-]{36}')
    ->name('ai.forms.drafts.preview');
