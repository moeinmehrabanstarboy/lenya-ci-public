<?php

namespace App\Http\Controllers\Tenancy;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Tenancy\ManageTenantMembers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class TenantMembersController extends Controller
{
    public function index(Request $request, ManageTenantMembers $members): Response
    {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        return Inertia::render('tenancy/members/index', [
            'members' => $members->members($actor),
            'currentUserId' => (int) $actor->getKey(),
        ]);
    }

    public function updateStatus(
        Request $request,
        User $member,
        ManageTenantMembers $members,
    ): RedirectResponse {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        $validated = $request->validate([
            'status' => ['required', 'in:active,inactive'],
        ]);

        $changed = $members->updateStatus(
            $actor,
            $member,
            (string) $validated['status'],
        );

        return back()->with(
            'status',
            $changed ? 'tenant-member-status-updated' : 'tenant-member-status-unchanged',
        );
    }
}
