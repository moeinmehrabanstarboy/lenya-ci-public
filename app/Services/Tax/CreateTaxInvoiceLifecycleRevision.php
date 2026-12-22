<?php

namespace App\Services\Tax;

use App\Models\User;
use App\Models\Workspace;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class CreateTaxInvoiceLifecycleRevision
{
    private const SUBJECTS = [
        'correction' => '2',
        'cancellation' => '3',
        'return' => '4',
    ];

    private const IMMUTABLE_HEADER_FIELDS = [
        'inty', 'inp', 'tob', 'bid', 'tinb', 'bpc', 'bbc', 'bpn', 'tins',
    ];

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceAuthorization $authorization,
    ) {}

    /**
     * Create an immutable linked revision draft. This method never transmits
     * an invoice to the tax authority.
     */
    public function execute(
        Workspace $workspace,
        User $actor,
        int $originalSubmissionId,
        string $kind,
        string $originalTaxId,
        string $invoiceUid,
        string $idempotencyKey,
        array $payload,
    ): int {
        if (! isset(self::SUBJECTS[$kind])
            || preg_match('/^[A-Fa-f0-9]{22}$/D', trim($originalTaxId)) !== 1
            || ! Str::isUuid($invoiceUid)
            || preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
            throw ValidationException::withMessages([
                'lifecycle' => 'نوع سند یا شناسه‌های صورتحساب معتبر نیستند.',
            ]);
        }

        if (! is_array($payload['header'] ?? null)) {
            throw ValidationException::withMessages([
                'payload' => 'ساختار Header صورتحساب معتبر نیست.',
            ]);
        }

        $tenant = $this->currentTenant->require();
        $requestFingerprint = $this->fingerprint([
            'kind' => $kind,
            'original_submission_id' => $originalSubmissionId,
            'original_tax_id' => strtoupper(trim($originalTaxId)),
            'invoice_uid' => strtolower($invoiceUid),
            'payload' => $payload,
        ]);

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $actor,
            $originalSubmissionId,
            $kind,
            $originalTaxId,
            $invoiceUid,
            $idempotencyKey,
            $payload,
            $requestFingerprint,
        ): int {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            // This service is a write boundary, not just a controller helper:
            // revalidate enabled account, active Tenant + Workspace membership,
            // role permission, Workspace state and plan entitlement here.
            $this->authorization->assertCanManage(
                $lockedWorkspace,
                $tenant,
                $actor,
                true,
                'tax_invoices.manage',
            );

            $original = DB::table('tax_invoice_outbox')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $originalSubmissionId)
                ->lockForUpdate()
                ->first();

            if (! $original
                || $original->status !== 'accepted'
                || $original->confirmed_at === null
                || ($original->lifecycle_kind ?? 'original') === 'cancellation'
                || $original->provider_confirmation_reference_id === null) {
                throw new RuntimeException(
                    'A lifecycle revision requires a tax-accepted original invoice with a confirmation reference.',
                );
            }

            try {
                $originalJson = Crypt::decryptString((string) $original->payload_ciphertext);

                if (! hash_equals((string) $original->payload_hash, hash('sha256', $originalJson))) {
                    throw new RuntimeException('The stored original invoice snapshot hash is invalid.');
                }

                $originalSnapshot = json_decode($originalJson, true, 512, JSON_THROW_ON_ERROR);
                $originalInvoice = $originalSnapshot['provider_invoice'] ?? $originalSnapshot;

                if (! is_array($originalInvoice)
                    || ! is_array($originalInvoice['header'] ?? null)
                    || ! is_array($originalInvoice['body'] ?? null)
                    || ! array_is_list($originalInvoice['body'])
                    || $originalInvoice['body'] === []) {
                    throw new RuntimeException('The accepted original invoice does not contain a complete provider invoice.');
                }
            } catch (Throwable $exception) {
                throw new RuntimeException('The stored original invoice snapshot cannot be verified.', 0, $exception);
            }

            $storedOriginalTaxId = $originalInvoice['header']['taxid'] ?? null;
            $storedOriginalTin = $originalInvoice['header']['tins'] ?? null;

            if (! is_string($storedOriginalTaxId)
                || preg_match('/^[A-Fa-f0-9]{22}$/D', $storedOriginalTaxId) !== 1
                || ! hash_equals(strtoupper($storedOriginalTaxId), strtoupper(trim($originalTaxId)))) {
                throw new RuntimeException('The accepted original invoice does not contain the supplied, verifiable 22-character taxid.');
            }

            if (! is_string($storedOriginalTin) || trim($storedOriginalTin) === '') {
                throw ValidationException::withMessages([
                    'original_tax_id' => 'صورتحساب پذیرفته‌شدهٔ مرجع فاقد TIN فروشنده در فیلد tins است و برای سند وابسته قابل استفاده نیست.',
                ]);
            }

            $storedOriginalTaxId = strtoupper($storedOriginalTaxId);
            $persistedParentTaxId = $original->provider_tax_id ?? null;

            if ($persistedParentTaxId !== null
                && ! hash_equals($storedOriginalTaxId, strtoupper((string) $persistedParentTaxId))) {
                throw new RuntimeException('The accepted original invoice tax ID conflicts with its reserved outbox identifier.');
            }

            if ($persistedParentTaxId === null) {
                $taxIdAlreadyReserved = DB::table('tax_invoice_outbox')
                    ->where('provider_tax_id', $storedOriginalTaxId)
                    ->where('id', '!=', $originalSubmissionId)
                    ->exists();

                if ($taxIdAlreadyReserved) {
                    throw ValidationException::withMessages([
                        'original_tax_id' => 'شناسه مالیاتی صورتحساب مرجع قبلاً برای صورتحساب دیگری رزرو شده است.',
                    ]);
                }

                $backfilledAt = now();

                DB::table('tax_invoice_outbox')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('id', $originalSubmissionId)
                    ->whereNull('provider_tax_id')
                    ->update([
                        'provider_tax_id' => $storedOriginalTaxId,
                        'updated_at' => $backfilledAt,
                    ]);

                DB::table('tax_invoice_outbox_events')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $lockedWorkspace->getKey(),
                    'submission_id' => $originalSubmissionId,
                    'event_key' => 'provider_tax_id_backfilled_from_accepted_invoice',
                    'from_status' => 'accepted',
                    'to_status' => 'accepted',
                    'response_code' => 'provider_tax_id_backfilled',
                    'response_summary' => 'شناسه مالیاتی از Snapshot رمزنگاری‌شدهٔ صورتحساب پذیرفته‌شده استخراج و پس از بررسی یکتایی رزرو شد.',
                    'actor_user_id' => $actor->getKey(),
                    'occurred_at' => $backfilledAt,
                    'created_at' => $backfilledAt,
                    'updated_at' => $backfilledAt,
                ]);

                DB::table('audit_events')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $lockedWorkspace->getKey(),
                    'actor_user_id' => $actor->getKey(),
                    'event_key' => 'tax_invoice.outbox.provider_tax_id_backfilled',
                    'subject_type' => 'tax_invoice_outbox',
                    'subject_id' => $originalSubmissionId,
                    'metadata' => json_encode([
                        'provider_tax_id' => $storedOriginalTaxId,
                        'source' => 'verified_accepted_encrypted_snapshot',
                        'payload_hash' => (string) $original->payload_hash,
                    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'occurred_at' => $backfilledAt,
                    'created_at' => $backfilledAt,
                    'updated_at' => $backfilledAt,
                ]);
            }

            $existing = DB::table('tax_invoice_outbox')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $existingJson = Crypt::decryptString((string) $existing->payload_ciphertext);
                if (! hash_equals((string) $existing->payload_hash, hash('sha256', $existingJson))) {
                    throw new RuntimeException('The stored lifecycle revision snapshot failed its integrity check.');
                }

                $existingSnapshot = json_decode($existingJson, true, 512, JSON_THROW_ON_ERROR);
                $existingFingerprint = $existingSnapshot['provenance']['request_fingerprint'] ?? null;

                if (! is_string($existingFingerprint)
                    || ! hash_equals($existingFingerprint, $requestFingerprint)
                    || (string) $existing->invoice_uid !== $invoiceUid
                    || (int) ($existing->related_submission_id ?? 0) !== $originalSubmissionId
                    || (string) $existing->lifecycle_kind !== $kind) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'شناسه یکتا قبلاً برای سند دیگری استفاده شده است.',
                    ]);
                }

                return (int) $existing->id;
            }

            $this->assertNoConflictingRevision(
                $tenant->getKey(),
                $lockedWorkspace->getKey(),
                $originalSubmissionId,
                $kind,
                (string) ($original->lifecycle_kind ?? 'original'),
            );

            $invoiceSchemaVersion = (string) config('tax.self_tsp.invoice_schema_version', 'RC_IITP.IS_V7.9');

            if ($invoiceSchemaVersion !== 'RC_IITP.IS_V7.9') {
                throw ValidationException::withMessages([
                    'invoice_schema_version' => 'اسناد وابسته فقط با استاندارد صدور صورتحساب RC_IITP.IS_V7.9 ساخته می‌شوند؛ RC_TICS نسخهٔ انتقال است.',
                ]);
            }

            $providerInvoice = $this->prepareInvoice(
                $originalInvoice,
                $payload,
                $kind,
                $storedOriginalTaxId,
                $invoiceSchemaVersion,
            );

            $childTaxId = strtoupper((string) $providerInvoice['header']['taxid']);

            if (DB::table('tax_invoice_outbox')->where('provider_tax_id', $childTaxId)->exists()) {
                throw ValidationException::withMessages([
                    'payload.header.taxid' => 'شناسه مالیاتی ۲۲ کاراکتری این صورتحساب قبلاً در سامانه رزرو شده است.',
                ]);
            }

            if (DB::table('tax_invoice_outbox')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('invoice_uid', $invoiceUid)
                ->exists()) {
                throw ValidationException::withMessages([
                    'invoice_uid' => 'شناسه صورتحساب تکراری است.',
                ]);
            }

            $snapshot = [
                'snapshot_schema' => 'lenya.tax_invoice_lifecycle_revision.v2',
                'provider_invoice' => $providerInvoice,
                'invoice_schema_version' => $invoiceSchemaVersion,
                'provenance' => [
                    'source' => 'accepted_original_invoice_lifecycle',
                    'request_fingerprint' => $requestFingerprint,
                    'official_schema_verified' => false,
                    'external_submission_performed' => false,
                ],
                'related_submission_id' => $originalSubmissionId,
            ];
            $json = json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            if (strlen($json) > 1_000_000) {
                throw ValidationException::withMessages([
                    'payload' => 'حجم صورتحساب از حد مجاز بیشتر است.',
                ]);
            }

            $hash = hash('sha256', $json);
            $subject = self::SUBJECTS[$kind];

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
                'provider_tax_id' => strtoupper((string) $providerInvoice['header']['taxid']),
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
                'response_summary' => 'پیش‌نویس صورتحساب وابسته با Snapshot مستقل و پیوند به سند پذیرفته‌شده ایجاد شد؛ ارسال خارجی غیرفعال است.',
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
                'response_summary' => 'یک سند اصلاحی/ابطالی/برگشت معتبر به این صورتحساب پیوند خورد.',
                'actor_user_id' => $actor->getKey(),
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $id;
        }, 3);
    }

    private function prepareInvoice(
        array $originalInvoice,
        array $payload,
        string $kind,
        string $originalTaxId,
        string $invoiceSchemaVersion,
    ): array {
        $subject = self::SUBJECTS[$kind];
        $header = array_replace($originalInvoice['header'], $payload['header']);

        $childTaxId = $header['taxid'] ?? null;
        $referenceTaxId = $payload['header']['irtaxid'] ?? $originalTaxId;
        $requestedSubject = $payload['header']['ins'] ?? $subject;

        if (! is_string($childTaxId)
            || preg_match('/^[A-Fa-f0-9]{22}$/D', $childTaxId) !== 1
            || hash_equals(strtoupper($originalTaxId), strtoupper($childTaxId))
            || ! is_string($referenceTaxId)
            || ! hash_equals(strtoupper($originalTaxId), strtoupper(trim($referenceTaxId)))
            || (string) $requestedSubject !== $subject) {
            throw ValidationException::withMessages([
                'payload.header' => 'taxid سند جدید باید یک شناسهٔ ۲۲ رقمی hexadecimal و متفاوت از سند مرجع باشد؛ irtaxid و ins نیز باید درست باشند.',
            ]);
        }

        foreach (self::IMMUTABLE_HEADER_FIELDS as $field) {
            $originalValue = $originalInvoice['header'][$field] ?? null;
            $providedValue = $payload['header'][$field] ?? $originalValue;

            if (($originalValue === null && $providedValue !== null)
                || ($originalValue !== null && (string) $providedValue !== (string) $originalValue)) {
                throw ValidationException::withMessages([
                    'payload.header.'.$field => 'نوع/الگوی صورتحساب، شناسه مؤدی و اطلاعات خریدار در سند وابسته قابل تغییر نیست.',
                ]);
            }

            $header[$field] = $originalValue;
        }

        $header['taxid'] = strtoupper($childTaxId);
        $header['irtaxid'] = strtoupper($originalTaxId);
        $header['ins'] = $subject;

        if (! array_key_exists('indatim', $payload['header'])) {
            $header['indatim'] = (string) now()->valueOf();
        }

        $issueTime = $header['indatim'] ?? null;
        $originalIssueTime = $originalInvoice['header']['indatim'] ?? null;
        $timestampPattern = '/^[0-9]{13}$/D';

        if ((! is_string($issueTime) && ! is_int($issueTime))
            || preg_match($timestampPattern, (string) $issueTime) !== 1) {
            throw ValidationException::withMessages([
                'payload.header.indatim' => 'زمان صدور سند وابسته باید timestamp سیزده‌رقمی بر حسب میلی‌ثانیه باشد.',
            ]);
        }

        if ($originalIssueTime !== null
            && preg_match($timestampPattern, (string) $originalIssueTime) !== 1) {
            throw ValidationException::withMessages([
                'payload.header.indatim' => 'قالب زمان صدور سند مرجع با نسخهٔ استاندارد صورتحساب سازگار نیست.',
            ]);
        }

        if ($originalIssueTime !== null
            && Decimal::compare((string) $issueTime, (string) $originalIssueTime) < 0) {
            throw ValidationException::withMessages([
                'payload.header.indatim' => 'تاریخ صدور سند وابسته نمی‌تواند از تاریخ سند مرجع قدیمی‌تر باشد.',
            ]);
        }

        if ($kind === 'cancellation') {
            $body = $originalInvoice['body'];
        } else {
            $body = $payload['body'] ?? null;

            if (! is_array($body) || ! array_is_list($body) || $body === []) {
                throw ValidationException::withMessages([
                    'payload.body' => 'برای سند اصلاحی یا برگشت، ردیف‌های صورتحساب الزامی است.',
                ]);
            }

            $this->assertRevisionLines($originalInvoice['body'], $body, $kind);
        }

        $result = [
            'header' => $header,
            'body' => $body,
        ];

        if ($kind === 'cancellation') {
            $result['payments'] = $originalInvoice['payments'] ?? null;
        } elseif (array_key_exists('payments', $payload)) {
            $result['payments'] = $payload['payments'];
        } elseif (array_key_exists('payments', $originalInvoice)) {
            $result['payments'] = $originalInvoice['payments'];
        }

        if (array_key_exists('extension', $payload)) {
            $result['extension'] = $payload['extension'];
        } elseif (array_key_exists('extension', $originalInvoice)) {
            $result['extension'] = $originalInvoice['extension'];
        }

        return $result;
    }

    private function assertRevisionLines(array $originalLines, array $revisionLines, string $kind): void
    {
        $index = static function (array $lines): array {
            $indexed = [];

            foreach ($lines as $line) {
                if (! is_array($line) || ! is_string($line['sstid'] ?? null) || trim($line['sstid']) === '') {
                    throw ValidationException::withMessages([
                        'payload.body' => 'تمام ردیف‌ها باید شناسهٔ کالا/خدمت معتبر داشته باشند.',
                    ]);
                }

                $key = trim($line['sstid']);

                if (array_key_exists($key, $indexed)) {
                    throw ValidationException::withMessages([
                        'payload.body' => 'شناسهٔ کالا/خدمت تکراری در ردیف‌های سند وابسته مجاز نیست.',
                    ]);
                }

                $indexed[$key] = $line;
            }

            return $indexed;
        };

        $original = $index($originalLines);
        $revision = $index($revisionLines);

        if (array_keys($original) !== array_keys($revision)) {
            ksort($original);
            ksort($revision);
        }

        if (array_keys($original) !== array_keys($revision)) {
            throw ValidationException::withMessages([
                'payload.body' => 'شناسهٔ کالا/خدمت و تعداد ردیف‌ها در سند وابسته باید با سند مرجع یکسان باشد.',
            ]);
        }

        $quantityReduced = false;
        $hasPositiveQuantity = false;

        foreach ($original as $itemId => $originalLine) {
            $revisionLine = $revision[$itemId];

            if ((string) ($revisionLine['vra'] ?? '') !== (string) ($originalLine['vra'] ?? '')) {
                throw ValidationException::withMessages([
                    'payload.body' => 'شناسهٔ کالا/خدمت و نرخ مالیات بر ارزش افزوده در سند وابسته قابل تغییر نیست.',
                ]);
            }

            if ($kind !== 'return') {
                continue;
            }

            $originalQuantity = $originalLine['am'] ?? null;
            $revisionQuantity = $revisionLine['am'] ?? null;

            if ((! is_string($originalQuantity) && ! is_int($originalQuantity) && ! is_float($originalQuantity))
                || (! is_string($revisionQuantity) && ! is_int($revisionQuantity) && ! is_float($revisionQuantity))) {
                throw ValidationException::withMessages([
                    'payload.body' => 'مقدار تعداد در سند برگشت باید برای همهٔ ردیف‌ها مشخص باشد.',
                ]);
            }

            if (Decimal::compare($originalQuantity, 0) <= 0
                || Decimal::compare($revisionQuantity, 0) < 0
                || Decimal::compare($revisionQuantity, $originalQuantity) > 0) {
                throw ValidationException::withMessages([
                    'payload.body' => 'تعداد برگشتی باید نامنفی و از تعداد ثبت‌شده در سند مرجع بیشتر نباشد.',
                ]);
            }

            $quantityReduced = $quantityReduced || Decimal::compare($revisionQuantity, $originalQuantity) < 0;
            $hasPositiveQuantity = $hasPositiveQuantity || Decimal::compare($revisionQuantity, 0) > 0;
        }

        if ($kind === 'return' && ! $quantityReduced) {
            throw ValidationException::withMessages([
                'payload.body' => 'در سند برگشت باید تعداد حداقل یک ردیف کاهش یابد.',
            ]);
        }

        if ($kind === 'return' && ! $hasPositiveQuantity) {
            throw ValidationException::withMessages([
                'payload.body' => 'برای برگشت کامل همهٔ اقلام باید از سند ابطالی استفاده شود.',
            ]);
        }
    }

    private function assertNoConflictingRevision(
        int|string $tenantId,
        int|string $workspaceId,
        int $originalSubmissionId,
        string $kind,
        string $parentKind,
    ): void {
        $revisions = DB::table('tax_invoice_outbox')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('related_submission_id', $originalSubmissionId);

        if ($kind === 'cancellation') {
            if ($revisions->exists()) {
                throw ValidationException::withMessages([
                    'kind' => 'برای سند مرجع، سند وابسته وجود دارد؛ ابطال مستقیم آن مجاز نیست.',
                ]);
            }

            return;
        }

        if ($revisions->where('lifecycle_kind', 'cancellation')->exists()) {
            throw ValidationException::withMessages([
                'kind' => 'صورتحسابی که سند ابطالی دارد، نمی‌تواند سند اصلاحی یا برگشت جدید دریافت کند.',
            ]);
        }

        if (in_array($parentKind, ['correction', 'return'], true)) {
            $activeRevisions = DB::table('tax_invoice_outbox')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('related_submission_id', $originalSubmissionId)
                ->whereIn('lifecycle_kind', ['correction', 'return'])
                ->whereIn('status', [
                    'awaiting_provider',
                    'retry_scheduled',
                    'reconciliation_required',
                    'queued',
                    'submitted',
                    'accepted',
                ]);

            if ($activeRevisions->exists()) {
                throw ValidationException::withMessages([
                    'kind' => 'برای سند اصلاحی/برگشت مرجع، سند وابستهٔ تعیین‌تکلیف‌نشده وجود دارد.',
                ]);
            }
        }
    }

    private function fingerprint(array $value): string
    {
        $canonical = $this->canonicalize($value);

        return hash('sha256', json_encode(
            $canonical,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        ));
    }

    private function canonicalize(array $value): array
    {
        if (array_is_list($value)) {
            return array_map(
                fn (mixed $item): mixed => is_array($item) ? $this->canonicalize($item) : $item,
                $value,
            );
        }

        ksort($value);

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->canonicalize($item);
            }
        }

        return $value;
    }
}
