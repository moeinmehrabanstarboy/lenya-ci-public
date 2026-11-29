<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ShowWorkspaceBranchesController extends Controller
{
    public function __invoke(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        WorkspaceAuthorization $authorization
    ): Response {
        $tenant = $currentTenant->require();

        $authorization->assertCanManage(
            $workspace,
            $tenant,
            $request->user()
        );

        $organization = $workspace->organization;

        abort_unless($organization, 422, 'Workspace has no organization.');

        return Inertia::render('workspaces/branches/index', [
            'workspace' => [
                'id' => $workspace->id,
                'name' => $workspace->name,
                'organization' => $organization->name,
            ],
            'branches' => $workspace->branches()
                ->orderByDesc('is_main')
                ->orderBy('name')
                ->get([
                    'id', 'name', 'code', 'phone', 'email',
                    'country_code', 'province', 'city', 'address',
                    'postal_code', 'is_main', 'status',
                ]),
        ]);
    }
}