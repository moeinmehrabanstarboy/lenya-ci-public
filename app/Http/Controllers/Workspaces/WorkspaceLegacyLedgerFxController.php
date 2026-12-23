<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\LedgerEntry;
use App\Models\Workspace;
use App\Services\Financial\ListLegacyLedgerFxEntries;
use App\Services\Financial\RecordLegacyLedgerFxSnapshot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class WorkspaceLegacyLedgerFxController extends Controller
{
    public function index(
        Request $request,
        Workspace $workspace,
        ListLegacyLedgerFxEntries $entries,
    ): Response {
        return Inertia::render(
            'workspaces/financial-legacy-fx/index',
            $entries->pageData($workspace, $request->user()),
        );
    }

    public function store(
        Request $request,
        Workspace $workspace,
        int $entry,
        RecordLegacyLedgerFxSnapshot $snapshots,
    ): RedirectResponse {
        $validated = $request->validate([
            'source_exchange_rate_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:1', 'max:255'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $tenantId = (int) app(\App\Support\Tenancy\CurrentTenant::class)->require()->getKey();
        $ledgerEntry = LedgerEntry::query()
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($entry)
            ->firstOrFail();

        $snapshots->execute(
            $workspace,
            $ledgerEntry,
            $request->user(),
            (int) $validated['source_exchange_rate_id'],
            (string) $validated['reason'],
            (string) $validated['idempotency_key'],
        );

        return back()->with('status', 'legacy-ledger-fx-snapshot-recorded');
    }
}
