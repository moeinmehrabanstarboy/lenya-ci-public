<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Tenancy\TransferTenantOwnership;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TenantOwnershipController extends Controller
{
    public function index(Request $request, TransferTenantOwnership $transfers): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        return Inertia::render('settings/tenant-ownership', $transfers->pageData($actor));
    }

    public function open(
        Request $request,
        int $transfer,
        TransferTenantOwnership $transfers,
        CurrentTenant $currentTenant,
    ): RedirectResponse {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $tenant = $transfers->tenantForIncomingTransfer($actor, $transfer);

        if ($currentTenant->id() !== (int) $tenant->getKey()) {
            $request->session()->forget('current_workspace_id');
            $request->session()->put('current_tenant_id', $tenant->getKey());
            $request->session()->regenerate();
            $currentTenant->set($tenant);
        }

        return to_route('tenant-ownership.index');
    }

    public function request(Request $request, TransferTenantOwnership $transfers): RedirectResponse
    {
        $data = $request->validate([
            'target_user_id' => ['required', 'integer', 'min:1'],
            'password' => ['required', 'string', 'max:255'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $id = $transfers->request(
            $actor,
            (int) $data['target_user_id'],
            $data['password'],
            $data['idempotency_key'],
        );

        return back()->with('status', 'tenant-ownership-transfer-requested')
            ->with('tenant_ownership_transfer_id', $id);
    }

    public function accept(
        Request $request,
        int $transfer,
        TransferTenantOwnership $transfers,
    ): RedirectResponse {
        $data = $request->validate([
            'password' => ['required', 'string', 'max:255'],
        ]);

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $transfers->accept($actor, $transfer, $data['password']);

        return back()->with('status', 'tenant-ownership-transfer-accepted');
    }

    public function decline(
        Request $request,
        int $transfer,
        TransferTenantOwnership $transfers,
    ): RedirectResponse {
        $data = $request->validate([
            'password' => ['required', 'string', 'max:255'],
        ]);

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $transfers->decline($actor, $transfer, $data['password']);

        return back()->with('status', 'tenant-ownership-transfer-declined');
    }

    public function cancel(
        Request $request,
        int $transfer,
        TransferTenantOwnership $transfers,
    ): RedirectResponse {
        $data = $request->validate([
            'password' => ['required', 'string', 'max:255'],
        ]);

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $transfers->cancel($actor, $transfer, $data['password']);

        return back()->with('status', 'tenant-ownership-transfer-cancelled');
    }
}
