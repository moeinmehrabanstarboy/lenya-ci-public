<?php

use App\Providers\AiServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\TenancyServiceProvider;
use Tests\Support\AiBrowserTestServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    TenancyServiceProvider::class,
    AiServiceProvider::class,
    ...(env('APP_ENV') === 'testing' && filter_var(env('AI_BROWSER_QA', false), FILTER_VALIDATE_BOOL)
        ? [AiBrowserTestServiceProvider::class]
        : []),
];
