<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\Workspaces\DeleteBranch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DeleteBranchController extends Controller
{
    public function __invoke(
        Request $request,
        Branch $branch,
        DeleteBranch $deleteBranch
    ): RedirectResponse {
        $validated = $request->validate([
            'replacement_branch_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $deleteBranch->execute(
            $branch,
            $request->user(),
            isset($validated['replacement_branch_id'])
                ? (int) $validated['replacement_branch_id']
                : null,
        );

        return back()->with('status', 'branch-deleted');
    }
}