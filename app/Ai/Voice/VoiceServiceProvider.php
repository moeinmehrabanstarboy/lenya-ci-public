<?php

namespace App\Ai\Voice;

use App\Ai\Contracts\AiVoiceProvider;
use Illuminate\Support\ServiceProvider;

final class VoiceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(LocalVoiceProvider::class);
        $this->app->singleton(
            AiVoiceProvider::class,
            fn ($app) => $app->make(LocalVoiceProvider::class),
        );

        $this->app->tag(
            [LocalVoiceProvider::class],
            'lenya.ai.voice-providers',
        );
    }
}
