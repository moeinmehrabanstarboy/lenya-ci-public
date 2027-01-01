<?php

use App\Http\Controllers\Workspaces\SmsController;
use Illuminate\Support\Facades\Route;

Route::middleware($dashboardMiddleware)->prefix('/workspaces/{workspace}/sms')->group(function (): void {
    Route::get('/', [SmsController::class, 'index'])->name('workspaces.sms.index');
    Route::patch('/settings', [SmsController::class, 'settings'])->middleware('throttle:10,1')->name('workspaces.sms.settings');
    Route::post('/templates', [SmsController::class, 'storeTemplate'])->middleware('throttle:20,1')->name('workspaces.sms.templates.store');
    Route::patch('/templates/{template}', [SmsController::class, 'updateTemplate'])->middleware('throttle:20,1')->name('workspaces.sms.templates.update');
    Route::patch('/templates/{template}/status', [SmsController::class, 'setTemplateStatus'])->middleware('throttle:20,1')->name('workspaces.sms.templates.status');
    Route::post('/parties/{party}/consent', [SmsController::class, 'consent'])->middleware('throttle:20,1')->name('workspaces.sms.consent');
    Route::patch('/messages/{message}/outcome', [SmsController::class, 'resolveUnknownOutcome'])
        ->whereNumber('message')
        ->middleware('throttle:10,1')
        ->name('workspaces.sms.messages.outcome');
    Route::post('/send', [SmsController::class, 'send'])->middleware('throttle:10,1')->name('workspaces.sms.send');
    Route::post('/send-bulk', [SmsController::class, 'sendBulk'])->middleware('throttle:5,1')->name('workspaces.sms.send-bulk');
});
