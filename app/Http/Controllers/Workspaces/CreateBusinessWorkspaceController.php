<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CreateBusinessWorkspaceController extends Controller
{
    public function __invoke(Request $request, CurrentTenant $currentTenant): Response
    {
        $tenant = $currentTenant->get();

        abort_unless($tenant, 403);

        $isTenantOwner = $tenant->users()
            ->whereKey($request->user()->getKey())
            ->wherePivot('role', 'owner')
            ->exists();

        abort_unless($isTenantOwner, 403);

        return Inertia::render('workspaces/create');
    }
}
