<?php

namespace Tests\\Support;

use App\\Ai\\Core\\Runtime\\LocalModelRuntime;
use Illuminate\\Support\\ServiceProvider;

final class AiBrowserTestServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(
            LocalModelRuntime::class,
            fn (): LocalModelRuntime => new FakeAiRuntime,
        );
    }
}
