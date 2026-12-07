<?php

namespace App\\Services\\Tax;

use App\\Models\\User;
use App\\Models\\Workspace;
use App\\Support\\Tenancy\\CurrentTenant;
use Illuminate\\Support\\Facades\\Crypt;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Str;
use Illuminate\\Validation\\ValidationException;
use RuntimeException;

final class CreateTaxInvoiceLifecycleRevision
{
    private const SUBJECTS = [
        'correction' => '2',
        'cancellation' => '3',
        'return' => '4',
    ];

    public function __construct(private readonly CurrentTenant $currentTenant) {}

    /**
     * Create an immutable linked revision draft. It is never transmitted here.
     * The caller must provide the full replacement invoice payload and the
     * original taxid must match the accepted original invoice.
     */
    public function execute(
        Workspace $workspace,
        User $actor,
        int $originalSubmissionId,
        string $kind,
        string $invoiceUid,
        string $idempotencyKey,
        array $payload,
    ): int {
        if (!isset(self::SUBJECTS[$kind]) || !Str::isUuid($invoiceUid)
            || preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
            throw ValidationException::withMessages(['lifecycle' => 'نوع سند یا شناسه‌های صورتحساب معتبر نیستند.']);
        }

        if (!is_array($payload['header'] ?? null)) {
            throw ValidationException::withMessages(['payload' => 'ساختار Header صورتحساب معتبر نیست.']);
        }

        $tenant = $this->currentTenant->require();
        $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($json) > 1_000_000) {
            throw ValidationException::withMessages(['payload' => 'حجم صورتحساب از حد مجاز بیشتر است.']);
        }
        $hash = hash('sha256', $json);

        return DB::transaction(function () use ($tenant, $workspace, $actor, $originalSubmissionId, $kind, $invoiceUid, $idempotencyKey, $payload, $json, $hash): int {
            $lockedWorkspace = Workspace::query()->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())->lockForUpdate()->firstOrFail();
            $original = DB::table('tax_invoice_outbox')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $originalSubmissionId)->lockForUpdate()->first();

            if (!$original || $original->status !== 'accepted' || $original->confirmed_at === null
                || ($original->lifecycle_kind ?? 'original') !== 'original'
                || $original->provider_confirmation_reference_id === null) {
                throw new RuntimeException('A lifecycle revision requires a tax-accepted original invoice with a confirmation reference.');
            }

            try {
                $originalJson = Crypt::decryptString((string) $original->payload_ciphertext);
                $originalPayload = json_decode($originalJson, true, 512, JSON_THROW_ON_ERROR);
            } catch (\\Throwable) {
                throw new RuntimeException('The original invoice snapshot cannot be verified.');
            }

            $originalTaxId = $originalPayload['header']['taxid'] ?? null;
            $subject = self::SUBJECTS[$kind];
            if (!is_string($originalTaxId) || $originalTaxId === ''
                || (string) ($payload['header']['ins'] ?? '') !== $subject
                || !is_string($payload['header']['irtaxid'] ?? null)
                || !hash_equals($originalTaxId, $payload['header']['irtaxid'])) {
                throw ValidationException::withMessages([
                    'payload.header.irtaxid' => 'نوع سند باید با گردش‌کار انتخاب‌شده منطبق باشد و شناسه مالیاتی سند اصلی را ارجاع دهد.',
                ]);
            }

            $existing = DB::table('tax_invoice_outbox')->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
            if ($existing) {
                if (!hash_equals((string) $existing->payload_hash, $hash)
                    || (string) $existing->invoice_uid !== $invoiceUid
                    || (int) ($existing->related_submission_id ?? 0) !== $originalSubmissionId
                    || (string) $existing->lifecycle_kind !== $kind) {
                    throw ValidationException::withMessages(['idempotency_key' => 'شناسه یکتا قبلاً برای سند دیگری استفاده شده است.']);
                }
                return (int) $existing->id;
            }

            if (DB::table('tax_invoice_outbox')->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())->where('invoice_uid', $invoiceUid)->exists()) {
                throw ValidationException::withMessages(['invoice_uid' => 'شناسه صورتحساب تکراری است.']);
            }

            $id = (int) DB::table('tax_invoice_outbox')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $original->branch_id,
                'tax_profile_id' => $original->tax_profile_id,
                'source_type' => 'tax_invoice_revision',
                'source_id' => $originalSubmissionId,
                'invoice_uid' => $invoiceUid,
                'idempotency_key' => $idempotencyKey,
                'payload_ciphertext' => Crypt::encryptString($json),
                'payload_hash' => $hash,
                'status' => 'awaiting_provider',
                'provider_key' => 'unconfigured',
                'attempts' => 0,
                'created_by' => $actor->getKey(),
                'lifecycle_kind' => $kind,
                'related_submission_id' => $originalSubmissionId,
                'official_subject_code' => $subject,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('tax_invoice_outbox_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'submission_id' => $id,
                'event_key' => 'lifecycle_revision_created',
                'from_status' => null,
                'to_status' => 'awaiting_provider',
                'response_code' => $subject,
                'response_summary' => 'پیش‌نویس صورتحساب وابسته ایجاد شد؛ ارسال خارجی غیرفعال است.',
                'actor_user_id' => $actor->getKey(),
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('tax_invoice_outbox_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'submission_id' => $originalSubmissionId,
                'event_key' => 'lifecycle_revision_linked',
                'from_status' => (string) $original->status,
                'to_status' => (string) $original->status,
                'response_code' => $subject,
                'response_summary' => 'یک سند اصلاحی/ابطالی/برگشت به این صورتحساب پیوند خورد.',
                'actor_user_id' => $actor->getKey(),
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $id;
        }, 3);
    }
}
