<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\User;
use App\Services\Workspaces\ManageBranchMembers;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class BranchMembersController extends Controller
{
    private const ROLES = [
        'organization_manager',
        'branch_manager',
        'supervisor',
        'employee',
        'viewer',
    ];

    public function index(
        Request $request,
        Branch $branch,
        ManageBranchMembers $members,
        CurrentTenant $currentTenant,
    ): Response {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'nullable', 'in:active,inactive,all'],
        ]);

        $tenant = $currentTenant->require();
        $workspace = $branch->workspace;

        abort_unless($workspace, 404);

        $listedMembers = $members->listing($branch, $request->user(), [
            ...$filters,
            'status' => $filters['status'] ?? 'active',
        ]);
        $capabilities = $members->managementCapabilities($branch, $request->user());
        $availableMembers = $capabilities['canManage']
            ? $members->availableMembers($branch, $request->user())
            : collect();

        $availableBranches = ! $capabilities['canManage']
            ? collect()
            : $workspace->branches()
                ->where('tenant_id', $tenant->getKey())
                ->where('organization_id', $branch->organization_id)
                ->where('status', 'active')
                ->when(
                    ! $capabilities['canTransferAcrossBranches'],
                    fn ($query) => $query->whereIn('id', $capabilities['manageableBranchIds']),
                )
                ->whereKeyNot($branch->getKey())
                ->orderBy('name')
                ->get(['id', 'name']);

        return Inertia::render('workspaces/branches/members/index', [
            'branch' => [
                ...$branch->only(['id', 'name', 'code', 'is_main']),
                'workspace_id' => (int) $workspace->getKey(),
            ],
            'members' => $listedMembers,
            'availableMembers' => $availableMembers,
            'availableBranches' => $availableBranches,
            'canManage' => $capabilities['canManage'],
            'canAssignElevatedRoles' => $capabilities['canAssignElevatedRoles'],
            'currentUserId' => (int) $request->user()->getKey(),
            'bulkResult' => $request->session()->get('branch_members_bulk_result'),
            'filters' => [
                'search' => $filters['search'] ?? '',
                'status' => $filters['status'] ?? 'active',
            ],
        ]);
    }

    public function store(Request $request, Branch $branch, ManageBranchMembers $members): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'min:1'],
            'role' => ['required', 'string', 'in:'.implode(',', self::ROLES)],
        ]);

        $members->add(
            $branch,
            $request->user(),
            (int) $validated['user_id'],
            $validated['role'],
        );

        return back()->with('status', 'branch-member-added');
    }

    public function bulkUpdateStatus(
        Request $request,
        Branch $branch,
        ManageBranchMembers $members,
        CurrentTenant $currentTenant,
    ): RedirectResponse {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $capabilities = $members->managementCapabilities($branch, $actor);
        abort_unless($capabilities['canManage'], 403);

        $tenant = $currentTenant->require();
        $validated = $request->validate([
            'user_ids' => ['required', 'array', 'min:1', 'max:50'],
            'user_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
            'status' => ['required', 'in:active,inactive'],
        ]);

        $results = [];

        foreach ($validated['user_ids'] as $userId) {
            $membership = DB::table('branch_memberships as membership')
                ->join('users', 'users.id', '=', 'membership.user_id')
                ->where('membership.tenant_id', $tenant->getKey())
                ->where('membership.workspace_id', $branch->workspace_id)
                ->where('membership.branch_id', $branch->getKey())
                ->where('membership.user_id', (int) $userId)
                ->first([
                    'membership.status',
                    'users.id',
                    'users.name',
                ]);

            if (! $membership) {
                $results[] = [
                    'userId' => (int) $userId,
                    'name' => 'عضو نامشخص',
                    'outcome' => 'failed',
                    'message' => 'این عضویت در شعبه پیدا نشد.',
                ];

                continue;
            }

            $memberName = (string) $membership->name;

            if ((int) $membership->id === (int) $actor->getKey()) {
                $results[] = [
                    'userId' => (int) $userId,
                    'name' => $memberName,
                    'outcome' => 'failed',
                    'message' => 'حساب خودتان از عملیات گروهی مستثنا است.',
                ];

                continue;
            }

            if ((string) $membership->status === $validated['status']) {
                $results[] = [
                    'userId' => (int) $userId,
                    'name' => $memberName,
                    'outcome' => 'unchanged',
                    'message' => 'وضعیت عضویت از قبل همین مقدار است.',
                ];

                continue;
            }

            try {
                $member = User::query()->whereKey((int) $userId)->firstOrFail();

                // The service resolves the role again after locking the branch
                // context and membership, avoiding stale role writes.
                $changed = $members->update(
                    $branch,
                    $actor,
                    $member,
                    null,
                    $validated['status'],
                );

                $results[] = [
                    'userId' => (int) $userId,
                    'name' => $memberName,
                    'outcome' => $changed ? 'updated' : 'unchanged',
                    'message' => $changed
                        ? 'وضعیت عضویت به‌روزرسانی شد.'
                        : 'وضعیت عضویت هم‌زمان تغییر کرده و اکنون همین مقدار است.',
                ];
            } catch (AuthorizationException) {
                $results[] = [
                    'userId' => (int) $userId,
                    'name' => $memberName,
                    'outcome' => 'failed',
                    'message' => 'مجوز لازم برای تغییر این عضو وجود ندارد.',
                ];
            } catch (ValidationException $exception) {
                $message = collect($exception->errors())->flatten()->first();

                $results[] = [
                    'userId' => (int) $userId,
                    'name' => $memberName,
                    'outcome' => 'failed',
                    'message' => is_string($message)
                        ? $message
                        : 'تغییر وضعیت این عضو مجاز نیست.',
                ];
            } catch (ModelNotFoundException) {
                $results[] = [
                    'userId' => (int) $userId,
                    'name' => $memberName,
                    'outcome' => 'failed',
                    'message' => 'عضویت در حین عملیات تغییر کرده یا حذف شده است.',
                ];
            } catch (HttpExceptionInterface $exception) {
                if ($exception->getStatusCode() !== 404) {
                    throw $exception;
                }

                $results[] = [
                    'userId' => (int) $userId,
                    'name' => $memberName,
                    'outcome' => 'failed',
                    'message' => 'عضویت در حین عملیات تغییر کرده یا حذف شده است.',
                ];
            }
        }

        $summary = [
            'requested' => count($results),
            'updated' => count(array_filter(
                $results,
                static fn (array $item): bool => $item['outcome'] === 'updated',
            )),
            'unchanged' => count(array_filter(
                $results,
                static fn (array $item): bool => $item['outcome'] === 'unchanged',
            )),
            'failed' => count(array_filter(
                $results,
                static fn (array $item): bool => $item['outcome'] === 'failed',
            )),
            'status' => $validated['status'],
            'items' => $results,
        ];

        return back()->with('branch_members_bulk_result', $summary);
    }

    public function update(
        Request $request,
        Branch $branch,
        User $member,
        ManageBranchMembers $members,
    ): RedirectResponse {
        $validated = $request->validate([
            'role' => ['required', 'string', 'in:'.implode(',', self::ROLES)],
            'status' => ['required', 'string', 'in:active,inactive'],
        ]);

        $members->update(
            $branch,
            $request->user(),
            $member,
            $validated['role'],
            $validated['status'],
        );

        return back()->with('status', 'branch-member-updated');
    }

    public function destroy(
        Request $request,
        Branch $branch,
        User $member,
        ManageBranchMembers $members,
    ): RedirectResponse {
        $members->remove($branch, $request->user(), $member);

        return back()->with('status', 'branch-member-deactivated');
    }

    public function makeDefault(
        Request $request,
        Branch $branch,
        User $member,
        ManageBranchMembers $members,
    ): RedirectResponse {
        $members->makeDefault($branch, $request->user(), $member);

        return back()->with('status', 'branch-member-default-updated');
    }

    public function transfer(
        Request $request,
        Branch $branch,
        User $member,
        ManageBranchMembers $members,
    ): RedirectResponse {
        $validated = $request->validate([
            'destination_branch_id' => ['required', 'integer', 'min:1'],
        ]);

        $members->transfer(
            $branch,
            $request->user(),
            $member,
            (int) $validated['destination_branch_id'],
        );

        return back()->with('status', 'branch-member-transferred');
    }
}
