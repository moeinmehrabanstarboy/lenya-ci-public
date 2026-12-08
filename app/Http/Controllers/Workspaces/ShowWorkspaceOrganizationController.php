<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ShowWorkspaceOrganizationController extends Controller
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

        return Inertia::render('workspaces/organization/edit', [
            'workspace' => [
                'id' => $workspace->id,
                'name' => $workspace->name,
            ],
            'organization' => $organization->only([
                'id', 'name', 'legal_name', 'business_type',
                'registration_number', 'tax_id', 'email', 'phone',
                'website', 'country_code', 'province', 'city',
                'address', 'postal_code', 'timezone', 'currency',
                'currency_precision', 'rounding_mode', 'status',
            ]),
        ]);
    }
}
