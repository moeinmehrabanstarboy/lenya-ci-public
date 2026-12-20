<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Support\IndustryPacks\IndustryPackRegistry;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\OrganizationBusinessType;
use App\Support\Workspaces\WorkspaceProfileCatalog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CreateBusinessWorkspaceController extends Controller
{
    public function __invoke(
        Request $request,
        CurrentTenant $currentTenant,
        IndustryPackRegistry $industryPacks,
    ): Response
    {
        $tenant = $currentTenant->get();

        abort_unless($tenant, 403);

        $isTenantOwner = $tenant->users()
            ->whereKey($request->user()->getKey())
            ->wherePivot('role', 'owner')
            ->exists();

        abort_unless($isTenantOwner, 403);

        return Inertia::render('workspaces/create', [
            'workspaceProfiles' => array_values(WorkspaceProfileCatalog::selectableProfiles()),
            'workspaceFamilies' => WorkspaceProfileCatalog::families(),
            'businessTypeOptions' => OrganizationBusinessType::options(),
            'industryPacks' => array_values(array_map(
                static fn ($manifest): array => [
                    ...$manifest->toArray(),
                    'platform_compatible' => $manifest->isPlatformCompatible(),
                ],
                array_filter(
                    $industryPacks->all(),
                    static fn ($manifest): bool => in_array(
                        $manifest->id(),
                        WorkspaceProfileCatalog::selectableIds(),
                        true,
                    ),
                ),
            )),
            'moduleOptions' => WorkspaceProfileCatalog::moduleOptions(),
        ]);
    }
}
