<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use App\Services\Tax\CreateTaxInvoiceLifecycleRevision;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class WorkspaceTaxInvoiceLifecycleController extends Controller
{
    public function store(
        Workspace $workspace,
        int $submission,
        Request $request,
        CurrentTenant $currentTenant,
        WorkspacePermission $permissions,
        EntitlementService $entitlements,
        CreateTaxInvoiceLifecycleRevision $revisions,
    ): RedirectResponse {
        $data = $request->validate([
            'kind' => ['required', 'in:correction,cancellation,return'],
            'original_tax_id' => ['required', 'string', 'regex:/^[A-Fa-f0-9]{22}$/D'],
            'invoice_uid' => ['required', 'uuid'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'payload' => ['required', 'array'],
            'payload.header' => ['required', 'array'],
            'payload.header.taxid' => ['required', 'string', 'regex:/^[A-Fa-f0-9]{22}$/D'],
            'payload.header.irtaxid' => ['nullable', 'string', 'regex:/^[A-Fa-f0-9]{22}$/D'],
            'payload.header.ins' => ['nullable', 'in:2,3,4'],
            'payload.body' => ['nullable', 'array', 'required_if:kind,correction,return', 'min:1'],
        ]);

        $tenant = $currentTenant->require();
        $lockedWorkspace = Workspace::query()->where('tenant_id', $tenant->getKey())
            ->whereKey($workspace->getKey())->firstOrFail();
        abort_unless($lockedWorkspace->isBusiness() && ! $lockedWorkspace->isArchived(), 404);
        $entitlements->assertCanWriteBusinessWorkspace($tenant, $lockedWorkspace);

        $membership = DB::table('workspace_user')->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('user_id', $request->user()->getKey())->where('status', 'active')->first(['role']);
        abort_unless($membership, 403);
        $role = (string) $membership->role;
        $permissions->assert($role, 'tax_invoices.manage', (int) $lockedWorkspace->getKey());

        $original = DB::table('tax_invoice_outbox')->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())->where('id', $submission)->first(['branch_id']);
        abort_unless($original, 404);

        if (! in_array($role, ['owner', 'admin'], true)) {
            $allowed = $original->branch_id !== null && DB::table('branch_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $original->branch_id)
                ->where('user_id', $request->user()->getKey())
                ->where('status', 'active')->exists();
            abort_unless($allowed, 403);
        }

        $id = $revisions->execute(
            $lockedWorkspace,
            $request->user(),
            $submission,
            $data['kind'],
            $data['original_tax_id'],
            $data['invoice_uid'],
            $data['idempotency_key'],
            $data['payload'],
        );

        return back()->with('success', 'پیش‌نویس سند وابسته ثبت شد (#'.$id.')؛ تا تأیید پروتکل رسمی هیچ ارسال خارجی انجام نمی‌شود.');
    }
}
