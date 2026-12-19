<?php

namespace App\Ai\Flame;

use Illuminate\Support\ServiceProvider;

final class FlameServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(FlameExpressionToolProvider::class);
    }

    public function boot(): void
    {
        $this->app->tag(
            [FlameExpressionToolProvider::class],
            'lenya.ai.tool-providers',
        );
    }
}
