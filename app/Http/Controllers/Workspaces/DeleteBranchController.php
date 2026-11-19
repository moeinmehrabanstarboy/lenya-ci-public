<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\Workspaces\DeleteBranch;
use Illuminate\Http\RedirectResponse;

class DeleteBranchController extends Controller
{
    public function __invoke(
        Branch $branch,
        DeleteBranch $deleteBranch
    ): RedirectResponse {
        $deleteBranch->execute($branch);

        return back()->with('status', 'branch-deleted');
    }
}