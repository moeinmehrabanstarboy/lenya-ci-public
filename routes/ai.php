<?php

use App\Ai\Core\Http\Middleware\AiApiErrorEnvelope;
use App\Ai\Core\Http\Middleware\AiApiSessionAuth;
use App\Ai\Core\Http\Middleware\AttachAiRequestId;
use Illuminate\Support\Facades\Route;

Route::middleware([
    AttachAiRequestId::class,
    AiApiErrorEnvelope::class,
    'web',
])->group(function (): void {
    Route::prefix('api/ai/v1')
        ->middleware(['throttle:ai-api', AiApiSessionAuth::class])
        ->group(function (): void {
            $coreRoutes = __DIR__.'/ai/core.php';

            if (is_file($coreRoutes)) {
                require $coreRoutes;
            }

            foreach (['actions.php', 'knowledge.php', 'voice.php'] as $fragment) {
                $path = __DIR__.'/ai/'.$fragment;

                if (is_file($path)) {
                    require $path;
                }
            }
        });
});

$uiRoutes = __DIR__.'/ai/ui.php';

if (is_file($uiRoutes)) {
    Route::middleware(['web', 'auth'])->group(function () use ($uiRoutes): void {
        require $uiRoutes;
    });
}
