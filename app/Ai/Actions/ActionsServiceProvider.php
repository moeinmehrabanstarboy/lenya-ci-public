<?php

namespace App\Ai\Actions;

use App\Ai\Actions\Providers\ActionsToolProvider;
use App\Ai\Contracts\AiActionLifecycleProvider;
use App\Ai\Forms\FormDraftService;
use App\Ai\Forms\FormRegistry;
use Illuminate\Support\ServiceProvider;

final class ActionsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ToolSchemaValidator::class);
        $this->app->singleton(ToolPermissionGuard::class);
        $this->app->singleton(ToolRegistry::class);
        $this->app->singleton(ActionsContextFactory::class);
        $this->app->singleton(ActionLifecycleService::class);
        $this->app->singleton(AiActionLifecycleProvider::class, ActionLifecycleService::class);
        $this->app->singleton(FormRegistry::class);
        $this->app->singleton(FormDraftService::class);
        $this->app->singleton(ActionsToolProvider::class);
        $this->app->tag(
            [ActionsToolProvider::class],
            ToolRegistry::PROVIDER_TAG,
        );
    }
}
