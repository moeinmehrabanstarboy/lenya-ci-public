<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\Workspaces\BranchOperationTransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BranchOperationTransferController extends Controller
{
    private const STATUSES = [
        'draft',
        'requested',
        'approved',
        'in_transit',
        'received',
        'completed',
        'rejected',
        'cancelled',
    ];

    public function index(
        Request $request,
        Branch $branch,
        BranchOperationTransferService $transfers,
    ): Response {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'nullable', Rule::in(self::STATUSES)],
        ]);

        return Inertia::render(
            'workspaces/branches/transfers/index',
            $transfers->pageData($branch, $request->user(), $filters),
        );
    }

    public function store(
        Request $request,
        Branch $branch,
        BranchOperationTransferService $transfers,
    ): RedirectResponse {
        $validated = $request->validate([
            'destination_branch_id' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'max:100'],
            'reason' => ['required', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.source_warehouse_id' => ['required', 'integer', 'min:1'],
            'items.*.destination_warehouse_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'string', 'regex:/^\d+(?:\.\d{1,4})?$/'],
            'items.*.traceability' => ['sometimes', 'array', 'max:100'],
            'items.*.traceability.*.raw_value' => ['required', 'string', 'max:512'],
            'items.*.traceability.*.quantity' => ['required', 'string', 'regex:/^\d+(?:\.\d{1,4})?$/'],
            'items.*.traceability.*.format' => ['nullable', 'string', 'max:32'],
        ]);

        $transferId = $transfers->createDraft(
            $branch,
            $request->user(),
            $validated,
        );

        return back()->with('status', 'branch-transfer-draft-created')
            ->with('transfer_id', $transferId);
    }

    public function requestTransfer(
        Request $request,
        Branch $branch,
        int $transfer,
        BranchOperationTransferService $transfers,
    ): RedirectResponse {
        $transfers->request($branch, $request->user(), $transfer);

        return back()->with('status', 'branch-transfer-requested');
    }

    public function approve(
        Request $request,
        Branch $branch,
        int $transfer,
        BranchOperationTransferService $transfers,
    ): RedirectResponse {
        $transfers->approve($branch, $request->user(), $transfer);

        return back()->with('status', 'branch-transfer-approved');
    }

    public function reject(
        Request $request,
        Branch $branch,
        int $transfer,
        BranchOperationTransferService $transfers,
    ): RedirectResponse {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $transfers->reject($branch, $request->user(), $transfer, $validated['reason']);

        return back()->with('status', 'branch-transfer-rejected');
    }

    public function ship(
        Request $request,
        Branch $branch,
        int $transfer,
        BranchOperationTransferService $transfers,
    ): RedirectResponse {
        $transfers->ship($branch, $request->user(), $transfer);

        return back()->with('status', 'branch-transfer-shipped');
    }

    public function receive(
        Request $request,
        Branch $branch,
        int $transfer,
        BranchOperationTransferService $transfers,
    ): RedirectResponse {
        $transfers->receive($branch, $request->user(), $transfer);

        return back()->with('status', 'branch-transfer-received');
    }

    public function complete(
        Request $request,
        Branch $branch,
        int $transfer,
        BranchOperationTransferService $transfers,
    ): RedirectResponse {
        $transfers->complete($branch, $request->user(), $transfer);

        return back()->with('status', 'branch-transfer-completed');
    }

    public function cancel(
        Request $request,
        Branch $branch,
        int $transfer,
        BranchOperationTransferService $transfers,
    ): RedirectResponse {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $transfers->cancel($branch, $request->user(), $transfer, $validated['reason']);

        return back()->with('status', 'branch-transfer-cancelled');
    }
}
