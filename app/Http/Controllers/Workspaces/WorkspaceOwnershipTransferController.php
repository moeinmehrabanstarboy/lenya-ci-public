<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Models\WorkspaceOwnershipTransfer;
use App\Services\Workspaces\CancelWorkspaceOwnershipTransfer;
use App\Services\Workspaces\RespondToWorkspaceOwnershipTransfer;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class WorkspaceOwnershipTransferController extends Controller
{
    public function accept(
        Request $request,
        WorkspaceOwnershipTransfer $transfer,
        CurrentTenant $currentTenant,
        RespondToWorkspaceOwnershipTransfer $respond,
    ): RedirectResponse {
        $request->validate([
            'current_password' => ['required', 'current_password'],
        ]);

        $respond->execute($transfer, $currentTenant->require(), $request->user(), true);

        return to_route('dashboard')->with('status', 'workspace-ownership-transfer-accepted');
    }

    public function decline(
        Request $request,
        WorkspaceOwnershipTransfer $transfer,
        CurrentTenant $currentTenant,
        RespondToWorkspaceOwnershipTransfer $respond,
    ): RedirectResponse {
        $respond->execute($transfer, $currentTenant->require(), $request->user(), false);

        return back()->with('status', 'workspace-ownership-transfer-declined');
    }

    public function cancel(
        Request $request,
        Workspace $workspace,
        WorkspaceOwnershipTransfer $transfer,
        CurrentTenant $currentTenant,
        CancelWorkspaceOwnershipTransfer $cancel,
    ): RedirectResponse {
        $cancel->execute($workspace, $transfer, $currentTenant->require(), $request->user());

        return back()->with('status', 'workspace-ownership-transfer-cancelled');
    }
}
