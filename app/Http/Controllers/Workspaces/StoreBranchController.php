<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Services\Workspaces\CreateBranch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StoreBranchController extends Controller
{
    public function __invoke(
        Request $request,
        Workspace $workspace,
        CreateBranch $createBranch
    ): RedirectResponse {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'province' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:1000'],
            'postal_code' => ['nullable', 'string', 'max:30'],
            'is_main' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        $branch = $createBranch->execute(
            $workspace,
            $validated
        );

        return back()->with('status', 'branch-created');
    }
}