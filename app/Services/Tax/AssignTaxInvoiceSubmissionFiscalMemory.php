<?php

namespace App\Services\Tax;

use App\Models\TaxCredential;
use App\Models\TaxInvoiceOutboxFiscalAssignment;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use App\Services\Tax\Credentials\TaxCertificateInspector;
use App\Services\Tax\Credentials\TaxCredentialKeyProvider;
use App\Services\Tax\Credentials\TaxCredentialProviderUnavailable;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Binds an internal invoice snapshot to one verified fiscal memory and active
 * external-key credential. This does not submit the invoice or enable a worker.
 */
final class AssignTaxInvoiceSubmissionFiscalMemory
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
        User $actor,
        int $submissionId,
        int $memoryId,
        int $credentialId,
    ): int {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use (
            $workspace,
            $actor,
            $submissionId,
            $memoryId,
            $credentialId,
            $tenant,
        ): int {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($lockedWorkspace->isBusiness() && ! $lockedWorkspace->isArchived(), 404);
            $this->authorization->assertCanManage(
                $lockedWorkspace,
                $tenant,
                $actor,
                true,
                'tax_invoices.manage',
            );
            $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $lockedWorkspace);

            $membership = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->first(['role']);

            abort_unless($membership, 403);
            $role = (string) $membership->role;
            $this->permissions->assert($role, 'tax_invoices.manage', (int) $lockedWorkspace->getKey());

            $submission = DB::table('tax_invoice_outbox')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $submissionId)
                ->lockForUpdate()
                ->first([
                    'id',
                    'branch_id',
                    'tax_profile_id',
                    'invoice_uid',
                    'status',
                ]);

            abort_unless($submission, 404);

            if ($submission->status !== 'awaiting_provider' || $submission->tax_profile_id === null) {
                throw ValidationException::withMessages([
                    'submission' => 'فقط Snapshot دارای پروفایل و در انتظار Provider قابل اتصال به حافظه مالیاتی است.',
                ]);
            }

            $profile = DB::table('tax_invoice_profiles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $submission->tax_profile_id)
                ->lockForUpdate()
                ->first([
                    'id',
                    'branch_id',
                    'environment',
                    'provider_key',
                    'status',
                ]);

            abort_unless($profile, 404);

            if ($profile->status !== 'ready_for_sandbox'
                || $profile->environment !== 'sandbox'
                || $profile->provider_key !== 'unconfigured') {
                throw ValidationException::withMessages([
                    'submission' => 'پروفایل Snapshot دیگر در وضعیت آماده Sandbox نیست.',
                ]);
            }

            $submissionBranchId = $submission->branch_id === null ? null : (int) $submission->branch_id;
            $profileBranchId = $profile->branch_id === null ? null : (int) $profile->branch_id;

            if ($profileBranchId !== null && $profileBranchId !== $submissionBranchId) {
                throw ValidationException::withMessages([
                    'submission' => 'شعبه پروفایل با شعبه سند مبدأ صورتحساب یکسان نیست.',
                ]);
            }

            if (! in_array($role, ['owner', 'admin'], true)) {
                if ($profileBranchId === null || $submissionBranchId !== $profileBranchId) {
                    abort(403, 'اتصال حافظه مالیاتی فقط برای پروفایل و صورتحساب شعبه مجاز است.');
                }

                $hasBranchAccess = DB::table('branch_memberships')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('branch_id', $profileBranchId)
                    ->where('user_id', $actor->getKey())
                    ->where('status', 'active')
                    ->exists();

                abort_unless($hasBranchAccess, 403);
            }

            $memory = DB::table('tax_fiscal_memories')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('tax_profile_id', $profile->id)
                ->where('id', $memoryId)
                ->lockForUpdate()
                ->first([
                    'id',
                    'environment',
                    'status',
                ]);

            abort_unless($memory, 404);

            if ($memory->status !== 'verified' || $memory->environment !== $profile->environment) {
                throw ValidationException::withMessages([
                    'memory_id' => 'حافظه مالیاتی باید برای همین پروفایل و محیط، تأیید داخلی و فعال باشد.',
                ]);
            }

            $credential = TaxCredential::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('tax_fiscal_memory_id', $memoryId)
                ->whereKey($credentialId)
                ->lockForUpdate()
                ->first();

            if (! $credential) {
                abort(404);
            }

            if ($credential->status !== 'active'
                || $credential->provider_key !== $this->keyProvider->driverName()
                || $credential->certificate_valid_from === null
                || $credential->certificate_valid_until === null
                || $credential->certificate_valid_from->isFuture()
                || $credential->certificate_valid_until->isPast()) {
                throw ValidationException::withMessages([
                    'credential_id' => 'اعتبارنامه باید فعال، معتبر از نظر زمانی و متعلق به ارائه‌دهنده کلید پیکربندی‌شده باشد.',
                ]);
            }

            $existing = TaxInvoiceOutboxFiscalAssignment::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('submission_id', $submissionId)
                ->first();

            if ($existing) {
                if ((int) $existing->tax_fiscal_memory_id === $memoryId
                    && (int) $existing->tax_credential_id === $credentialId) {
                    return (int) $existing->getKey();
                }

                throw ValidationException::withMessages([
                    'submission' => 'برای این Snapshot قبلاً حافظه و اعتبارنامه ثبت شده‌اند؛ اتصال ثبت‌شده قابل جایگزینی نیست.',
                ]);
            }

            if (! $this->keyProvider->isAvailable()) {
                throw TaxCredentialProviderUnavailable::notConfigured();
            }

            try {
                $metadata = $this->certificateInspector->inspect((string) $credential->certificate_pem);

                if (! hash_equals((string) $credential->certificate_fingerprint, $metadata->fingerprint)
                    || $metadata->validFrom->isFuture()
                    || $metadata->validUntil->isPast()) {
                    throw ValidationException::withMessages([
                        'credential_id' => 'گواهی اعتبارنامه منقضی یا با اثر انگشت ثبت‌شده ناسازگار است.',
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
                    'credential_id' => 'تطبیق گواهی عمومی با کلید خارجی در ارائه‌دهنده امن انجام نشد.',
                ]);
            }

            $now = now();
            $assignmentId = (int) TaxInvoiceOutboxFiscalAssignment::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'submission_id' => $submissionId,
                'tax_profile_id' => (int) $profile->id,
                'tax_fiscal_memory_id' => $memoryId,
                'tax_credential_id' => (int) $credential->getKey(),
                'created_by' => $actor->getKey(),
                'created_at' => $now,
            ])->getKey();

            DB::table('tax_invoice_outbox_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'submission_id' => $submissionId,
                'event_key' => 'fiscal_assignment_created',
                'from_status' => 'awaiting_provider',
                'to_status' => 'awaiting_provider',
                'response_code' => null,
                'response_summary' => 'حافظه مالیاتی و نسخه اعتبارنامه برای Snapshot متصل شد؛ ارسال خارجی همچنان غیرفعال است.',
                'actor_user_id' => $actor->getKey(),
                'occurred_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('audit_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'actor_user_id' => $actor->getKey(),
                'event_key' => 'tax_invoice.outbox.fiscal_assignment_created',
                'subject_type' => 'tax_invoice_outbox',
                'subject_id' => $submissionId,
                'metadata' => json_encode([
                    'invoice_uid' => (string) $submission->invoice_uid,
                    'assignment_id' => $assignmentId,
                    'tax_fiscal_memory_id' => $memoryId,
                    'tax_credential_id' => (int) $credential->getKey(),
                    'certificate_fingerprint' => (string) $credential->certificate_fingerprint,
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'occurred_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return $assignmentId;
        });
    }
}
