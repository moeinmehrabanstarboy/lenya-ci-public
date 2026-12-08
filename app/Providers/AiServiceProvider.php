<?php

namespace App\Providers;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Core\Orchestration\Orchestrator;
use App\Ai\Core\Orchestration\PromptComposer;
use App\Ai\Core\Runtime\LocalModelRouter;
use App\Ai\Core\Runtime\LocalModelRuntime;
use App\Ai\Core\Runtime\UnavailableRuntime;
use App\Ai\Knowledge\KnowledgeServiceProvider;
use App\Ai\Voice\VoiceServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Knowledge\KnowledgeServiceProvider;
use App\Ai\Voice\VoiceServiceProvider;
use Illuminate\Support\ServiceProvider;

class AiServiceProvider extends ServiceProvider
{
    /** @var array<int, class-string> */
    private const OPTIONAL_PROVIDERS = [
        ActionsServiceProvider::class,
        KnowledgeServiceProvider::class,
        VoiceServiceProvider::class,
    ];

    public function register(): void
    {
        $this->app->singleton(LocalModelRuntime::class, function ($app): LocalModelRuntime {
            return match ((string) config('ai.runtime.driver', 'ollama')) {
                'ollama' => $app->make(LocalModelRouter::class),
                default => $app->make(UnavailableRuntime::class),
            };
        });

        $this->app->singleton(PromptComposer::class);
        $this->app->singleton(Orchestrator::class);

        foreach (self::OPTIONAL_PROVIDERS as $provider) {
            if (class_exists($provider)) {
                $this->app->register($provider);
            }
        }
    }

    public function boot(): void
    {
        RateLimiter::for('ai-api', function (Request $request): array {
            $userKey = $request->user()
                ? 'user:'.$request->user()->getAuthIdentifier()
                : 'guest';

            return [
                Limit::perMinute(max(1, (int) config('ai.rate_limit.per_user_per_minute', 30)))
                    ->by('lenya-ai:'.$userKey),
                Limit::perMinute(max(60, (int) config('ai.rate_limit.global_per_minute', 2400)))
                    ->by('lenya-ai:global'),
            ];
        });

        $this->loadRoutesFrom(base_path('routes/ai.php'));
    }
}
