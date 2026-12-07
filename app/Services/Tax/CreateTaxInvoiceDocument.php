<?php

namespace App\Services\Tax;

use App\Models\TaxFiscalMemory;
use App\Models\TaxInvoiceDocument;
use App\Models\TaxpayerProfile;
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
        array $payload,
    ): TaxInvoiceDocument {
        if ($fiscalMemoryId < 1
            || $sourceId < 1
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

            $idempotencyKey = 'taxdoc:'.$sourceType.':'.$sourceId.':memory:'.$fiscalMemoryId.':v1';
            $existing = TaxInvoiceDocument::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            $documentUid = $existing?->document_uid ?? (string) Str::uuid();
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
            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)
                    || (int) $existing->fiscal_memory_id !== (int) $memory->getKey()
                    || (int) $existing->taxpayer_profile_id !== (int) $taxpayer->getKey()
                    || (int) $existing->source_id !== $sourceId
                    || (string) $existing->source_type !== $sourceType
                    || (int) ($existing->branch_id ?? 0) !== (int) ($branchId ?? 0)) {
                    throw ValidationException::withMessages([
                        'document' => 'برای این سند مبدأ قبلاً سند داخلی دیگری با محتوای متفاوت ثبت شده است.',
                    ]);
                }

                return $existing;
            }

            return TaxInvoiceDocument::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $branchId,
                'taxpayer_profile_id' => $taxpayer->getKey(),
                'fiscal_memory_id' => $memory->getKey(),
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'revision' => 1,
                'document_uid' => $documentUid,
                'idempotency_key' => $idempotencyKey,
                'document_schema_version' => self::SCHEMA_VERSION,
                'official_schema_version' => null,
                'payload_ciphertext' => $json,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
            ]);
        });
    }
}
