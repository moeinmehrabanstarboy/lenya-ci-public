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
        ): int {
            // Lock identity first, then workspace and role scope. All actor-scoped
            // write services use this order so account disablement and membership
            // suspension cannot race the final tax authorization decision.
            $account = DB::table('users')
                ->where('id', $actor->getKey())
                ->lockForUpdate()
                ->first(['disabled_at']);

            abort_unless($account && $account->disabled_at === null, 403);

            $tenantMembership = DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->lockForUpdate()
                ->first(['user_id']);

            abort_unless($tenantMembership, 403);

            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedWorkspace->isPersonal() || $lockedWorkspace->isArchived()) {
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
                ->lockForUpdate()
                ->first(['role']);

            abort_unless($membership, 403);
            $this->permissions->assert(
                (string) $membership->role,
                'tax_invoices.manage',
                (int) $lockedWorkspace->getKey(),
            );

            $branchScope = null;

            if (! in_array((string) $membership->role, ['owner', 'admin'], true)) {
                $branchMemberships = DB::table('branch_memberships as memberships')
                    ->join('branches', function ($join): void {
                        $join->on('branches.id', '=', 'memberships.branch_id')
                            ->on('branches.tenant_id', '=', 'memberships.tenant_id')
                            ->on('branches.workspace_id', '=', 'memberships.workspace_id');
                    })
                    ->where('memberships.tenant_id', $tenant->getKey())
                    ->where('memberships.workspace_id', $lockedWorkspace->getKey())
                    ->where('memberships.user_id', $actor->getKey())
                    ->where('memberships.status', 'active')
                    ->where('branches.status', 'active')
                    ->orderBy('memberships.branch_id')
                    ->lockForUpdate();

                $branchScope = $branchMemberships
                    ->pluck('memberships.branch_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all();
            }

            if ($branchScope !== null && ($branchId === null || ! in_array($branchId, $branchScope, true))) {
                abort(403, 'دسترسی به صورتحساب این شعبه برای شما مجاز نیست.');
            }

            if ($branchId !== null && ! DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $branchId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first(['id'])) {
                throw ValidationException::withMessages([
                    'branch_id' => 'شعبه صورتحساب در این فضای کاری معتبر نیست.',
                ]);
            }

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
                    || (int) ($existingByKey->tax_profile_id ?? 0) !== (int) $profile->id) {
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
                    || (int) ($existingInvoice->tax_profile_id ?? 0) !== (int) $profile->id) {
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
                'tax_profile_id' => (int) $profile->id,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'invoice_uid' => $invoiceUid,
                'idempotency_key' => $idempotencyKey,
                'payload_ciphertext' => Crypt::encryptString($json),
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
