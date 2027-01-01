<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Services\Workspaces\UpdateBusinessWorkspace;
use App\Services\Workspaces\ArchiveBusinessWorkspace;
use App\Services\Workspaces\RestoreBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceSettingsController extends Controller
{
    public function edit(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        WorkspaceAuthorization $authorization,
    ): Response {
        $tenant = $currentTenant->require();
        abort_if($workspace->isArchived(), 404);

        $authorization->assertCanManage(
            $workspace,
            $tenant,
            $request->user(),
        );
        $membership = $workspace->users()
            ->whereKey($request->user()->getKey())
            ->wherePivot('tenant_id', $tenant->getKey())
            ->firstOrFail();

        return Inertia::render('workspaces/settings/edit', [
            'workspace' => [
                'id' => $workspace->getKey(),
                'name' => $workspace->name,
                'slug' => $workspace->slug,
                'type' => $workspace->type,
                'isArchived' => $workspace->isArchived(),
            ],
            'canArchive' => $membership->pivot->role === 'owner',
        ]);
    }

    public function archive(
        Request $request,
        Workspace $workspace,
        ArchiveBusinessWorkspace $archiveWorkspace,
    ): RedirectResponse {
        $archiveWorkspace->execute($workspace, $request->user());

        return to_route('dashboard')->with('status', 'workspace-archived');
    }

    public function restore(
        Request $request,
        Workspace $workspace,
        RestoreBusinessWorkspace $restoreWorkspace,
    ): RedirectResponse {
        $restoreWorkspace->execute($workspace, $request->user());

        return to_route('dashboard')->with('status', 'workspace-restored');
    }

    public function update(
        Request $request,
        Workspace $workspace,
        UpdateBusinessWorkspace $updateWorkspace,
    ): RedirectResponse {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:150'],
        ]);

        $updateWorkspace->execute(
            $workspace,
            $request->user(),
            ['name' => $validated['name']],
        );

        return to_route('workspaces.settings.edit', $workspace)
            ->with('status', 'workspace-updated');
    }
}
