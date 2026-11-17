<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\LandingController;



Route::get('/', LandingController::class)->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
