<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Services\Workspaces\UpdateOrganization;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\OrganizationBusinessType;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UpdateOrganizationController extends Controller
{
    public function __invoke(
        Request $request,
        Organization $organization,
        UpdateOrganization $updateOrganization,
        CurrentTenant $currentTenant,
        WorkspaceAuthorization $authorization
    ): RedirectResponse {
        $tenant = $currentTenant->require();
        $workspace = $organization->workspace;

        abort_unless($workspace, 404);

        $authorization->assertCanManage(
            $workspace,
            $tenant,
            $request->user()
        );

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'legal_name' => ['sometimes', 'nullable', 'string', 'max:200'],
            'business_type' => ['sometimes', 'required', 'string', 'max:50', Rule::in([...OrganizationBusinessType::acceptedValues(), (string) $organization->business_type])],
            'registration_number' => ['sometimes', 'nullable', 'string', 'max:100'],
            'tax_id' => ['sometimes', 'nullable', 'string', 'max:100'],
            'email' => ['sometimes', 'nullable', 'email', 'max:150'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'website' => ['sometimes', 'nullable', 'url', 'max:255'],
            'country_code' => ['sometimes', 'nullable', 'string', 'size:2'],
            'province' => ['sometimes', 'nullable', 'string', 'max:100'],
            'city' => ['sometimes', 'nullable', 'string', 'max:100'],
            'address' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'postal_code' => ['sometimes', 'nullable', 'string', 'max:20'],
            'timezone' => ['sometimes', 'nullable', 'timezone'],
            'currency' => ['sometimes', 'nullable', 'string', 'size:3'],
            'currency_precision' => ['sometimes', 'required', 'integer', 'between:0,4'],
            'rounding_mode' => ['sometimes', 'required', 'in:half_up,half_even,down,up'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        $updateOrganization->execute($organization, $request->user(), $validated);

        return back()->with('status', 'organization-updated');
    }
}
