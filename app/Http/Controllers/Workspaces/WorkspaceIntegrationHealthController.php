<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Services\Integrations\WorkspaceIntegrationHealthService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class WorkspaceIntegrationHealthController extends Controller
{
    public function __construct(
        private readonly WorkspaceIntegrationHealthService $health,
    ) {}

    public function index(Request $request, int $workspace): Response
    {
        return Inertia::render('workspaces/integrations/health', [
            ...$this->health->dashboard($workspace, $request->user()),
        ]);
    }
}
