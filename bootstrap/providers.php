<?php

use App\Ai\Flame\FlameServiceProvider;
use App\Providers\AiServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\PlatformMissionsServiceProvider;
use App\Providers\TenancyServiceProvider;
use Tests\Support\AiBrowserTestServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    TenancyServiceProvider::class,
    AiServiceProvider::class,
    FlameServiceProvider::class,
    PlatformMissionsServiceProvider::class,
    ...(env('APP_ENV') === 'testing' && filter_var(env('AI_BROWSER_QA', false), FILTER_VALIDATE_BOOL)
        ? [AiBrowserTestServiceProvider::class]
        : []),
];
