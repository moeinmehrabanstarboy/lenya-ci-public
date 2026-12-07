<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\TaxFiscalMemory;
use App\Models\Workspace;
use App\Services\Tax\ApproveTaxCredential;
use App\Services\Tax\ApproveTaxFiscalMemory;
use App\Services\Tax\CreateTaxFiscalMemory;
use App\Services\Tax\SubmitTaxFiscalMemoryForReview;
use App\Services\Tax\Credentials\TaxCredentialKeyProvider;
use App\Services\Tax\Credentials\TaxCredentialProviderUnavailable;
use App\Services\Tax\DisableTaxCredential;
use App\Services\Tax\RegisterTaxCredential;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class WorkspaceTaxFiscalMemoryController extends Controller
{
    public function index(
        Workspace $workspace,
        Request $request,
        CurrentTenant $currentTenant,
        WorkspacePermission $permissions,
        TaxCredentialKeyProvider $keyProvider,
    ): Response {
        $tenant = $currentTenant->require();

        $lockedWorkspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspace->getKey())
            ->firstOrFail();

        abort_unless($lockedWorkspace->isBusiness() && ! $lockedWorkspace->isArchived(), 404);

        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('user_id', $request->user()->getKey())
            ->where('status', 'active')
            ->first(['role']);

        abort_unless($membership, 403);

        $role = (string) $membership->role;
        $workspaceId = (int) $lockedWorkspace->getKey();
        $permissions->assert($role, 'tax_invoices.view', $workspaceId);

        $branchScope = in_array($role, ['owner', 'admin'], true)
            ? null
            : DB::table('branch_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('user_id', $request->user()->getKey())
                ->where('status', 'active')
                ->pluck('branch_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

        $canManage = $permissions->allows($role, 'tax_invoices.manage', $workspaceId);
        $canReview = $canManage && in_array($role, ['owner', 'admin'], true);

        $visibleProfiles = DB::table('tax_invoice_profiles as profiles')
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'profiles.branch_id')
                    ->on('branches.tenant_id', '=', 'profiles.tenant_id')
                    ->on('branches.workspace_id', '=', 'profiles.workspace_id');
            })
            ->where('profiles.tenant_id', $tenant->getKey())
            ->where('profiles.workspace_id', $workspaceId)
            ->when($branchScope !== null, fn ($query) => $query->where(function ($nested) use ($branchScope): void {
                $nested->whereNull('profiles.branch_id')
                    ->orWhereIn('profiles.branch_id', $branchScope);
            }))
            ->orderBy('profiles.scope_key')
            ->get([
                'profiles.id',
                'profiles.branch_id',
                'profiles.seller_legal_name',
                'branches.name as branch_name',
            ]);

        $profileIds = $visibleProfiles->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        $memoryModels = TaxFiscalMemory::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->whereIn('tax_profile_id', $profileIds)
            ->orderByDesc('id')
            ->get();

        $profileMap = $visibleProfiles->keyBy('id');
        $branchIds = $visibleProfiles->pluck('branch_id')
            ->filter()
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->all();

        $branchNames = $branchIds === []
            ? collect()
            : DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->whereIn('id', $branchIds)
                ->pluck('name', 'id');

        $memories = $memoryModels->map(function (TaxFiscalMemory $memory) use ($profileMap, $branchNames): array {
            $identifier = (string) $memory->fiscal_memory_identifier;
            $identifierLength = mb_strlen($identifier);
            $profile = $profileMap->get((int) $memory->tax_profile_id);

            return [
                'id' => (int) $memory->getKey(),
                'label' => (string) $memory->label,
                'maskedIdentifier' => $identifierLength <= 4
                    ? str_repeat('•', $identifierLength)
                    : '••••'.mb_substr($identifier, -4),
                'profileId' => (int) $memory->tax_profile_id,
                'profileLabel' => (string) ($profile->seller_legal_name ?? 'پروفایل مالیاتی'),
                'branchId' => $profile?->branch_id === null ? null : (int) $profile->branch_id,
                'branchName' => $profile?->branch_id === null
                    ? null
                    : ($branchNames[$profile->branch_id] ?? null),
                'environment' => (string) $memory->environment,
                'status' => (string) $memory->status,
                'createdAt' => $memory->created_at?->toIso8601String(),
            ];
        })->values();

        $memoryIds = $memories->pluck('id')->all();

        $credentials = ! $canManage || $memoryIds === []
            ? collect()
            : DB::table('tax_credentials')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->whereIn('tax_fiscal_memory_id', $memoryIds)
                ->orderByDesc('version')
                ->get([
                    'id',
                    'tax_fiscal_memory_id',
                    'version',
                    'provider_key',
                    'certificate_fingerprint',
                    'certificate_serial',
                    'certificate_valid_from',
                    'certificate_valid_until',
                    'status',
                    'created_at',
                ])
                ->map(static fn (object $credential): array => [
                    'id' => (int) $credential->id,
                    'memoryId' => (int) $credential->tax_fiscal_memory_id,
                    'version' => (int) $credential->version,
                    'providerKey' => (string) $credential->provider_key,
                    'certificateFingerprint' => (string) $credential->certificate_fingerprint,
                    'certificateSerial' => $credential->certificate_serial,
                    'validFrom' => $credential->certificate_valid_from,
                    'validUntil' => $credential->certificate_valid_until,
                    'status' => (string) $credential->status,
                    'createdAt' => $credential->created_at,
                ]);

        $creatableProfiles = $visibleProfiles
            ->filter(fn (object $profile): bool => $canManage
                && ($branchScope === null || ($profile->branch_id !== null
                    && in_array((int) $profile->branch_id, $branchScope, true))))
            ->map(static fn (object $profile): array => [
                'id' => (int) $profile->id,
                'label' => (string) $profile->seller_legal_name
                    .($profile->branch_name ? ' — '.$profile->branch_name : ''),
            ])
            ->values();

        $fingerprintKey = config('tax.self_tsp.identifier_hmac_key');

        return Inertia::render('workspaces/tax-invoices/fiscal-memories/index', [
            'workspace' => [
                'id' => $workspaceId,
                'name' => (string) $lockedWorkspace->name,
            ],
            'canManage' => $canManage,
            'canReview' => $canReview,
            'keyProviderAvailable' => $keyProvider->isAvailable(),
            'fingerprintingAvailable' => is_string($fingerprintKey) && strlen($fingerprintKey) >= 32,
            'profiles' => $creatableProfiles,
            'memories' => $memories,
            'credentials' => $credentials,
        ]);
    }

    public function store(
        Workspace $workspace,
        Request $request,
        CreateTaxFiscalMemory $createTaxFiscalMemory,
    ): RedirectResponse {
        $validated = $request->validate([
            'tax_profile_id' => ['required', 'integer', 'min:1'],
            'label' => ['required', 'string', 'min:1', 'max:100'],
            'fiscal_memory_identifier' => ['required', 'string', 'min:1', 'max:128'],
        ]);

        $fingerprintKey = config('tax.self_tsp.identifier_hmac_key');

        if (! is_string($fingerprintKey) || strlen($fingerprintKey) < 32) {
            throw ValidationException::withMessages([
                'fiscal_memory_identifier' => 'ثبت حافظه تا زمان پیکربندی کلید امن HMAC در سرور در دسترس نیست.',
            ]);
        }

        $createTaxFiscalMemory->execute(
            $workspace,
            $request->user(),
            (int) $validated['tax_profile_id'],
            $validated['label'],
            $validated['fiscal_memory_identifier'],
        );

        return redirect()
            ->route('workspaces.tax-invoices.fiscal-memories.index', ['workspace' => $workspace->getKey()])
            ->with('status', 'حافظه مالیاتی با موفقیت ثبت شد.');
    }

    public function submitMemoryForReview(
        Workspace $workspace,
        int $memory,
        Request $request,
        SubmitTaxFiscalMemoryForReview $submitTaxFiscalMemoryForReview,
    ): RedirectResponse {
        $submitTaxFiscalMemoryForReview->execute(
            $workspace,
            $request->user(),
            $memory,
        );

        return redirect()
            ->route('workspaces.tax-invoices.fiscal-memories.index', ['workspace' => $workspace->getKey()])
            ->with('status', 'حافظه برای بررسی داخلی ارسال شد؛ این وضعیت تأیید سازمان امور مالیاتی نیست.');
    }

    public function approveMemory(
        Workspace $workspace,
        int $memory,
        Request $request,
        ApproveTaxFiscalMemory $approveTaxFiscalMemory,
    ): RedirectResponse {
        $approveTaxFiscalMemory->execute(
            $workspace,
            $request->user(),
            $memory,
        );

        return redirect()
            ->route('workspaces.tax-invoices.fiscal-memories.index', ['workspace' => $workspace->getKey()])
            ->with('status', 'حافظه در Lenya توسط تأییدکننده مستقل تأیید داخلی شد.');
    }

    public function approveCredential(
        Workspace $workspace,
        int $memory,
        int $credential,
        Request $request,
        ApproveTaxCredential $approveTaxCredential,
    ): RedirectResponse {
        $approveTaxCredential->execute(
            $workspace,
            $request->user(),
            $memory,
            $credential,
        );

        return redirect()
            ->route('workspaces.tax-invoices.fiscal-memories.index', ['workspace' => $workspace->getKey()])
            ->with('status', 'اعتبارنامه برای استفاده داخلی در Lenya فعال شد؛ گواهی در سامانه مرجع تغییر نکرده است.');
    }

    public function disableCredential(
        Workspace $workspace,
        int $memory,
        int $credential,
        Request $request,
        DisableTaxCredential $disableTaxCredential,
    ): RedirectResponse {
        $disableTaxCredential->execute(
            $workspace,
            $request->user(),
            $memory,
            $credential,
        );

        return redirect()
            ->route('workspaces.tax-invoices.fiscal-memories.index', ['workspace' => $workspace->getKey()])
            ->with('status', 'اعتبارنامه فقط در Lenya غیرفعال شد؛ وضعیت آن در سامانه مرجع تغییر نکرده است.');
    }

    public function registerCredential(
        Workspace $workspace,
        int $memory,
        Request $request,
        RegisterTaxCredential $registerTaxCredential,
    ): RedirectResponse {
        $validated = $request->validate([
            'key_reference' => ['required', 'string', 'min:1', 'max:2048'],
            'certificate_pem' => ['required', 'string', 'min:1', 'max:1000000'],
        ]);

        try {
            $registerTaxCredential->execute(
                $workspace,
                $request->user(),
                $memory,
                $validated['key_reference'],
                $validated['certificate_pem'],
            );
        } catch (TaxCredentialProviderUnavailable) {
            throw ValidationException::withMessages([
                'key_reference' => 'ارائه‌دهنده امن کلید (HSM/KMS) هنوز پیکربندی نشده است؛ هیچ کلید خصوصی در Lenya ذخیره نمی‌شود.',
            ]);
        }

        return redirect()
            ->route('workspaces.tax-invoices.fiscal-memories.index', ['workspace' => $workspace->getKey()])
            ->with('status', 'نسخه جدید اعتبارنامه ثبت شد و برای بررسی داخلی در انتظار تأیید است.');
    }
}
