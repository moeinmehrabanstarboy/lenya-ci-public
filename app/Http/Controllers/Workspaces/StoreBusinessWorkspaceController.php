<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Workspaces\OrganizationBusinessType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StoreBusinessWorkspaceController extends Controller
{
    public function __invoke(
        Request $request,
        CreateBusinessWorkspace $createBusinessWorkspace
    ): RedirectResponse {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],

            'organization.name' => ['required', 'string', 'max:150'],
            'organization.legal_name' => ['nullable', 'string', 'max:200'],
            'organization.business_type' => ['required', 'string', 'max:50', Rule::in(OrganizationBusinessType::acceptedValues())],
            'organization.registration_number' => ['nullable', 'string', 'max:100'],
            'organization.tax_id' => ['nullable', 'string', 'max:100'],
            'organization.email' => ['nullable', 'email', 'max:150'],
            'organization.phone' => ['nullable', 'string', 'max:30'],
            'organization.website' => ['nullable', 'url', 'max:255'],
            'organization.country_code' => ['nullable', 'string', 'size:2'],
            'organization.province' => ['nullable', 'string', 'max:100'],
            'organization.city' => ['nullable', 'string', 'max:100'],
            'organization.address' => ['nullable', 'string', 'max:1000'],
            'organization.postal_code' => ['nullable', 'string', 'max:20'],
            'organization.timezone' => ['nullable', 'timezone'],
            'organization.currency' => ['nullable', 'string', 'size:3'],
        ]);

        $workspace = $createBusinessWorkspace->execute(
            $request->user(),
            [
                'name' => $validated['name'],
            ],
            $validated['organization']
        );

        return to_route('dashboard')
            ->with('status', 'workspace-created')
            ->with('created_workspace_id', $workspace->id);
    }
}
