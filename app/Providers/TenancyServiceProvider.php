<?php

namespace App\Providers;

use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Support\ServiceProvider;

class TenancyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Keep tenant and workspace contexts isolated between requests and
        // queue-job lifecycles in long-running workers (for example Octane).
        $this->app->scoped(CurrentTenant::class);
        $this->app->scoped(CurrentWorkspace::class);
    }
}
