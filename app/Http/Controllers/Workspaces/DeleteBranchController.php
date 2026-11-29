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
        $deleteBranch->execute(
            $branch,
            $request->user()
        );

        return back()->with('status', 'branch-deleted');
    }
}