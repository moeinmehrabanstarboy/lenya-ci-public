<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Support\IndustryPacks\IndustryPackRegistry;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Workspaces\OrganizationBusinessType;
use App\Support\Workspaces\WorkspaceProfileCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StoreBusinessWorkspaceController extends Controller
{
    public function __invoke(
        Request $request,
        CreateBusinessWorkspace $createBusinessWorkspace,
        IndustryPackRegistry $industryPacks,
    ): RedirectResponse {
        // Preserve the established commercial submission contract while new
        // clients send the explicit profile selected from the central catalog.
        if (
            ! filled($request->input('workspace_profile'))
            && filled($request->input('organization.business_type'))
        ) {
            try {
                $canonicalBusinessType = OrganizationBusinessType::normalize(
                    (string) $request->input('organization.business_type'),
                );
                $request->merge([
                    'workspace_profile' => 'commercial.'.$canonicalBusinessType,
                ]);
            } catch (ValidationException) {
                // Let the validator return the canonical field-level error below.
            }
        }

        $profileId = $request->input('workspace_profile');
        $profileFamily = WorkspaceProfileCatalog::familyOf(
            is_string($profileId) ? $profileId : null,
        );

        $manifest = is_string($profileId)
            && in_array($profileId, WorkspaceProfileCatalog::ids(), true)
                ? $industryPacks->forProfile($profileId)
                : null;
        $optionalModuleRule = Rule::in($manifest?->optionalModules() ?? []);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'workspace_profile' => ['required', 'string', Rule::in(WorkspaceProfileCatalog::ids())],
            'optional_modules' => ['sometimes', 'array', 'max:20'],
            'optional_modules.*' => ['required', 'string', 'distinct', $optionalModuleRule],

            'organization.name' => ['required', 'string', 'max:150'],
            'organization.legal_name' => ['nullable', 'string', 'max:200'],
            'organization.business_type' => [
                Rule::requiredIf($profileFamily === 'commercial' && $profileId !== 'commercial.legacy'),
                'nullable',
                'string',
                'max:50',
                Rule::in(OrganizationBusinessType::acceptedValues()),
            ],
            'organization.industry_type' => [
                Rule::requiredIf($profileFamily === 'industrial'),
                'nullable',
                'string',
                Rule::in(WorkspaceProfileCatalog::industryTypes()),
            ],
            'organization.contracting_type' => [
                Rule::requiredIf($profileFamily === 'contracting'),
                'nullable',
                'string',
                Rule::in(WorkspaceProfileCatalog::contractingTypes()),
            ],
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
                'workspace_profile' => $validated['workspace_profile'],
                'optional_modules' => $validated['optional_modules'] ?? null,
            ],
            $validated['organization']
        );

        return to_route('dashboard')
            ->with('status', 'workspace-created')
            ->with('created_workspace_id', $workspace->id);
    }
}
