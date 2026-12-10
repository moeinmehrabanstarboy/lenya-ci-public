<?php

use App\Http\Controllers\Ai\Knowledge\KnowledgeController;
use App\Http\Controllers\Ai\Knowledge\MemoryController;
use App\Http\Controllers\Ai\Knowledge\NavigationController;
use Illuminate\Support\Facades\Route;

// Core route loader mounts this relative fragment under /api/ai/v1
// and applies its authenticated Tenant/Workspace middleware group.
Route::get('/memory', [MemoryController::class, 'index'])->name('ai.knowledge.memory.index');
Route::post('/memory', [MemoryController::class, 'store'])->name('ai.knowledge.memory.store');
Route::patch('/memory/{memory}', [MemoryController::class, 'update'])
    ->whereNumber('memory')->name('ai.knowledge.memory.update');
Route::delete('/memory/{memory}', [MemoryController::class, 'destroy'])
    ->whereNumber('memory')->name('ai.knowledge.memory.destroy');

Route::get('/knowledge/sources', [KnowledgeController::class, 'index'])
    ->name('ai.knowledge.sources.index');
Route::post('/knowledge/sources', [KnowledgeController::class, 'store'])
    ->middleware('throttle:10,1')->name('ai.knowledge.sources.store');
Route::delete('/knowledge/sources/{source}', [KnowledgeController::class, 'destroy'])
    ->whereNumber('source')->name('ai.knowledge.sources.destroy');
Route::post('/knowledge/query', [KnowledgeController::class, 'query'])
    ->middleware('throttle:30,1')->name('ai.knowledge.query');

Route::get('/navigation/targets', [NavigationController::class, 'index'])
    ->name('ai.knowledge.navigation.targets');
