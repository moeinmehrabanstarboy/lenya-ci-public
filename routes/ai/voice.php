<?php

use App\Http\Controllers\Ai\Voice\VoiceController;
use Illuminate\Support\Facades\Route;

Route::post('/voice/sessions', [VoiceController::class, 'createSession'])
    ->middleware('throttle:5,1')
    ->name('ai.voice.sessions.create');

Route::post('/voice/transcriptions', [VoiceController::class, 'transcribe'])
    ->middleware('throttle:10,1')
    ->name('ai.voice.transcriptions');

Route::post('/voice/speech', [VoiceController::class, 'speech'])
    ->middleware('throttle:20,1')
    ->name('ai.voice.speech');

Route::delete('/voice/sessions/{session}', [VoiceController::class, 'destroySession'])
    ->whereUuid('session')
    ->middleware('throttle:20,1')
    ->name('ai.voice.sessions.destroy');


Route::post('/conversations/{conversation}/messages/{message}/voice-audio', [VoiceController::class, 'storeMessageAudio'])
    ->whereNumber('conversation')
    ->whereNumber('message')
    ->middleware('throttle:10,1')
    ->name('ai.voice.messages.audio.store');

Route::get('/conversations/{conversation}/messages/{message}/voice-audio', [VoiceController::class, 'messageAudio'])
    ->whereNumber('conversation')
    ->whereNumber('message')
    ->middleware('throttle:30,1')
    ->name('ai.voice.messages.audio.show');
