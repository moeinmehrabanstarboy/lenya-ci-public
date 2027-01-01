<?php

namespace App\Services\Tax;

use App\Models\User;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use App\Services\Tax\Protocol\TaxIitpV79InvoiceSchemaNormalizer;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Stores an operator-reviewed issuance payload and opens the schema gate.
 *
 * The normalizer validates the versioned field inventory only. The operator
 * attests that the invoice has also been checked against the applicable
 * official issuance rules and tax calculations.
 */
final class ApproveTaxInvoiceProviderSchema
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceAuthorization $authorization,
        private readonly WorkspacePermission $permissions,
        private readonly EntitlementService $entitlements,
        private readonly TaxIitpV79InvoiceSchemaNormalizer $normalizer,
    ) {}

    public function execute(
        Workspace $workspace,
        User $actor,
        int $submissionId,
        ?array $providerInvoice,
        bool $officialSchemaReviewed,
    ): void {
        if (! $officialSchemaReviewed) {
            throw ValidationException::withMessages([
                'confirm_official_schema_review' => 'تأیید اپراتور برای بررسی سند با ضوابط رسمی الزامی است.',
            ]);
        }

        $tenant = $this->currentTenant->require();

        DB::transaction(function () use (
            $tenant,
            $workspace,
            $actor,
            $submissionId,
            $providerInvoice,
        ): void {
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
            abort_unless(in_array($role, ['owner', 'admin'], true), 403);

            $submission = DB::table('tax_invoice_outbox')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $submissionId)
                ->lockForUpdate()
                ->first();

            abort_unless($submission, 404);

            if ($submission->status !== 'awaiting_provider'
                || $submission->provider_key !== 'unconfigured'
                || $submission->tax_profile_id === null
                || (int) $submission->attempts !== 0
                || $submission->dispatch_lease_token !== null) {
                throw ValidationException::withMessages([
                    'submission' => 'فقط Snapshot بدون تلاش ارسال و در وضعیت انتظار Provider قابل تأیید Schema است.',
                ]);
            }

            $attemptExists = DB::table('tax_invoice_submission_attempts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('submission_id', $submissionId)
                ->exists();

            if ($attemptExists) {
                throw ValidationException::withMessages([
                    'submission' => 'برای Snapshot دارای سابقه تلاش ارسال، تأیید Schema مجدد مجاز نیست.',
                ]);
            }

            $profile = DB::table('tax_invoice_profiles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $submission->tax_profile_id)
                ->lockForUpdate()
                ->first(['id', 'branch_id', 'taxpayer_identifier', 'environment', 'provider_key', 'status']);

            $profileTin = null;

            if ($profile !== null && filled($profile->taxpayer_identifier)) {
                try {
                    $profileTin = Crypt::decryptString((string) $profile->taxpayer_identifier);
                } catch (DecryptException) {
                    throw ValidationException::withMessages([
                        'tax_profile' => 'شناسه مؤدی ذخیره‌شده قابل رمزگشایی نیست؛ ارسال متوقف شد.',
                    ]);
                }
            }

            if (! $profile
                || $profile->status !== 'ready_for_sandbox'
                || $profile->environment !== 'sandbox'
                || $profile->provider_key !== 'unconfigured'
                || trim((string) $profileTin) === '') {
                throw ValidationException::withMessages([
                    'tax_profile' => 'پروفایل مالیاتی باید معتبر، تأییدشده و آماده Sandbox باشد.',
                ]);
            }

            if ((int) ($profile->branch_id ?? 0) !== (int) ($submission->branch_id ?? 0)
                && $profile->branch_id !== null) {
                throw ValidationException::withMessages([
                    'tax_profile' => 'پروفایل مالیاتی به شعبه دیگری تعلق دارد.',
                ]);
            }

            $snapshotJson = Crypt::decryptString((string) $submission->payload_ciphertext);

            if (! hash_equals((string) $submission->payload_hash, hash('sha256', $snapshotJson))) {
                throw new RuntimeException('The encrypted internal invoice snapshot failed its integrity check.');
            }

            try {
                $snapshot = json_decode($snapshotJson, true, 512, JSON_THROW_ON_ERROR);
            } catch (Throwable $exception) {
                throw new RuntimeException('The encrypted internal invoice snapshot is not valid JSON.', 0, $exception);
            }

            if (! is_array($snapshot)
                || ($snapshot['provenance']['external_submission_performed'] ?? false) !== false) {
                throw new RuntimeException('Only a verified internal snapshot that has never been submitted can be approved.');
            }

            $invoiceSchemaVersion = (string) config('tax.self_tsp.invoice_schema_version', 'RC_IITP.IS_V7.9');
            $transportProtocolVersion = (string) config('tax.self_tsp.protocol_version', 'RC_TICS.IS_V1.1');

            if ($invoiceSchemaVersion !== 'RC_IITP.IS_V7.9'
                || $transportProtocolVersion !== 'RC_TICS.IS_V1.1') {
                throw ValidationException::withMessages([
                    'invoice_schema_version' => 'برای تأیید و ارسال، ترکیب نسخه جاری صدور V7.9 و انتقال V1.1 باید صریحاً انتخاب شده باشد.',
                ]);
            }

            $existingInvoice = $snapshot['provider_invoice'] ?? null;

            if (is_array($existingInvoice)) {
                if ($providerInvoice !== null && $providerInvoice !== $existingInvoice) {
                    throw ValidationException::withMessages([
                        'provider_invoice' => 'برای پیش‌نویس وابسته، payload ذخیره‌شده قابل جایگزینی در مرحله تأیید نیست.',
                    ]);
                }

                $invoice = $existingInvoice;
            } else {
                $invoice = $providerInvoice;
            }

            if (! is_array($invoice)) {
                throw ValidationException::withMessages([
                    'provider_invoice' => 'برای Snapshot داخلی، JSON صورتحساب منطبق با Schema V7.9 الزامی است.',
                ]);
            }

            try {
                $invoice = $this->normalizer->normalize($invoice);
            } catch (\InvalidArgumentException $exception) {
                throw ValidationException::withMessages([
                    'provider_invoice' => 'ساختار صورتحساب V7.9 معتبر نیست: '.$exception->getMessage(),
                ]);
            }

            $header = $invoice['header'];
            $taxId = $header['taxid'] ?? null;
            $sellerTin = $header['tins'] ?? null;

            if (! is_string($taxId)
                || preg_match('/^[A-Fa-f0-9]{22}$/D', $taxId) !== 1
                || ! is_string($sellerTin)
                || ! hash_equals(
                    trim((string) $profileTin),
                    trim($sellerTin),
                )) {
                throw ValidationException::withMessages([
                    'provider_invoice.header.tins' => 'شناسه اقتصادی فروشنده در tins باید دقیقاً با پروفایل بازبینی‌شده منطبق باشد و taxid شناسه یکتای ۲۲ کاراکتری صورتحساب است.',
                ]);
            }

            $kind = (string) ($submission->lifecycle_kind ?? 'original');

            if ($kind === 'original') {
                if ((string) ($header['ins'] ?? '') !== '1'
                    || ($header['irtaxid'] ?? null) !== null) {
                    throw ValidationException::withMessages([
                        'provider_invoice.header.ins' => 'صورتحساب اولیه باید ins=1 داشته باشد و به irtaxid سند دیگری ارجاع ندهد.',
                    ]);
                }
            } else {
                $this->assertLifecycleReference($tenant->getKey(), $lockedWorkspace->getKey(), $submission, $invoice);
            }

            $duplicateTaxId = DB::table('tax_invoice_outbox')
                ->where('provider_tax_id', strtoupper($taxId))
                ->where('id', '!=', $submissionId)
                ->exists();

            if ($duplicateTaxId) {
                throw ValidationException::withMessages([
                    'provider_invoice.header.taxid' => 'این taxid قبلاً در سامانه رزرو شده است.',
                ]);
            }

            if ($submission->provider_schema_verified_at !== null) {
                if ((string) ($submission->provider_tax_id ?? '') === strtoupper($taxId)
                    && ($snapshot['provider_invoice'] ?? null) === $invoice) {
                    return;
                }

                throw ValidationException::withMessages([
                    'submission' => 'Schema این Snapshot قبلاً تأیید شده و تغییر آن بدون Snapshot جدید مجاز نیست.',
                ]);
            }

            $now = now();
            $snapshot['provider_invoice'] = $invoice;
            $snapshot['invoice_schema_version'] = $invoiceSchemaVersion;
            $snapshot['provenance'] = array_merge($snapshot['provenance'] ?? [], [
                'source' => 'operator_reviewed_provider_invoice',
                'operator_schema_review_attested' => true,
                'schema_reviewed_by' => (int) $actor->getKey(),
                'schema_reviewed_at' => $now->toIso8601String(),
                'external_submission_performed' => false,
            ]);

            $approvedJson = json_encode(
                $snapshot,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            );

            if (strlen($approvedJson) > 1_000_000) {
                throw ValidationException::withMessages([
                    'provider_invoice' => 'حجم صورتحساب از حد مجاز یک مگابایت بیشتر است.',
                ]);
            }

            DB::table('tax_invoice_outbox')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $submissionId)
                ->update([
                    'payload_ciphertext' => Crypt::encryptString($approvedJson),
                    'payload_hash' => hash('sha256', $approvedJson),
                    'provider_tax_id' => strtoupper($taxId),
                    'provider_schema_verified_at' => $now,
                    'updated_at' => $now,
                ]);

            DB::table('tax_invoice_outbox_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'submission_id' => $submissionId,
                'event_key' => 'provider_schema_approved',
                'from_status' => 'awaiting_provider',
                'to_status' => 'awaiting_provider',
                'response_code' => $invoiceSchemaVersion,
                'response_summary' => 'اپراتور ساختار صورتحساب V7.9 را بررسی و تأیید کرد؛ ارسال تا تأیید جداگانه پروتکل و اتصال Provider غیرفعال می‌ماند.',
                'actor_user_id' => $actor->getKey(),
                'occurred_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('audit_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'actor_user_id' => $actor->getKey(),
                'event_key' => 'tax_invoice.outbox.provider_schema_approved',
                'subject_type' => 'tax_invoice_outbox',
                'subject_id' => $submissionId,
                'metadata' => json_encode([
                    'invoice_uid' => (string) $submission->invoice_uid,
                    'provider_tax_id' => strtoupper($taxId),
                    'invoice_schema_version' => $invoiceSchemaVersion,
                    'transport_protocol_version' => $transportProtocolVersion,
                    'operator_attestation' => true,
                    'payload_hash' => hash('sha256', $approvedJson),
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'occurred_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }, 3);
    }

    private function assertLifecycleReference(
        int|string $tenantId,
        int|string $workspaceId,
        object $submission,
        array $invoice,
    ): void {
        $subject = match ((string) $submission->lifecycle_kind) {
            'correction' => '2',
            'cancellation' => '3',
            'return' => '4',
            default => null,
        };

        $parent = DB::table('tax_invoice_outbox')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('id', $submission->related_submission_id)
            ->where('status', 'accepted')
            ->whereNotNull('confirmed_at')
            ->whereNotNull('provider_confirmation_reference_id')
            ->first();

        $parentTaxId = is_object($parent) ? (string) ($parent->provider_tax_id ?? '') : '';
        $parentTin = null;

        if ($parent) {
            $parentJson = Crypt::decryptString((string) $parent->payload_ciphertext);

            if (! hash_equals((string) $parent->payload_hash, hash('sha256', $parentJson))) {
                throw new RuntimeException('The accepted parent invoice snapshot failed its integrity check.');
            }

            $parentSnapshot = json_decode($parentJson, true, 512, JSON_THROW_ON_ERROR);
            $parentInvoice = $parentSnapshot['provider_invoice'] ?? $parentSnapshot;
            $parentTin = $parentInvoice['header']['tins'] ?? null;

            if (! is_string($parentInvoice['header']['taxid'] ?? null)
                || ! hash_equals($parentTaxId, strtoupper($parentInvoice['header']['taxid']))) {
                throw new RuntimeException('The accepted parent tax ID does not match its reserved outbox identifier.');
            }
        }

        if (! $parent
            || ($parent->lifecycle_kind ?? 'original') === 'cancellation'
            || $subject === null
            || (string) ($invoice['header']['ins'] ?? '') !== $subject
            || ! is_string($parentTaxId)
            || ! is_string($parentTin)
            || ! is_string($invoice['header']['tins'] ?? null)
            || ! hash_equals(trim($parentTin), trim($invoice['header']['tins']))
            || ! is_string($invoice['header']['irtaxid'] ?? null)
            || ! hash_equals($parentTaxId, strtoupper($invoice['header']['irtaxid']))
            || ! is_string($invoice['header']['taxid'] ?? null)
            || hash_equals($parentTaxId, strtoupper($invoice['header']['taxid']))) {
            throw ValidationException::withMessages([
                'provider_invoice.header.irtaxid' => 'نوع سند، taxid جدید و ارجاع irtaxid باید با سند پذیرفته‌شده مرجع سازگار باشد.',
            ]);
        }
    }
}
