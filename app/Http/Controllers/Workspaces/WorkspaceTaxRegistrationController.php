<?php

namespace App\\Http\\Controllers\\Workspaces;

use App\\Http\\Controllers\\Controller;
use App\\Models\\Workspace;
use App\\Services\\Audit\\RecordAuditEvent;
use App\\Services\\Subscriptions\\EntitlementService;
use App\\Services\\Tax\\ApproveTaxCredential;
use App\\Services\\Tax\\ApproveTaxFiscalMemory;
use App\\Services\\Tax\\CreateTaxFiscalMemory;
use App\\Services\\Tax\\DisableTaxCredential;
use App\\Services\\Tax\\RegisterTaxCredential;
use App\\Services\\Tenancy\\CurrentTenant;
use App\\Support\\Workspaces\\WorkspacePermission;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;

/**
 * Backward-compatible route adapter for the former tax registry URLs.
 *
 * The current tax workflow stores taxpayer data in encrypted tax invoice profiles
 * and manages fiscal memories and credentials through their dedicated controllers.
 * These aliases keep existing route names and URLs operational without duplicating
 * authorization, persistence, or provider-facing business logic.
 */
final class WorkspaceTaxRegistrationController extends Controller
{
    public function index(Workspace $workspace): RedirectResponse
    {
        return redirect()
            ->route('workspaces.tax-invoices.index', ['workspace' => $workspace->getKey()])
            ->with('status', 'اطلاعات مؤدی اکنون از بخش پروفایل‌های مالیاتی مدیریت می‌شود.');
    }

    public function storeTaxpayer(
        Workspace $workspace,
        Request $request,
        CurrentTenant $currentTenant,
        WorkspacePermission $permissions,
        EntitlementService $entitlements,
        RecordAuditEvent $audit,
        WorkspaceTaxInvoiceController $taxInvoices,
    ): RedirectResponse {
        return $taxInvoices->saveProfile(
            $workspace,
            $request,
            $currentTenant,
            $permissions,
            $entitlements,
            $audit,
        );
    }

    /**
     * The legacy "verify" action is an internal, independent Sandbox review.
     * It does not assert verification by the Tax Administration.
     */
    public function verifyTaxpayer(
        Workspace $workspace,
        int $taxpayer,
        Request $request,
        CurrentTenant $currentTenant,
        WorkspacePermission $permissions,
        EntitlementService $entitlements,
        RecordAuditEvent $audit,
        WorkspaceTaxInvoiceController $taxInvoices,
    ): RedirectResponse {
        return $taxInvoices->approveProfileForSandbox(
            $workspace,
            $taxpayer,
            $request,
            $currentTenant,
            $permissions,
            $entitlements,
            $audit,
        );
    }

    public function storeFiscalMemory(
        Workspace $workspace,
        Request $request,
        CreateTaxFiscalMemory $createTaxFiscalMemory,
        WorkspaceTaxFiscalMemoryController $fiscalMemories,
    ): RedirectResponse {
        return $fiscalMemories->store($workspace, $request, $createTaxFiscalMemory);
    }

    /**
     * Preserve the old URL while using Lenya's independent internal approval gate.
     */
    public function verifyFiscalMemory(
        Workspace $workspace,
        int $memory,
        Request $request,
        ApproveTaxFiscalMemory $approveTaxFiscalMemory,
        WorkspaceTaxFiscalMemoryController $fiscalMemories,
    ): RedirectResponse {
        return $fiscalMemories->approveMemory(
            $workspace,
            $memory,
            $request,
            $approveTaxFiscalMemory,
        );
    }

    public function storeCredentialReference(
        Workspace $workspace,
        int $memory,
        Request $request,
        RegisterTaxCredential $registerTaxCredential,
        WorkspaceTaxFiscalMemoryController $fiscalMemories,
    ): RedirectResponse {
        return $fiscalMemories->registerCredential(
            $workspace,
            $memory,
            $request,
            $registerTaxCredential,
        );
    }

    public function activateCredential(
        Workspace $workspace,
        int $credential,
        Request $request,
        CurrentTenant $currentTenant,
        ApproveTaxCredential $approveTaxCredential,
        WorkspaceTaxFiscalMemoryController $fiscalMemories,
    ): RedirectResponse {
        $tenant = $currentTenant->require();
        $record = DB::table('tax_credentials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $credential)
            ->first(['tax_fiscal_memory_id']);

        abort_unless($record, 404);

        return $fiscalMemories->approveCredential(
            $workspace,
            (int) $record->tax_fiscal_memory_id,
            $credential,
            $request,
            $approveTaxCredential,
        );
    }

    public function revokeCredential(
        Workspace $workspace,
        int $credential,
        Request $request,
        CurrentTenant $currentTenant,
        DisableTaxCredential $disableTaxCredential,
        WorkspaceTaxFiscalMemoryController $fiscalMemories,
    ): RedirectResponse {
        $tenant = $currentTenant->require();
        $record = DB::table('tax_credentials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $credential)
            ->first(['tax_fiscal_memory_id']);

        abort_unless($record, 404);

        return $fiscalMemories->disableCredential(
            $workspace,
            (int) $record->tax_fiscal_memory_id,
            $credential,
            $request,
            $disableTaxCredential,
        );
    }
}
