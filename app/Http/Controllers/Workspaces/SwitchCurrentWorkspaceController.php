<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Workspaces\SwitchCurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SwitchCurrentWorkspaceController extends Controller
{
    public function __invoke(
        Request $request,
        SwitchCurrentWorkspace $switchWorkspace,
    ): RedirectResponse {
        $validated = $request->validate([
            'workspace_id' => ['required', 'integer', 'min:1'],
        ]);

        $user = $request->user();

        abort_unless($user instanceof User, 401);

        $tenantChanged = $switchWorkspace->execute($user, (int) $validated['workspace_id'], $request);

        return ($tenantChanged ? redirect()->route('dashboard') : back())
            ->with('status', 'workspace-switched');
    }
}
