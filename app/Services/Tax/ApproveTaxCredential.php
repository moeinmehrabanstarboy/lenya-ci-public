<?php

namespace App\Services\Tax;

use App\Models\TaxCredential;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use App\Services\Tax\Credentials\TaxCertificateInspector;
use App\Services\Tax\Credentials\TaxCredentialKeyProvider;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ApproveTaxCredential
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceAuthorization $authorization,
        private readonly WorkspacePermission $permissions,
        private readonly EntitlementService $entitlements,
        private readonly TaxCredentialKeyProvider $keyProvider,
        private readonly TaxCertificateInspector $certificateInspector,
    ) {}

    public function execute(
        Workspace $workspace,
        User $reviewer,
        int $memoryId,
        int $credentialId,
    ): void {
        $tenant = $this->currentTenant->require();

        DB::transaction(function () use ($workspace, $reviewer, $memoryId, $credentialId, $tenant): void {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($lockedWorkspace->isBusiness() && ! $lockedWorkspace->isArchived(), 404);
            $this->authorization->assertCanManage(
                $lockedWorkspace,
                $tenant,
                $reviewer,
                true,
                'tax_invoices.manage',
            );
            $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $lockedWorkspace);

            $membership = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('user_id', $reviewer->getKey())
                ->where('status', 'active')
                ->first(['role']);

            abort_unless($membership, 403);
            $role = (string) $membership->role;
            $this->permissions->assert($role, 'tax_invoices.manage', (int) $lockedWorkspace->getKey());
            abort_unless(in_array($role, ['owner', 'admin'], true), 403);

            $memory = DB::table('tax_fiscal_memories as memories')
                ->join('tax_invoice_profiles as profiles', function ($join): void {
                    $join->on('profiles.id', '=', 'memories.tax_profile_id')
                        ->on('profiles.tenant_id', '=', 'memories.tenant_id')
                        ->on('profiles.workspace_id', '=', 'memories.workspace_id');
                })
                ->where('memories.tenant_id', $tenant->getKey())
                ->where('memories.workspace_id', $lockedWorkspace->getKey())
                ->where('memories.id', $memoryId)
                ->lockForUpdate()
                ->first([
                    'memories.status',
                    'profiles.branch_id',
                ]);

            abort_unless($memory, 404);

            if ($memory->status !== 'verified') {
                throw ValidationException::withMessages([
                    'credential' => 'حافظه مالیاتی باید ابتدا در Lenya تأیید داخلی شده باشد.',
                ]);
            }

            $credential = TaxCredential::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('tax_fiscal_memory_id', $memoryId)
                ->whereKey($credentialId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($credential->status !== 'pending_review') {
                throw ValidationException::withMessages([
                    'credential' => 'فقط اعتبارنامه در انتظار بررسی داخلی قابل تأیید است.',
                ]);
            }

            if ((int) $credential->created_by === (int) $reviewer->getKey()) {
                throw ValidationException::withMessages([
                    'credential' => 'تأییدکننده اعتبارنامه باید با ثبت‌کننده آن متفاوت باشد.',
                ]);
            }

            if (! $this->keyProvider->isAvailable()
                || $credential->provider_key !== $this->keyProvider->driverName()) {
                throw ValidationException::withMessages([
                    'credential' => 'ارائه‌دهنده امن کلید در دسترس نیست یا با اعتبارنامه مطابقت ندارد.',
                ]);
            }

            try {
                $metadata = $this->certificateInspector->inspect((string) $credential->certificate_pem);

                if (! hash_equals(
                    (string) $credential->certificate_fingerprint,
                    $metadata->fingerprint,
                )) {
                    throw ValidationException::withMessages([
                        'credential' => 'اثر انگشت گواهی با اطلاعات ثبت‌شده مطابقت ندارد.',
                    ]);
                }

                $this->keyProvider->assertKeyMatchesCertificate(
                    (string) $credential->key_reference,
                    (string) $credential->certificate_pem,
                );
            } catch (ValidationException $exception) {
                throw $exception;
            } catch (Throwable) {
                throw ValidationException::withMessages([
                    'credential' => 'بررسی گواهی و تطابق کلید در زیرساخت امن انجام نشد.',
                ]);
            }

            $now = now();

            $previousActive = TaxCredential::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('tax_fiscal_memory_id', $memoryId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->get();

            foreach ($previousActive as $previous) {
                $previous->update(['status' => 'superseded']);

                DB::table('tax_credential_events')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $lockedWorkspace->getKey(),
                    'tax_credential_id' => $previous->getKey(),
                    'event_key' => 'superseded_local',
                    'summary' => 'نسخه جدید در Lenya فعال شد؛ این رویداد گواهی قبلی را در سامانه مرجع ابطال نمی‌کند.',
                    'actor_user_id' => $reviewer->getKey(),
                    'occurred_at' => $now,
                    'created_at' => $now,
                ]);
            }

            $credential->update(['status' => 'active']);

            DB::table('tax_credential_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'tax_credential_id' => $credential->getKey(),
                'event_key' => 'approved_internal',
                'summary' => 'اعتبارنامه برای استفاده داخلی در Lenya فعال شد؛ این اقدام تأیید سازمان امور مالیاتی نیست.',
                'actor_user_id' => $reviewer->getKey(),
                'occurred_at' => $now,
                'created_at' => $now,
            ]);
        });
    }
}
