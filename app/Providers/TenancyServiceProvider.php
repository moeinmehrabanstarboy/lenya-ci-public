<?php

namespace App\Providers;

use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Support\ServiceProvider;

class TenancyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Reset tenant context between HTTP requests and queue-job lifecycles
        // in long-running workers (for example Octane and queue workers).
        $this->app->scoped(CurrentTenant::class);
        $this->app->scoped(CurrentWorkspace::class);
    }
}
