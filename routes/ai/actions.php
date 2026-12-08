<?php

use App\Http\Controllers\Ai\Actions\ToolController;
use Illuminate\Support\Facades\Route;

// Loaded by the Core AI provider under /api/ai/v1 and authenticated context middleware.
Route::get('/tools', ToolController::class)->name('ai.tools.index');
