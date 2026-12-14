<?php

namespace Tests\Support;

use App\Ai\Contracts\AiContextProvider;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;

class FakeCurrentContextProvider implements AiContextProvider
{
    public function buildContext(array $trustedContext): array
    {
        return [
            'observed_tenant_id' => app(CurrentTenant::class)->get()?->getKey(),
            'observed_workspace_id' => app(CurrentWorkspace::class)->get()?->getKey(),
        ];
    }
}
