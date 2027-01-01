<?php

namespace App\Ai\Knowledge;

use App\Ai\Memory\MemoryContextProvider;
use App\Console\Commands\PruneExpiredAiKnowledge;
use App\Console\Commands\RecoverStaleAiKnowledge;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;

class KnowledgeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(MemoryContextProvider::class);
        $this->app->scoped(ApplicationCapabilityContextProvider::class);
        $this->app->scoped(KnowledgeContextProvider::class);
        $this->app->scoped(NavigationToolProvider::class);
    }

    public function boot(): void
    {
        $this->app->tag(
            [MemoryContextProvider::class, KnowledgeContextProvider::class, ApplicationCapabilityContextProvider::class],
            'lenya.ai.context-providers',
        );
        $this->commands([PruneExpiredAiKnowledge::class, RecoverStaleAiKnowledge::class]);

        $this->app->afterResolving(Handler::class, function (Handler $handler): void {
            $handler->renderable(function (ValidationException $exception, Request $request) {
                if (! $request->is('api/ai/v1/*')) {
                    return null;
                }

                return AiApiResponse::error(
                    'validation_failed',
                    'The supplied data is invalid.',
                    422,
                    ['fields' => $exception->errors()],
                );
            });

            $handler->renderable(function (AuthenticationException $exception, Request $request) {
                if (! $request->is('api/ai/v1/*')) {
                    return null;
                }

                return AiApiResponse::error('unauthenticated', 'Authentication is required.', 401);
            });

            $handler->renderable(function (AuthorizationException $exception, Request $request) {
                if (! $request->is('api/ai/v1/*')) {
                    return null;
                }

                return AiApiResponse::error('forbidden', 'You are not allowed to access this AI resource.', 403);
            });

            $handler->renderable(function (ModelNotFoundException $exception, Request $request) {
                if (! $request->is('api/ai/v1/*')) {
                    return null;
                }

                return AiApiResponse::error('not_found', 'The requested AI resource was not found.', 404);
            });
        });
    }
}
