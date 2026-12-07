<?php

namespace App\Services\Tax;

use App\Models\User;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;

final class QueueTaxInvoiceSubmission
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspacePermission $permissions,
        private readonly EntitlementService $entitlements,
        private readonly TaxPayloadSafetyGuard $payloadSafety,
    ) {}

    /**
     * Persist a server-built invoice snapshot for later provider dispatch.
     *
     * This intentionally does not send anything to the Tax Administration.
     * The record stays in awaiting_provider until an independently verified
     * provider adapter and sandbox contract are configured.
     *
     * @throws JsonException
     */
    public function execute(
        Workspace $workspace,
        User $actor,
        ?int $branchId,
        string $sourceType,
        int $sourceId,
        string $invoiceUid,
        string $idempotencyKey,
        array $payload,
        ?int $taxInvoiceDocumentId = null,
    ): int {
        $tenant = $this->currentTenant->require();

        if ($sourceId < 1 || preg_match('/^[a-z][a-z0-9_]{1,47}$/', $sourceType) !== 1) {
            throw ValidationException::withMessages([
                'source' => 'مرجع سند مبدأ صورتحساب معتبر نیست.',
            ]);
        }

        if (! Str::isUuid($invoiceUid)) {
            throw ValidationException::withMessages([
                'invoice_uid' => 'شناسه یکتای صورتحساب باید UUID معتبر باشد.',
            ]);
        }

        if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'شناسه یکتای درخواست معتبر نیست.',
            ]);
        }

        if ($payload === []) {
            throw ValidationException::withMessages([
                'payload' => 'Snapshot صورتحساب خالی است.',
            ]);
        }

        $this->payloadSafety->assertSafe($payload);

        $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($json) > 1_000_000) {
            throw ValidationException::withMessages([
                'payload' => 'حجم Snapshot صورتحساب از حد مجاز یک مگابایت بیشتر است.',
            ]);
        }

        $payloadHash = hash('sha256', $json);

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $actor,
            $branchId,
            $sourceType,
            $sourceId,
            $invoiceUid,
            $idempotencyKey,
            $json,
            $payloadHash,
            $taxInvoiceDocumentId,
        ): int {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedWorkspace->isPersonal()) {
                throw ValidationException::withMessages([
                    'workspace' => 'ارسال صورتحساب مالیاتی فقط در فضای کاری کسب‌وکار فعال است.',
                ]);
            }
            $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $lockedWorkspace);

            $membership = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->first();

            abort_unless($membership, 403);
            $this->permissions->assert(
                (string) $membership->role,
                'tax_invoices.manage',
                (int) $lockedWorkspace->getKey(),
            );

            $branchScope = in_array((string) $membership->role, ['owner', 'admin'], true)
                ? null
                : DB::table('branch_memberships')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('user_id', $actor->getKey())
                    ->where('status', 'active')
                    ->pluck('branch_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all();

            if ($branchScope !== null && ($branchId === null || ! in_array($branchId, $branchScope, true))) {
                abort(403, 'دسترسی به صورتحساب این شعبه برای شما مجاز نیست.');
            }

            if ($branchId !== null && ! DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $branchId)
                ->where('status', 'active')
                ->exists()) {
                throw ValidationException::withMessages([
                    'branch_id' => 'شعبه صورتحساب در این فضای کاری معتبر نیست.',
                ]);
            }

            $taxDocument = null;
            $taxProfileId = null;

            if ($taxInvoiceDocumentId !== null) {
                if ($taxInvoiceDocumentId < 1) {
                    throw ValidationException::withMessages([
                        'tax_invoice_document_id' => 'شناسه سند داخلی صورتحساب معتبر نیست.',
                    ]);
                }

                $taxDocument = DB::table('tax_invoice_documents')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('id', $taxInvoiceDocumentId)
                    ->lockForUpdate()
                    ->first([
                        'id',
                        'source_type',
                        'source_id',
                        'branch_id',
                        'fiscal_memory_id',
                        'document_uid',
                        'payload_ciphertext',
                        'payload_hash',
                    ]);

                if (! $taxDocument
                    || (string) $taxDocument->source_type !== $sourceType
                    || (int) $taxDocument->source_id !== $sourceId
                    || (int) ($taxDocument->branch_id ?? 0) !== (int) ($branchId ?? 0)
                    || (string) $taxDocument->document_uid !== $invoiceUid
                    || ! hash_equals((string) $taxDocument->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'tax_invoice_document_id' => 'سند داخلی با Tenant، شعبه، شناسه و محتوای Outbox تطابق ندارد.',
                    ]);
                }
            } else {
                $profile = null;

                if ($branchId !== null) {
                    $profile = DB::table('tax_invoice_profiles')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $lockedWorkspace->getKey())
                        ->where('scope_key', 'branch:'.$branchId)
                        ->where('environment', 'sandbox')
                        ->where('status', 'ready_for_sandbox')
                        ->where('provider_key', 'unconfigured')
                        ->first(['id']);
                }

                if (! $profile && in_array((string) $membership->role, ['owner', 'admin'], true)) {
                    $profile = DB::table('tax_invoice_profiles')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $lockedWorkspace->getKey())
                        ->where('scope_key', 'workspace')
                        ->where('environment', 'sandbox')
                        ->where('status', 'ready_for_sandbox')
                        ->where('provider_key', 'unconfigured')
                        ->first(['id']);
                }

                if (! $profile) {
                    throw ValidationException::withMessages([
                        'tax_profile' => 'پروفایل پیش‌نویس مؤدی برای این شعبه یا کل فضای کاری ثبت نشده است.',
                    ]);
                }

                $taxProfileId = (int) $profile->id;
            }

            $existingByKey = DB::table('tax_invoice_outbox')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existingByKey) {
                if (! hash_equals((string) $existingByKey->payload_hash, $payloadHash)
                    || (string) $existingByKey->invoice_uid !== $invoiceUid
                    || (string) $existingByKey->source_type !== $sourceType
                    || (int) $existingByKey->source_id !== $sourceId
                    || (int) ($existingByKey->branch_id ?? 0) !== (int) ($branchId ?? 0)
                    || (int) ($existingByKey->tax_profile_id ?? 0) !== (int) ($taxProfileId ?? 0)
                    || (int) ($existingByKey->tax_invoice_document_id ?? 0) !== (int) ($taxInvoiceDocumentId ?? 0)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این شناسه یکتا قبلاً برای صورتحساب دیگری استفاده شده است.',
                    ]);
                }

                return (int) $existingByKey->id;
            }

            $existingInvoice = DB::table('tax_invoice_outbox')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('invoice_uid', $invoiceUid)
                ->lockForUpdate()
                ->first();

            if ($existingInvoice) {
                if (! hash_equals((string) $existingInvoice->payload_hash, $payloadHash)
                    || (string) $existingInvoice->source_type !== $sourceType
                    || (int) $existingInvoice->source_id !== $sourceId
                    || (int) ($existingInvoice->branch_id ?? 0) !== (int) ($branchId ?? 0)
                    || (int) ($existingInvoice->tax_profile_id ?? 0) !== (int) ($taxProfileId ?? 0)
                    || (int) ($existingInvoice->tax_invoice_document_id ?? 0) !== (int) ($taxInvoiceDocumentId ?? 0)) {
                    throw ValidationException::withMessages([
                        'invoice_uid' => 'این شناسه صورتحساب قبلاً به Snapshot یا سند مبدأ دیگری متصل شده است.',
                    ]);
                }

                return (int) $existingInvoice->id;
            }

            $submissionId = (int) DB::table('tax_invoice_outbox')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $branchId,
                'tax_profile_id' => $taxProfileId,
                'tax_invoice_document_id' => $taxInvoiceDocumentId,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'invoice_uid' => $invoiceUid,
                'idempotency_key' => $idempotencyKey,
                'payload_ciphertext' => $taxDocument === null
                    ? Crypt::encryptString($json)
                    : (string) $taxDocument->payload_ciphertext,
                'payload_hash' => $payloadHash,
                'status' => 'awaiting_provider',
                'provider_key' => 'unconfigured',
                'attempts' => 0,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('tax_invoice_outbox_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'submission_id' => $submissionId,
                'event_key' => 'snapshot_queued',
                'from_status' => null,
                'to_status' => 'awaiting_provider',
                'response_code' => null,
                'response_summary' => 'Snapshot رمزنگاری‌شده ثبت شد؛ ارسال تا تأیید Provider غیرفعال است.',
                'actor_user_id' => $actor->getKey(),
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('audit_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'actor_user_id' => $actor->getKey(),
                'event_key' => 'tax_invoice.outbox.queued',
                'subject_type' => 'tax_invoice_outbox',
                'subject_id' => $submissionId,
                'metadata' => json_encode([
                    'invoice_uid' => $invoiceUid,
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'branch_id' => $branchId,
                    'payload_hash' => $payloadHash,
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $submissionId;
        });
    }
}
