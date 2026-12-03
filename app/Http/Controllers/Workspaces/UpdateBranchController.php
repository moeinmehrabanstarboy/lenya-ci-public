<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\Workspaces\UpdateBranch;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UpdateBranchController extends Controller
{
    public function __invoke(
        Request $request,
        Branch $branch,
        UpdateBranch $updateBranch,
        CurrentTenant $currentTenant,
        WorkspaceAuthorization $authorization,
    ): RedirectResponse {
        $workspace = $branch->workspace;

        abort_unless($workspace, 404);

        // Authorize before the database-backed unique-code validator to avoid
        // exposing branch-code existence to users outside this workspace.
        $authorization->assertCanManage(
            $workspace,
            $currentTenant->require(),
            $request->user(),
            true,
                'branches.manage',
        );

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:50',
                Rule::unique('branches', 'code')
                    ->where('organization_id', $branch->organization_id)
                    ->ignore($branch->id),
            ],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'email' => ['sometimes', 'nullable', 'email', 'max:150'],
            'country_code' => ['sometimes', 'nullable', 'string', 'size:2'],
            'province' => ['sometimes', 'nullable', 'string', 'max:100'],
            'city' => ['sometimes', 'nullable', 'string', 'max:100'],
            'address' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'postal_code' => ['sometimes', 'nullable', 'string', 'max:20'],
            'is_main' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        // A blank optional country field is converted to null by Laravel.
        // Preserve the stored non-null country code on an unchanged form submit.
        if (array_key_exists('country_code', $validated) && $validated['country_code'] === null) {
            unset($validated['country_code']);
        }

        $updateBranch->execute(
            $branch,
            $request->user(),
            $validated
        );

        return back()->with('status', 'branch-updated');
    }
}