<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Services\Workspaces\CreateBranch;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StoreBranchController extends Controller
{
    public function __invoke(
        Request $request,
        Workspace $workspace,
        CreateBranch $createBranch,
        CurrentTenant $currentTenant,
        WorkspaceAuthorization $authorization,
    ): RedirectResponse {
        // Authorize before the database-backed unique-code validator to avoid
        // exposing branch-code existence to users outside this workspace.
        $authorization->assertCanManage(
            $workspace,
            $currentTenant->require(),
            $request->user(),
            true,
                'branches.manage',
        );

        $organization = $workspace->organization;

        abort_unless($organization, 422, 'Workspace has no organization.');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('branches', 'code')
                    ->where('organization_id', $organization->id),
            ],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'province' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:1000'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'is_main' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        $createBranch->execute(
            $workspace,
            $request->user(),
            $validated
        );

        return back()->with('status', 'branch-created');
    }
}