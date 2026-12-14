<?php

use App\Http\Controllers\Ai\Voice\AiPageController;
use Illuminate\Support\Facades\Route;

Route::get('/ai', AiPageController::class)->name('ai.ui');
