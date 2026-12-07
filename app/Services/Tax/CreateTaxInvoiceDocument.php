<?php

namespace App\Services\Tax;

use App\Models\TaxFiscalMemory;
use App\Models\TaxInvoiceDocument;
use App\Models\TaxpayerProfile;
use App\Services\Audit\RecordAuditEvent;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;

final class CreateTaxInvoiceDocument
{
    public const SCHEMA_VERSION = 'lenya.tax-invoice.internal.v1';

    public function __construct(
        private readonly TaxWorkspaceAccess $access,
        private readonly TaxPayloadSafetyGuard $payloadSafety,
        private readonly RecordAuditEvent $audit,
    ) {}

    /**
     * Persist an immutable Lenya document. This is not an official tax invoice
     * and cannot be dispatched until an independently verified protocol adapter
     * is enabled.
     *
     * @throws JsonException
     */
    public function execute(
        Workspace $workspace,
        User $actor,
        int $fiscalMemoryId,
        ?int $branchId,
        string $sourceType,
        int $sourceId,
        int $revision,
        string $documentUid,
        array $payload,
    ): TaxInvoiceDocument {
        if ($fiscalMemoryId < 1
            || $sourceId < 1
            || $revision < 1
            || ! Str::isUuid($documentUid)
            || preg_match('/\A[a-z][a-z0-9_]{1,47}\z/', $sourceType) !== 1) {
            throw ValidationException::withMessages([
                'document' => 'دامنه سند داخلی صورتحساب معتبر نیست.',
            ]);
        }

        return DB::transaction(function () use (
            $workspace,
            $actor,
            $fiscalMemoryId,
            $branchId,
            $sourceType,
            $sourceId,
            $revision,
            $documentUid,
            $payload,
        ): TaxInvoiceDocument {
            $context = $this->access->requireManage($workspace, $actor, $branchId);
            $tenant = $context['tenant'];
            $lockedWorkspace = $context['workspace'];

            $memory = TaxFiscalMemory::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($fiscalMemoryId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($memory->branch_id !== null
                && (int) $memory->branch_id !== (int) ($branchId ?? 0)) {
                throw ValidationException::withMessages([
                    'fiscal_memory_id' => 'حافظه مالیاتی انتخاب‌شده متعلق به شعبه این فروش نیست.',
                ]);
            }

            $taxpayer = TaxpayerProfile::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($memory->taxpayer_profile_id)
                ->firstOrFail();

            if ($memory->branch_id === null && ! in_array($context['role'], ['owner', 'admin'], true)) {
                abort(403, 'حافظه مالیاتی در سطح Workspace فقط توسط مالک یا مدیر قابل استفاده است.');
            }

            if ($memory->status !== 'active'
                || $memory->verified_by === null
                || $memory->verified_at === null) {
                throw ValidationException::withMessages([
                    'fiscal_memory_id' => 'برای ایجاد سند داخلی صورتحساب، حافظه مالیاتی باید ابتدا توسط مالک یا مدیر تأیید داخلی شود.',
                ]);
            }

            if ($taxpayer->status !== 'active'
                || $taxpayer->verified_by === null
                || $taxpayer->verified_at === null) {
                throw ValidationException::withMessages([
                    'taxpayer' => 'برای ایجاد سند داخلی صورتحساب، پروفایل مؤدی باید ابتدا توسط مالک یا مدیر تأیید داخلی شود.',
                ]);
            }

            $idempotencyKey = 'taxdoc:'.$sourceType.':'.$sourceId.':revision:'.$revision;
            $existing = TaxInvoiceDocument::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ((int) $existing->fiscal_memory_id !== (int) $memory->getKey()
                    || (int) $existing->taxpayer_profile_id !== (int) $taxpayer->getKey()
                    || (int) $existing->source_id !== $sourceId
                    || (string) $existing->source_type !== $sourceType
                    || (int) $existing->revision !== $revision
                    || (int) ($existing->branch_id ?? 0) !== (int) ($branchId ?? 0)
                    || ! hash_equals((string) $existing->document_uid, $documentUid)) {
                    throw ValidationException::withMessages([
                        'document' => 'نسخه داخلی قبلی به حافظه مالیاتی یا دامنه دیگری متصل است؛ سند تغییر داده نشد.',
                    ]);
                }

                // Repeated requests reuse the original immutable bytes and hash.
                // Mutable catalog labels and generation timestamps must not create
                // a new document for the same source revision.
                return $existing;
            }

            $payload['internal_document'] = [
                'uid' => $documentUid,
                'schema_version' => self::SCHEMA_VERSION,
                'official_schema_version' => null,
                'taxpayer_profile_id' => (int) $taxpayer->getKey(),
                'fiscal_memory_id' => (int) $memory->getKey(),
                'fiscal_memory_identifier' => $memory->fiscal_memory_identifier,
                'external_submission_performed' => false,
                'official_tax_invoice_number' => null,
            ];

            $this->payloadSafety->assertSafe($payload);

            $json = json_encode(
                $payload,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            );
            if (strlen($json) > 1_000_000) {
                throw ValidationException::withMessages([
                    'document' => 'حجم سند داخلی صورتحساب از حد مجاز یک مگابایت بیشتر است.',
                ]);
            }

            $payloadHash = hash('sha256', $json);

            $document = TaxInvoiceDocument::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $branchId,
                'taxpayer_profile_id' => $taxpayer->getKey(),
                'fiscal_memory_id' => $memory->getKey(),
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'revision' => $revision,
                'document_uid' => $documentUid,
                'idempotency_key' => $idempotencyKey,
                'document_schema_version' => self::SCHEMA_VERSION,
                'official_schema_version' => null,
                'payload_ciphertext' => $json,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
            ]);

            $this->audit->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'tax.invoice_document.created',
                (int) $document->getKey(),
                [
                    'taxpayer_profile_id' => (int) $taxpayer->getKey(),
                    'fiscal_memory_id' => (int) $memory->getKey(),
                    'branch_id' => $branchId,
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'revision' => $revision,
                    'payload_hash' => $payloadHash,
                    'document_schema_version' => self::SCHEMA_VERSION,
                ],
            );

            return $document;
        });
    }
}
