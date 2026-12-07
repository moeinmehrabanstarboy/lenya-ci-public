<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\TaxCredential;
use App\Models\TaxFiscalMemory;
use App\Models\TaxpayerProfile;
use App\Models\Workspace;
use App\Services\Tax\ActivateTaxCredential;
use App\Services\Tax\RegisterTaxCredentialReference;
use App\Services\Tax\RegisterTaxFiscalMemory;
use App\Services\Tax\RegisterTaxpayerProfile;
use App\Services\Tax\RevokeTaxCredential;
use App\Services\Tax\TaxCredentialProviderRegistry;
use App\Services\Tax\VerifyTaxFiscalMemory;
use App\Services\Tax\VerifyTaxpayerProfile;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class WorkspaceTaxRegistrationController extends Controller
{
    public function index(
        Workspace $workspace,
        Request $request,
        CurrentTenant $currentTenant,
        WorkspacePermission $permissions,
        TaxCredentialProviderRegistry $providerRegistry,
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

        $isTenantMember = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $request->user()->getKey())
            ->exists();
        abort_unless($isTenantMember, 403);

        $role = (string) $membership->role;
        $permissions->assert($role, 'tax_invoices.view', (int) $lockedWorkspace->getKey());

        $ownerOrAdmin = in_array($role, ['owner', 'admin'], true);
        $branchScope = $ownerOrAdmin
            ? null
            : DB::table('branch_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('user_id', $request->user()->getKey())
                ->where('status', 'active')
                ->pluck('branch_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

        $canManageMemories = $permissions->allows(
            $role,
            'tax_invoices.manage',
            (int) $lockedWorkspace->getKey(),
        );

        $taxpayers = TaxpayerProfile::query()
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->when(
                $branchScope !== null,
                fn ($query) => $query->whereHas(
                    'fiscalMemories',
                    fn ($memories) => $memories->whereIn('branch_id', $branchScope),
                ),
            )
            ->withCount([
                'fiscalMemories as fiscal_memory_count' => fn ($memories) => $memories
                    ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope)),
            ])
            ->orderBy('seller_legal_name')
            ->get()
            ->map(fn (TaxpayerProfile $profile): array => [
                'id' => (int) $profile->getKey(),
                'sellerLegalName' => $profile->seller_legal_name,
                'taxpayerIdentifierMasked' => $this->maskIdentifier($profile->taxpayer_identifier),
                'economicCodeMasked' => $this->maskIdentifier($profile->economic_code),
                'status' => $profile->status,
                'verifiedAt' => $profile->verified_at?->toIso8601String(),
                'fiscalMemoryCount' => (int) $profile->fiscal_memory_count,
            ])
            ->values();

        $memories = TaxFiscalMemory::query()
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope))
            ->with([
                'taxpayerProfile:id,seller_legal_name',
                'branch:id,name',
            ])
            ->orderByDesc('id')
            ->get()
            ->map(fn (TaxFiscalMemory $memory): array => [
                'id' => (int) $memory->getKey(),
                'taxpayerProfileId' => (int) $memory->taxpayer_profile_id,
                'sellerLegalName' => $memory->taxpayerProfile?->seller_legal_name,
                'branchId' => $memory->branch_id === null ? null : (int) $memory->branch_id,
                'branchName' => $memory->branch?->name,
                'identifierMasked' => $this->maskIdentifier($memory->fiscal_memory_identifier),
                'label' => $memory->label,
                'status' => $memory->status,
                'verifiedAt' => $memory->verified_at?->toIso8601String(),
                'credentialCount' => $memory->credentials()->count(),
            ])
            ->values();

        $canManageCredentials = $ownerOrAdmin;
        $credentials = $canManageCredentials
            ? TaxCredential::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->with('fiscalMemory:id,taxpayer_profile_id,branch_id,label')
                ->orderByDesc('id')
                ->limit(100)
                ->get([
                    'id',
                    'fiscal_memory_id',
                    'secret_provider',
                    'public_certificate_fingerprint',
                    'certificate_serial',
                    'valid_from',
                    'valid_until',
                    'status',
                    'activated_at',
                    'activated_by',
                    'created_at',
                ])
                ->map(static fn (TaxCredential $credential): array => [
                    'id' => (int) $credential->getKey(),
                    'fiscalMemoryId' => (int) $credential->fiscal_memory_id,
                    'fiscalMemoryLabel' => $credential->fiscalMemory?->label,
                    'secretProvider' => $credential->secret_provider,
                    'certificateFingerprintSuffix' => $credential->public_certificate_fingerprint === null
                        ? null
                        : substr($credential->public_certificate_fingerprint, -8),
                    'certificateSerial' => $credential->certificate_serial,
                    'validFrom' => $credential->valid_from?->toIso8601String(),
                    'validUntil' => $credential->valid_until?->toIso8601String(),
                    'status' => $credential->status === 'active' && $credential->valid_until?->isPast() ? 'expired' : $credential->status,
                    'activatedAt' => $credential->activated_at?->toIso8601String(),
                    'activatedBy' => $credential->activated_by === null ? null : (int) $credential->activated_by,
                    'createdAt' => $credential->created_at?->toIso8601String(),
                ])
                ->values()
            : collect();

        $branches = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('status', 'active')
            ->when($branchScope !== null, fn ($query) => $query->whereIn('id', $branchScope))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (object $branch): array => [
                'id' => (int) $branch->id,
                'name' => (string) $branch->name,
            ])
            ->values();

        return Inertia::render('workspaces/tax-invoices/registry', [
            'workspace' => [
                'id' => (int) $lockedWorkspace->getKey(),
                'name' => $lockedWorkspace->name,
            ],
            'taxpayers' => $taxpayers,
            'memories' => $memories,
            'credentials' => $credentials,
            'branches' => $branches,
            'canManageTaxpayers' => $ownerOrAdmin,
            'canManageMemories' => $canManageMemories,
            'canManageCredentials' => $canManageCredentials,
            'configuredCredentialProviders' => $providerRegistry->configuredProviderKeys(),
        ]);
    }

    public function storeTaxpayer(
        Workspace $workspace,
        Request $request,
        RegisterTaxpayerProfile $register,
    ): RedirectResponse {
        $data = $request->validate([
            'seller_legal_name' => ['required', 'string', 'min:2', 'max:180'],
            'taxpayer_identifier' => ['required', 'string', 'min:3', 'max:64'],
            'economic_code' => ['nullable', 'string', 'max:64'],
        ]);

        $register->execute(
            $workspace,
            $request->user(),
            $data['seller_legal_name'],
            $data['taxpayer_identifier'],
            $data['economic_code'] ?? null,
        );

        return back()->with('success', 'پروفایل مؤدی ثبت شد؛ شناسه‌ها در پایگاه داده رمزنگاری می‌شوند.');
    }

    public function storeFiscalMemory(
        Workspace $workspace,
        Request $request,
        RegisterTaxFiscalMemory $register,
    ): RedirectResponse {
        $data = $request->validate([
            'taxpayer_profile_id' => ['required', 'integer', 'min:1'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'fiscal_memory_identifier' => ['required', 'string', 'min:2', 'max:512'],
            'label' => ['nullable', 'string', 'max:120'],
        ]);

        $register->execute(
            $workspace,
            $request->user(),
            (int) $data['taxpayer_profile_id'],
            isset($data['branch_id']) && $data['branch_id'] !== '' ? (int) $data['branch_id'] : null,
            $data['fiscal_memory_identifier'],
            $data['label'] ?? null,
        );

        return back()->with('success', 'حافظه مالیاتی به‌صورت پیش‌نویس ثبت شد.');
    }

    public function storeCredentialReference(
        Workspace $workspace,
        int $memory,
        Request $request,
        RegisterTaxCredentialReference $register,
    ): RedirectResponse {
        $data = $request->validate([
            'secret_provider' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z][A-Za-z0-9._-]{1,39}$/'],
            'secret_reference' => ['required', 'string', 'max:1024', 'regex:/^[A-Za-z][A-Za-z0-9+.-]{1,39}:[^\s]+$/'],
            'public_certificate_fingerprint' => ['required', 'string', 'regex:/^[A-Fa-f0-9]{64}$/'],
            'certificate_serial' => ['nullable', 'string', 'max:128'],
            'valid_from' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date'],
        ]);

        $register->execute($workspace, $request->user(), $memory, $data);

        return back()->with('success', 'ارجاع اعتبارنامه ثبت شد؛ Secret Manager هنوز به سامانه متصل یا اعتبارنامه فعال نشده است.');
    }

    public function verifyTaxpayer(
        Workspace $workspace,
        int $taxpayer,
        Request $request,
        VerifyTaxpayerProfile $verify,
    ): RedirectResponse {
        $request->validate([
            'confirmed' => ['required', 'accepted'],
        ]);

        $verify->execute($workspace, $request->user(), $taxpayer);

        return back()->with(
            'success',
            'تأیید داخلی پروفایل مؤدی ثبت شد؛ این اقدام به معنی تأیید سازمان امور مالیاتی نیست.',
        );
    }

    public function verifyFiscalMemory(
        Workspace $workspace,
        int $memory,
        Request $request,
        VerifyTaxFiscalMemory $verify,
    ): RedirectResponse {
        $request->validate([
            'confirmed' => ['required', 'accepted'],
        ]);

        $verify->execute($workspace, $request->user(), $memory);

        return back()->with(
            'success',
            'تأیید داخلی حافظه مالیاتی ثبت شد؛ این اقدام به معنی تأیید سازمان امور مالیاتی نیست.',
        );
    }

    public function activateCredential(
        Workspace $workspace,
        int $credential,
        Request $request,
        ActivateTaxCredential $activate,
    ): RedirectResponse {
        $request->validate([
            'confirmed' => ['required', 'accepted'],
        ]);

        $activate->execute($workspace, $request->user(), $credential);

        return back()->with(
            'success',
            'اثر انگشت و بازه اعتبار گواهی عمومی با Secret Manager تطبیق داده شد؛ بررسی زنجیره اعتماد رسمی و ارسال صورتحساب هنوز فعال نیست.',
        );
    }

    public function revokeCredential(
        Workspace $workspace,
        int $credential,
        Request $request,
        RevokeTaxCredential $revoke,
    ): RedirectResponse {
        $data = $request->validate([
            'reason_code' => [
                'required',
                'string',
                'in:operator_request,credential_compromised,key_rotation,certificate_expired,taxpayer_offboarding',
            ],
        ]);

        $revoke->execute(
            $workspace,
            $request->user(),
            $credential,
            $data['reason_code'],
        );

        return back()->with('success', 'اعتبارنامه غیرفعال شد و دسترسی امضا از طریق آن مسدود گردید.');
    }

    private function maskIdentifier(?string $identifier, int $visible = 4): ?string
    {
        if ($identifier === null || $identifier === '') {
            return null;
        }

        $length = mb_strlen($identifier);

        return $length <= $visible
            ? str_repeat('•', $length)
            : '••••'.mb_substr($identifier, -$visible);
    }
}
