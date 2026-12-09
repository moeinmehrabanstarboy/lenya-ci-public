<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Jobs\Tax\ReconcileTaxInvoiceSubmission;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Subscriptions\EntitlementService;
use App\Services\Tax\ApproveTaxInvoiceProviderSchema;
use App\Services\Tax\AssignTaxInvoiceSubmissionFiscalMemory;
use App\Services\Tax\CreateSalesTaxInvoiceSnapshot;
use App\Services\Tax\Credentials\TaxCredentialKeyProvider;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class WorkspaceTaxInvoiceController extends Controller
{
    public function index(
        Workspace $workspace,
        Request $request,
        CurrentTenant $currentTenant,
        WorkspacePermission $permissions,
    ): Response {
        $tenant = $currentTenant->require();
        $lockedWorkspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspace->getKey())
            ->firstOrFail();

        abort_if($lockedWorkspace->isArchived(), 404);

        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('user_id', $request->user()->getKey())
            ->where('status', 'active')
            ->first(['role']);

        abort_unless($membership, 403);
        $role = (string) $membership->role;

        $hasOrganization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->exists();

        if (! $lockedWorkspace->isBusiness() || ! $hasOrganization) {
            $permissions->assert($role, 'workspace.view', (int) $lockedWorkspace->getKey());
            $isPersonal = $lockedWorkspace->isPersonal();

            return Inertia::render('workspaces/financial-module-unavailable', [
                'workspace' => [
                    'id' => $lockedWorkspace->getKey(),
                    'name' => $lockedWorkspace->name,
                    'type' => $lockedWorkspace->type,
                ],
                'moduleTitle' => 'صورتحساب الکترونیکی',
                'message' => $isPersonal
                    ? 'صورتحساب الکترونیکی و فرایندهای مؤدی فقط برای فضای کاری کسب‌وکار فعال هستند.'
                    : 'برای این فضای کاری، اطلاعات سازمان ثبت نشده است. ابتدا مشخصات سازمان را تکمیل کنید.',
                'actionUrl' => $isPersonal
                    ? '/personal-finance'
                    : '/workspaces/'.$lockedWorkspace->getKey().'/organization',
                'actionLabel' => $isPersonal
                    ? 'رفتن به امور مالی شخصی'
                    : 'تکمیل اطلاعات سازمان',
            ]);
        }

        $permissions->assert($role, 'tax_invoices.view', (int) $lockedWorkspace->getKey());

        $branchScope = in_array($role, ['owner', 'admin'], true)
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

        $profiles = DB::table('tax_invoice_profiles as profiles')
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'profiles.branch_id')
                    ->on('branches.tenant_id', '=', 'profiles.tenant_id')
                    ->on('branches.workspace_id', '=', 'profiles.workspace_id');
            })
            ->where('profiles.tenant_id', $tenant->getKey())
            ->where('profiles.workspace_id', $lockedWorkspace->getKey())
            ->when($branchScope !== null, fn ($query) => $query->where(function ($nested) use ($branchScope): void {
                $nested->whereNull('profiles.branch_id')->orWhereIn('profiles.branch_id', $branchScope);
            }))
            ->orderBy('profiles.scope_key')
            ->get([
                'profiles.id',
                'profiles.branch_id',
                'profiles.seller_legal_name',
                'profiles.taxpayer_identifier',
                'profiles.terminal_id',
                'profiles.economic_code',
                'profiles.environment',
                'profiles.provider_key',
                'profiles.status',
                'branches.name as branch_name',
                'profiles.created_at',
                'profiles.updated_at',
            ])
            ->map(static function (object $profile) use ($branchScope): array {
                $isSharedWorkspaceProfile = $profile->branch_id === null;
                $maskSharedIdentifiers = $branchScope !== null && $isSharedWorkspaceProfile;
                $mask = static fn (?string $value, int $visible = 4): ?string => $value === null || $value === ''
                    ? null
                    : (mb_strlen($value) <= $visible
                        ? str_repeat('•', mb_strlen($value))
                        : '••••'.mb_substr($value, -$visible));

                return [
                    'id' => (int) $profile->id,
                    'branchId' => $profile->branch_id === null ? null : (int) $profile->branch_id,
                    'branchName' => $profile->branch_name,
                    'sellerLegalName' => (string) $profile->seller_legal_name,
                    'taxpayerIdentifier' => $maskSharedIdentifiers
                        ? $mask(Crypt::decryptString((string) $profile->taxpayer_identifier))
                        : Crypt::decryptString((string) $profile->taxpayer_identifier),
                    'terminalId' => $maskSharedIdentifiers
                        ? $mask(Crypt::decryptString((string) $profile->terminal_id), 3)
                        : Crypt::decryptString((string) $profile->terminal_id),
                    'economicCode' => $profile->economic_code === null
                        ? null
                        : ($maskSharedIdentifiers
                            ? $mask(Crypt::decryptString((string) $profile->economic_code))
                            : Crypt::decryptString((string) $profile->economic_code)),
                    'identifiersMasked' => $maskSharedIdentifiers,
                    'environment' => (string) $profile->environment,
                    'providerKey' => (string) $profile->provider_key,
                    'status' => (string) $profile->status,
                    'updatedAt' => $profile->updated_at,
                ];
            });

        $latestProfileSubmissions = DB::table('tax_invoice_profile_events as events')
            ->leftJoin('users', 'users.id', '=', 'events.actor_user_id')
            ->where('events.tenant_id', $tenant->getKey())
            ->where('events.workspace_id', $lockedWorkspace->getKey())
            ->where('events.event_key', 'submitted')
            ->whereIn('events.profile_id', $profiles->pluck('id')->all())
            ->orderByDesc('events.id')
            ->get([
                'events.profile_id',
                'events.actor_user_id',
                'users.name as actor_name',
            ])
            ->unique('profile_id')
            ->keyBy('profile_id');

        $profiles = $profiles->map(static function (array $profile) use ($latestProfileSubmissions): array {
            $submission = $latestProfileSubmissions->get($profile['id']);

            return array_merge($profile, [
                'submittedById' => $submission?->actor_user_id === null
                    ? null
                    : (int) $submission->actor_user_id,
                'submittedBy' => $submission?->actor_name,
            ]);
        });

        $submissions = DB::table('tax_invoice_outbox')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get([
                'id',
                'branch_id',
                'source_type',
                'source_id',
                'invoice_uid',
                'status',
                'provider_key',
                'provider_tracking_id',
                'attempts',
                'last_error_code',
                'created_at',
                'submitted_at',
                'confirmed_at',
            ])
            ->map(static fn (object $submission): array => [
                'id' => (int) $submission->id,
                'branchId' => $submission->branch_id === null ? null : (int) $submission->branch_id,
                'sourceType' => (string) $submission->source_type,
                'sourceId' => (int) $submission->source_id,
                'invoiceUid' => (string) $submission->invoice_uid,
                'status' => (string) $submission->status,
                'providerKey' => (string) $submission->provider_key,
                'providerTrackingId' => $submission->provider_tracking_id,
                'attempts' => (int) $submission->attempts,
                'lastErrorCode' => $submission->last_error_code,
                'createdAt' => $submission->created_at,
                'submittedAt' => $submission->submitted_at,
                'confirmedAt' => $submission->confirmed_at,
            ]);

        $canManage = $permissions->allows(
            $role,
            'tax_invoices.manage',
            (int) $lockedWorkspace->getKey(),
        );
        $canManageWorkspaceProfile = in_array($role, ['owner', 'admin'], true);

        $salesOrders = DB::table('operations_sales_orders as orders')
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.id', '=', 'orders.warehouse_id')
                    ->on('warehouses.tenant_id', '=', 'orders.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'orders.workspace_id');
            })
            ->leftJoin('operations_parties as customers', function ($join): void {
                $join->on('customers.id', '=', 'orders.party_id')
                    ->on('customers.tenant_id', '=', 'orders.tenant_id')
                    ->on('customers.workspace_id', '=', 'orders.workspace_id');
            })
            ->leftJoin('branches as sale_branches', function ($join): void {
                $join->on('sale_branches.id', '=', 'warehouses.branch_id')
                    ->on('sale_branches.tenant_id', '=', 'warehouses.tenant_id')
                    ->on('sale_branches.workspace_id', '=', 'warehouses.workspace_id');
            })
            ->where('orders.tenant_id', $tenant->getKey())
            ->where('orders.workspace_id', $lockedWorkspace->getKey())
            ->where('orders.status', 'posted')
            ->when($branchScope !== null, fn ($query) => $query->whereIn('warehouses.branch_id', $branchScope))
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('tax_invoice_outbox')
                    ->whereColumn('tax_invoice_outbox.tenant_id', 'orders.tenant_id')
                    ->whereColumn('tax_invoice_outbox.workspace_id', 'orders.workspace_id')
                    ->whereColumn('tax_invoice_outbox.source_id', 'orders.id')
                    ->where('tax_invoice_outbox.source_type', 'sale_order')
                    ->where('tax_invoice_outbox.status', '!=', 'cancelled');
            })
            ->orderByDesc('orders.posted_at')
            ->orderByDesc('orders.id')
            ->limit(100)
            ->get([
                'orders.id',
                'orders.number',
                'orders.total_amount',
                'orders.currency',
                'orders.posted_at',
                'warehouses.branch_id',
                'customers.name as customer_name',
                'sale_branches.name as branch_name',
            ])
            ->map(static fn (object $order): array => [
                'id' => (int) $order->id,
                'number' => (string) $order->number,
                'totalAmount' => (string) $order->total_amount,
                'currency' => (string) $order->currency,
                'postedAt' => $order->posted_at,
                'branchId' => $order->branch_id === null ? null : (int) $order->branch_id,
                'branchName' => $order->branch_name,
                'customerName' => $order->customer_name,
            ]);

        $profileEvents = DB::table('tax_invoice_profile_events as events')
            ->join('tax_invoice_profiles as profiles', function ($join): void {
                $join->on('profiles.id', '=', 'events.profile_id')
                    ->on('profiles.tenant_id', '=', 'events.tenant_id')
                    ->on('profiles.workspace_id', '=', 'events.workspace_id');
            })
            ->leftJoin('users', 'users.id', '=', 'events.actor_user_id')
            ->where('events.tenant_id', $tenant->getKey())
            ->where('events.workspace_id', $lockedWorkspace->getKey())
            ->when($branchScope !== null, fn ($query) => $query->where(function ($nested) use ($branchScope): void {
                $nested->whereNull('profiles.branch_id')->orWhereIn('profiles.branch_id', $branchScope);
            }))
            ->orderByDesc('events.occurred_at')
            ->orderByDesc('events.id')
            ->limit(200)
            ->get([
                'events.id',
                'events.profile_id',
                'profiles.seller_legal_name',
                'events.event_key',
                'events.from_status',
                'events.to_status',
                'events.summary',
                'events.review_note',
                'events.before_snapshot_ciphertext',
                'events.after_snapshot_ciphertext',
                'users.name as actor_name',
                'events.occurred_at',
            ])
            ->map(fn (object $event): array => [
                'id' => (int) $event->id,
                'profileId' => (int) $event->profile_id,
                'sellerLegalName' => (string) $event->seller_legal_name,
                'eventKey' => (string) $event->event_key,
                'fromStatus' => $event->from_status,
                'toStatus' => (string) $event->to_status,
                'summary' => $event->summary,
                'reviewNote' => $canManageWorkspaceProfile ? $event->review_note : null,
                'beforeSnapshot' => $canManageWorkspaceProfile
                    ? $this->decryptProfileSnapshot($event->before_snapshot_ciphertext)
                    : null,
                'afterSnapshot' => $canManageWorkspaceProfile
                    ? $this->decryptProfileSnapshot($event->after_snapshot_ciphertext)
                    : null,
                'actorName' => $event->actor_name,
                'occurredAt' => $event->occurred_at,
            ]);

        return Inertia::render('workspaces/tax-invoices/index', [
            'workspace' => [
                'id' => (int) $lockedWorkspace->getKey(),
                'name' => (string) $lockedWorkspace->name,
            ],
            'canManage' => $canManage,
            'canManageWorkspaceProfile' => $canManageWorkspaceProfile,
            'currentUserId' => (int) $request->user()->getKey(),
            'profiles' => $profiles,
            'submissions' => $submissions,
            'salesOrders' => $salesOrders,
            'profileEvents' => $profileEvents,
            'branches' => DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('status', 'active')
                ->when($branchScope !== null, fn ($query) => $query->whereIn('id', $branchScope))
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function showSubmission(
        Workspace $workspace,
        int $submission,
        Request $request,
        CurrentTenant $currentTenant,
        WorkspacePermission $permissions,
        TaxCredentialKeyProvider $keyProvider,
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
        $role = (string) $membership->role;
        $permissions->assert($role, 'tax_invoices.view', (int) $lockedWorkspace->getKey());

        $branchScope = in_array($role, ['owner', 'admin'], true)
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

        $record = DB::table('tax_invoice_outbox as outbox')
            ->leftJoin('tax_invoice_profiles as profiles', function ($join): void {
                $join->on('profiles.id', '=', 'outbox.tax_profile_id')
                    ->on('profiles.tenant_id', '=', 'outbox.tenant_id')
                    ->on('profiles.workspace_id', '=', 'outbox.workspace_id');
            })
            ->where('outbox.tenant_id', $tenant->getKey())
            ->where('outbox.workspace_id', $lockedWorkspace->getKey())
            ->where('outbox.id', $submission)
            ->when($branchScope !== null, fn ($query) => $query->whereIn('outbox.branch_id', $branchScope))
            ->first([
                'outbox.id',
                'outbox.branch_id',
                'outbox.tax_profile_id',
                'profiles.branch_id as tax_profile_branch_id',
                'profiles.status as tax_profile_status',
                'profiles.environment as tax_profile_environment',
                'outbox.source_type',
                'source_id',
                'outbox.invoice_uid',
                'outbox.payload_hash',
                'outbox.status',
                'outbox.provider_key',
                'outbox.provider_tracking_id',
                'outbox.attempts',
                'outbox.last_error_code',
                'outbox.created_at',
                'outbox.submitted_at',
                'outbox.confirmed_at',
                'outbox.cancelled_at',
                'outbox.cancelled_by',
                'outbox.cancel_reason',
                'outbox.provider_schema_verified_at',
                'outbox.provider_tax_id',
                'outbox.lifecycle_kind',
                'outbox.related_submission_id',
                'outbox.official_subject_code',
                'outbox.next_attempt_at',
                'outbox.dead_lettered_at',
                'outbox.max_attempts',
            ]);

        abort_unless($record, 404);

        $profileMatchesBranch = $record->tax_profile_branch_id !== null
            && (int) $record->tax_profile_branch_id === (int) ($record->branch_id ?? 0);

        if ($branchScope !== null) {
            abort_unless($profileMatchesBranch, 404);
        }

        $canDownloadSnapshot = $permissions->allows(
            $role,
            'tax_invoices.manage',
            (int) $lockedWorkspace->getKey(),
        ) && ($branchScope === null || $profileMatchesBranch);

        $events = DB::table('tax_invoice_outbox_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('submission_id', $record->id)
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get([
                'id',
                'event_key',
                'from_status',
                'to_status',
                'response_code',
                'response_summary',
                'actor_user_id',
                'occurred_at',
            ])
            ->map(static fn (object $event): array => [
                'id' => (int) $event->id,
                'eventKey' => (string) $event->event_key,
                'fromStatus' => $event->from_status,
                'toStatus' => (string) $event->to_status,
                'responseCode' => $event->response_code,
                'responseSummary' => $event->response_summary,
                'actorUserId' => $event->actor_user_id === null ? null : (int) $event->actor_user_id,
                'occurredAt' => $event->occurred_at,
            ]);

        $dispatchAttempts = DB::table('tax_invoice_submission_attempts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('submission_id', $record->id)
            ->orderBy('attempt_number')
            ->get([
                'attempt_uuid',
                'attempt_number',
                'status',
                'request_trace_id',
                'provider_tracking_id',
                'response_code',
                'error_code',
                'error_message',
                'claimed_at',
                'lease_expires_at',
                'dispatched_at',
                'completed_at',
                'next_retry_at',
                'next_inquiry_at',
            ])
            ->map(static fn (object $attempt): array => [
                'attemptUuid' => (string) $attempt->attempt_uuid,
                'attemptNumber' => (int) $attempt->attempt_number,
                'status' => (string) $attempt->status,
                'requestTraceId' => $attempt->request_trace_id,
                'providerTrackingId' => $attempt->provider_tracking_id,
                'responseCode' => $attempt->response_code,
                'errorCode' => $attempt->error_code,
                'errorMessage' => $attempt->error_message,
                'claimedAt' => $attempt->claimed_at,
                'leaseExpiresAt' => $attempt->lease_expires_at,
                'dispatchedAt' => $attempt->dispatched_at,
                'completedAt' => $attempt->completed_at,
                'nextRetryAt' => $attempt->next_retry_at,
                'nextInquiryAt' => $attempt->next_inquiry_at,
            ]);

        $canManage = $permissions->allows(
            $role,
            'tax_invoices.manage',
            (int) $lockedWorkspace->getKey(),
        );

        $assignment = DB::table('tax_invoice_outbox_fiscal_assignments as assignments')
            ->join('tax_fiscal_memories as memories', function ($join): void {
                $join->on('memories.id', '=', 'assignments.tax_fiscal_memory_id')
                    ->on('memories.tenant_id', '=', 'assignments.tenant_id')
                    ->on('memories.workspace_id', '=', 'assignments.workspace_id');
            })
            ->join('tax_credentials as credentials', function ($join): void {
                $join->on('credentials.id', '=', 'assignments.tax_credential_id')
                    ->on('credentials.tenant_id', '=', 'assignments.tenant_id')
                    ->on('credentials.workspace_id', '=', 'assignments.workspace_id');
            })
            ->where('assignments.tenant_id', $tenant->getKey())
            ->where('assignments.workspace_id', $lockedWorkspace->getKey())
            ->where('assignments.submission_id', $record->id)
            ->first([
                'assignments.id',
                'assignments.tax_fiscal_memory_id',
                'assignments.tax_credential_id',
                'assignments.created_at',
                'memories.label as memory_label',
                'credentials.version as credential_version',
                'credentials.certificate_serial',
                'credentials.certificate_fingerprint',
            ]);

        $canApproveProviderSchema = $canManage
            && in_array($role, ['owner', 'admin'], true)
            && $record->status === 'awaiting_provider'
            && $record->provider_key === 'unconfigured'
            && $record->provider_schema_verified_at === null
            && (int) $record->attempts === 0
            && $record->tax_profile_status === 'ready_for_sandbox'
            && $record->tax_profile_environment === 'sandbox'
            && $record->tax_profile_id !== null;

        $canAssignFiscalMemory = $canManage
            && $record->status === 'awaiting_provider'
            && $assignment === null
            && $record->tax_profile_status === 'ready_for_sandbox'
            && $record->tax_profile_environment === 'sandbox'
            && $keyProvider->isAvailable()
            && ($branchScope === null || $profileMatchesBranch);

        $memoryOptions = collect();
        $credentialOptions = collect();

        if ($canAssignFiscalMemory) {
            $memoryOptions = DB::table('tax_fiscal_memories')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('tax_profile_id', $record->tax_profile_id)
                ->where('environment', 'sandbox')
                ->where('status', 'verified')
                ->orderBy('label')
                ->get(['id', 'label'])
                ->map(static fn (object $memory): array => [
                    'id' => (int) $memory->id,
                    'label' => (string) $memory->label,
                ]);

            $credentialOptions = DB::table('tax_credentials')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereIn('tax_fiscal_memory_id', $memoryOptions->pluck('id')->all())
                ->where('provider_key', $keyProvider->driverName())
                ->where('status', 'active')
                ->where('certificate_valid_from', '<=', now())
                ->where('certificate_valid_until', '>', now())
                ->orderByDesc('version')
                ->get([
                    'id',
                    'tax_fiscal_memory_id',
                    'version',
                    'certificate_serial',
                ])
                ->map(static fn (object $credential): array => [
                    'id' => (int) $credential->id,
                    'memoryId' => (int) $credential->tax_fiscal_memory_id,
                    'version' => (int) $credential->version,
                    'certificateSerial' => $credential->certificate_serial,
                ]);
        }

        return Inertia::render('workspaces/tax-invoices/submissions/show', [
            'workspace' => [
                'id' => (int) $lockedWorkspace->getKey(),
                'name' => (string) $lockedWorkspace->name,
            ],
            'submission' => [
                'id' => (int) $record->id,
                'branchId' => $record->branch_id === null ? null : (int) $record->branch_id,
                'sourceType' => (string) $record->source_type,
                'sourceId' => (int) $record->source_id,
                'invoiceUid' => (string) $record->invoice_uid,
                'payloadHash' => (string) $record->payload_hash,
                'status' => (string) $record->status,
                'providerKey' => (string) $record->provider_key,
                'providerSchemaVerifiedAt' => $record->provider_schema_verified_at,
                'providerTaxId' => $record->provider_tax_id,
                'providerTrackingId' => $record->provider_tracking_id,
                'attempts' => (int) $record->attempts,
                'lastErrorCode' => $record->last_error_code,
                'createdAt' => $record->created_at,
                'submittedAt' => $record->submitted_at,
                'confirmedAt' => $record->confirmed_at,
                'cancelledAt' => $record->cancelled_at,
                'cancelledBy' => $record->cancelled_by === null ? null : (int) $record->cancelled_by,
                'cancelReason' => $record->cancel_reason,
                'lifecycleKind' => $record->lifecycle_kind ?? 'original',
                'relatedSubmissionId' => $record->related_submission_id === null ? null : (int) $record->related_submission_id,
                'officialSubjectCode' => $record->official_subject_code,
                'nextAttemptAt' => $record->next_attempt_at,
                'deadLetteredAt' => $record->dead_lettered_at,
                'maxAttempts' => (int) ($record->max_attempts ?? 5),
            ],
            'dispatchAttempts' => $dispatchAttempts,
            'canDownloadSnapshot' => $canDownloadSnapshot,
            'canAssignFiscalMemory' => $canAssignFiscalMemory,
            'canApproveProviderSchema' => $canApproveProviderSchema,
            'canReconcile' => $canManage
                && in_array($role, ['owner', 'admin'], true)
                && in_array($record->status, ['reconciliation_required', 'queued', 'submitted'], true)
                && $dispatchAttempts->contains(static fn (array $attempt): bool => in_array($attempt['status'], ['reconciliation_required', 'succeeded'], true))
                && $assignment !== null
                && $keyProvider->isAvailable(),
            'fiscalAssignment' => $assignment === null ? null : [
                'id' => (int) $assignment->id,
                'memoryId' => (int) $assignment->tax_fiscal_memory_id,
                'memoryLabel' => (string) $assignment->memory_label,
                'credentialId' => (int) $assignment->tax_credential_id,
                'credentialVersion' => (int) $assignment->credential_version,
                'certificateSerial' => $assignment->certificate_serial,
                'certificateFingerprint' => (string) $assignment->certificate_fingerprint,
                'createdAt' => $assignment->created_at,
            ],
            'fiscalMemoryOptions' => $memoryOptions,
            'credentialOptions' => $credentialOptions,
            'events' => $events,
        ]);
    }

    public function assignFiscalMemory(
        Workspace $workspace,
        int $submission,
        Request $request,
        AssignTaxInvoiceSubmissionFiscalMemory $assignments,
    ): RedirectResponse {
        $validated = $request->validate([
            'tax_fiscal_memory_id' => ['required', 'integer', 'min:1'],
            'tax_credential_id' => ['required', 'integer', 'min:1'],
        ]);

        $assignmentId = $assignments->execute(
            $workspace,
            $request->user(),
            $submission,
            (int) $validated['tax_fiscal_memory_id'],
            (int) $validated['tax_credential_id'],
        );

        return back()->with(
            'success',
            'حافظه مالیاتی و نسخه اعتبارنامه به‌صورت غیرقابل‌تغییر به Snapshot متصل شد (#'.$assignmentId.')؛ ارسال خارجی انجام نشده است.',
        );
    }

    public function saveProfile(
        Workspace $workspace,
        Request $request,
        CurrentTenant $currentTenant,
        WorkspacePermission $permissions,
        EntitlementService $entitlements,
        RecordAuditEvent $audit,
    ): RedirectResponse {
        $data = $request->validate([
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'seller_legal_name' => ['required', 'string', 'min:2', 'max:180'],
            'taxpayer_identifier' => ['required', 'string', 'min:3', 'max:64'],
            'terminal_id' => ['required', 'string', 'min:2', 'max:64'],
            'economic_code' => ['nullable', 'string', 'max:64'],
        ]);

        $tenant = $currentTenant->require();

        DB::transaction(function () use (
            $workspace,
            $request,
            $permissions,
            $entitlements,
            $audit,
            $tenant,
            $data,
        ): void {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($lockedWorkspace->isBusiness() && ! $lockedWorkspace->isArchived(), 404);
            $entitlements->assertCanWriteBusinessWorkspace($tenant, $lockedWorkspace);

            $membership = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('user_id', $request->user()->getKey())
                ->where('status', 'active')
                ->first(['role']);

            abort_unless($membership, 403);
            $role = (string) $membership->role;
            $permissions->assert($role, 'tax_invoices.manage', (int) $lockedWorkspace->getKey());

            $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : null;
            $branchScope = in_array($role, ['owner', 'admin'], true)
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

            if ($branchScope !== null && ($branchId === null || ! in_array($branchId, $branchScope, true))) {
                abort(403, 'برای مدیریت پروفایل مالیاتی باید شعبه مجاز انتخاب شود.');
            }

            if ($branchId !== null && ! DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $branchId)
                ->where('status', 'active')
                ->exists()) {
                throw ValidationException::withMessages([
                    'branch_id' => 'شعبه فعال و متعلق به همین فضای کاری انتخاب کنید.',
                ]);
            }

            $scopeKey = $branchId === null ? 'workspace' : 'branch:'.$branchId;
            $existing = DB::table('tax_invoice_profiles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('scope_key', $scopeKey)
                ->lockForUpdate()
                ->first();

            if ($existing && ! in_array((string) $existing->status, ['draft', 'rejected'], true)) {
                throw ValidationException::withMessages([
                    'profile' => 'پروفایل در انتظار بررسی یا آماده آزمون قابل ویرایش نیست؛ ابتدا باید نتیجه بررسی ثبت شود.',
                ]);
            }

            $values = [
                'branch_id' => $branchId,
                'seller_legal_name' => trim($data['seller_legal_name']),
                'taxpayer_identifier' => Crypt::encryptString(trim($data['taxpayer_identifier'])),
                'terminal_id' => Crypt::encryptString(trim($data['terminal_id'])),
                'economic_code' => filled($data['economic_code'] ?? null)
                    ? Crypt::encryptString(trim((string) $data['economic_code']))
                    : null,
                // Keep the legacy column for compatibility; key references now belong in encrypted tax_credentials.
                'credential_reference' => null,
                'environment' => 'sandbox',
                'provider_key' => 'unconfigured',
                'status' => 'draft',
                'reviewed_at' => null,
                'reviewed_by' => null,
                'updated_by' => $request->user()->getKey(),
                'updated_at' => now(),
            ];

            if ($existing) {
                DB::table('tax_invoice_profiles')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('id', $existing->id)
                    ->update($values);
                $profileId = (int) $existing->id;
            } else {
                $profileId = (int) DB::table('tax_invoice_profiles')->insertGetId(array_merge($values, [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $lockedWorkspace->getKey(),
                    'scope_key' => $scopeKey,
                    'created_by' => $request->user()->getKey(),
                    'created_at' => now(),
                ]));
            }

            $audit->execute(
                $tenant,
                $lockedWorkspace,
                $request->user(),
                'tax_invoice.profile.saved',
                $profileId,
                [
                    'branch_id' => $branchId,
                    'environment' => 'sandbox',
                ],
            );

            $beforeProfileSnapshot = $existing === null
                ? null
                : $this->profileSnapshot($existing);
            $afterProfile = DB::table('tax_invoice_profiles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $profileId)
                ->first([
                    'scope_key', 'branch_id', 'seller_legal_name',
                    'taxpayer_identifier', 'terminal_id', 'economic_code',
                    'environment', 'provider_key', 'status',
                ]);
            $afterProfileSnapshot = $this->profileSnapshot($afterProfile);

            $this->recordProfileEvent(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                $profileId,
                'saved',
                $existing ? (string) $existing->status : null,
                'draft',
                (int) $request->user()->getKey(),
                'profile_saved',
                $beforeProfileSnapshot,
                $afterProfileSnapshot,
            );
        });

        return back()->with('success', 'پروفایل مالیاتی در وضعیت پیش‌نویس ذخیره شد؛ ارسال واقعی فعال نشده است.');
    }

    public function submitProfile(
        Workspace $workspace,
        int $profile,
        Request $request,
        CurrentTenant $currentTenant,
        WorkspacePermission $permissions,
        EntitlementService $entitlements,
        RecordAuditEvent $audit,
    ): RedirectResponse {
        $tenant = $currentTenant->require();

        DB::transaction(function () use (
            $workspace,
            $profile,
            $request,
            $permissions,
            $entitlements,
            $audit,
            $tenant,
        ): void {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($lockedWorkspace->isBusiness() && ! $lockedWorkspace->isArchived(), 404);
            $entitlements->assertCanWriteBusinessWorkspace($tenant, $lockedWorkspace);

            $membership = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('user_id', $request->user()->getKey())
                ->where('status', 'active')
                ->first(['role']);

            abort_unless($membership, 403);
            $role = (string) $membership->role;
            $permissions->assert($role, 'tax_invoices.manage', (int) $lockedWorkspace->getKey());

            $taxProfile = DB::table('tax_invoice_profiles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $profile)
                ->lockForUpdate()
                ->first();

            abort_unless($taxProfile, 404);

            $branchId = $taxProfile->branch_id === null ? null : (int) $taxProfile->branch_id;
            if (! in_array($role, ['owner', 'admin'], true)) {
                $allowed = $branchId !== null && DB::table('branch_memberships')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('branch_id', $branchId)
                    ->where('user_id', $request->user()->getKey())
                    ->where('status', 'active')
                    ->exists();

                abort_unless($allowed, 403, 'برای ارسال پروفایل جهت بررسی، دسترسی شعبه الزامی است.');
            }

            if ($taxProfile->status !== 'draft') {
                throw ValidationException::withMessages([
                    'profile' => 'فقط پروفایل پیش‌نویس قابل ارسال برای بررسی است.',
                ]);
            }

            if (! filled($taxProfile->seller_legal_name)
                || ! filled($taxProfile->taxpayer_identifier)
                || ! filled($taxProfile->terminal_id)) {
                throw ValidationException::withMessages([
                    'profile' => 'اطلاعات هویتی و شناسه پایانه برای ارسال به بررسی کامل نیست.',
                ]);
            }

            DB::table('tax_invoice_profiles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $profile)
                ->update([
                    'status' => 'pending_review',
                    'updated_by' => $request->user()->getKey(),
                    'updated_at' => now(),
                ]);

            $audit->execute(
                $tenant,
                $lockedWorkspace,
                $request->user(),
                'tax_invoice.profile.submitted',
                $profile,
                [
                    'branch_id' => $branchId,
                    'environment' => 'sandbox',
                ],
            );

            $this->recordProfileEvent(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                $profile,
                'submitted',
                'draft',
                'pending_review',
                (int) $request->user()->getKey(),
                'submitted_for_internal_review',
            );
        });

        return back()->with('success', 'پروفایل برای بررسی داخلی ارسال شد؛ اتصال و ارسال واقعی همچنان غیرفعال است.');
    }

    public function approveProfileForSandbox(
        Workspace $workspace,
        int $profile,
        Request $request,
        CurrentTenant $currentTenant,
        WorkspacePermission $permissions,
        EntitlementService $entitlements,
        RecordAuditEvent $audit,
    ): RedirectResponse {
        $tenant = $currentTenant->require();

        DB::transaction(function () use (
            $workspace,
            $profile,
            $request,
            $permissions,
            $entitlements,
            $audit,
            $tenant,
        ): void {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($lockedWorkspace->isBusiness() && ! $lockedWorkspace->isArchived(), 404);
            $entitlements->assertCanWriteBusinessWorkspace($tenant, $lockedWorkspace);

            $membership = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('user_id', $request->user()->getKey())
                ->where('status', 'active')
                ->first(['role']);

            abort_unless($membership, 403);
            $role = (string) $membership->role;
            $permissions->assert($role, 'tax_invoices.manage', (int) $lockedWorkspace->getKey());
            abort_unless(in_array($role, ['owner', 'admin'], true), 403);

            $taxProfile = DB::table('tax_invoice_profiles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $profile)
                ->lockForUpdate()
                ->first();

            abort_unless($taxProfile, 404);

            if ($taxProfile->status !== 'pending_review') {
                throw ValidationException::withMessages([
                    'profile' => 'فقط پروفایل در انتظار بررسی قابل تأیید داخلی است.',
                ]);
            }

            $latestSubmission = DB::table('tax_invoice_profile_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('profile_id', $profile)
                ->where('event_key', 'submitted')
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->first(['actor_user_id']);

            if (! $latestSubmission
                || $latestSubmission->actor_user_id === null
                || (int) $latestSubmission->actor_user_id === (int) $request->user()->getKey()) {
                throw ValidationException::withMessages([
                    'profile' => 'برای تفکیک وظایف، تأییدکننده داخلی باید با ارسال‌کننده پروفایل متفاوت باشد.',
                ]);
            }

            $branchId = $taxProfile->branch_id === null ? null : (int) $taxProfile->branch_id;

            DB::table('tax_invoice_profiles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $profile)
                ->update([
                    'status' => 'ready_for_sandbox',
                    'reviewed_at' => now(),
                    'reviewed_by' => $request->user()->getKey(),
                    'updated_by' => $request->user()->getKey(),
                    'updated_at' => now(),
                ]);

            $audit->execute(
                $tenant,
                $lockedWorkspace,
                $request->user(),
                'tax_invoice.profile.approved_for_sandbox',
                $profile,
                [
                    'branch_id' => $branchId,
                    'environment' => 'sandbox',
                ],
            );

            $this->recordProfileEvent(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                $profile,
                'approved_for_sandbox',
                'pending_review',
                'ready_for_sandbox',
                (int) $request->user()->getKey(),
                'reviewed_for_sandbox',
            );
        });

        return back()->with('success', 'پروفایل پس از بررسی داخلی برای آزمون Sandbox آماده شد؛ این وضعیت تأیید سازمان امور مالیاتی نیست.');
    }

    public function createSaleSnapshot(
        Workspace $workspace,
        int $saleOrder,
        Request $request,
        CreateSalesTaxInvoiceSnapshot $snapshots,
    ): RedirectResponse {
        $submissionId = $snapshots->execute(
            $workspace,
            $request->user(),
            $saleOrder,
        );

        return back()->with(
            'success',
            'Snapshot رمزنگاری‌شده صورتحساب در Outbox ثبت شد (#'.$submissionId.')؛ ارسال به سازمان امور مالیاتی انجام نشده است.',
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decryptProfileSnapshot(?string $ciphertext): ?array
    {
        if (! filled($ciphertext)) {
            return null;
        }

        try {
            $snapshot = json_decode(
                Crypt::decryptString($ciphertext),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );

            return is_array($snapshot) ? $snapshot : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, int|string|null>|null
     */
    private function profileSnapshot(?object $profile): ?array
    {
        if ($profile === null) {
            return null;
        }

        return [
            'scope_key' => (string) $profile->scope_key,
            'branch_id' => $profile->branch_id === null ? null : (int) $profile->branch_id,
            'seller_legal_name' => (string) $profile->seller_legal_name,
            'taxpayer_identifier' => Crypt::decryptString((string) $profile->taxpayer_identifier),
            'terminal_id' => Crypt::decryptString((string) $profile->terminal_id),
            'economic_code' => $profile->economic_code === null
                ? null
                : Crypt::decryptString((string) $profile->economic_code),
            'environment' => (string) $profile->environment,
            'provider_key' => (string) $profile->provider_key,
            'status' => (string) $profile->status,
        ];
    }

    private function recordProfileEvent(
        int $tenantId,
        int $workspaceId,
        int $profileId,
        string $eventKey,
        ?string $fromStatus,
        string $toStatus,
        int $actorUserId,
        ?string $summary,
        ?string $reviewNote = null,
        ?array $beforeSnapshot = null,
        ?array $afterSnapshot = null,
    ): void {
        DB::table('tax_invoice_profile_events')->insert([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'profile_id' => $profileId,
            'event_key' => $eventKey,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'summary' => $summary,
            'review_note' => $reviewNote,
            'before_snapshot_ciphertext' => $beforeSnapshot === null
                ? null
                : Crypt::encryptString(json_encode($beforeSnapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
            'after_snapshot_ciphertext' => $afterSnapshot === null
                ? null
                : Crypt::encryptString(json_encode($afterSnapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
            'actor_user_id' => $actorUserId,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function rejectProfile(
        Workspace $workspace,
        int $profile,
        Request $request,
        CurrentTenant $currentTenant,
        WorkspacePermission $permissions,
        EntitlementService $entitlements,
        RecordAuditEvent $audit,
    ): RedirectResponse {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $tenant = $currentTenant->require();
        DB::transaction(function () use ($workspace, $profile, $request, $permissions, $entitlements, $audit, $tenant, $data): void {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($lockedWorkspace->isBusiness() && ! $lockedWorkspace->isArchived(), 404);
            $entitlements->assertCanWriteBusinessWorkspace($tenant, $lockedWorkspace);

            $membership = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('user_id', $request->user()->getKey())
                ->where('status', 'active')
                ->first(['role']);

            abort_unless($membership, 403);
            $role = (string) $membership->role;
            $permissions->assert($role, 'tax_invoices.manage', (int) $lockedWorkspace->getKey());
            abort_unless(in_array($role, ['owner', 'admin'], true), 403);

            $taxProfile = DB::table('tax_invoice_profiles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $profile)
                ->lockForUpdate()
                ->first();

            abort_unless($taxProfile, 404);
            if ($taxProfile->status !== 'pending_review') {
                throw ValidationException::withMessages([
                    'profile' => 'فقط پروفایل در انتظار بررسی داخلی قابل رد است.',
                ]);
            }

            $latestSubmission = DB::table('tax_invoice_profile_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('profile_id', $profile)
                ->where('event_key', 'submitted')
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->first(['actor_user_id']);

            if (! $latestSubmission
                || $latestSubmission->actor_user_id === null
                || (int) $latestSubmission->actor_user_id === (int) $request->user()->getKey()) {
                throw ValidationException::withMessages([
                    'profile' => 'برای تفکیک وظایف، بررسی‌کننده باید با ارسال‌کننده پروفایل متفاوت باشد.',
                ]);
            }

            $branchId = $taxProfile->branch_id === null ? null : (int) $taxProfile->branch_id;
            $reason = trim($data['reason']);

            DB::table('tax_invoice_profiles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $profile)
                ->update([
                    'status' => 'rejected',
                    'reviewed_at' => now(),
                    'reviewed_by' => $request->user()->getKey(),
                    'updated_by' => $request->user()->getKey(),
                    'updated_at' => now(),
                ]);

            $this->recordProfileEvent(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                $profile,
                'rejected',
                'pending_review',
                'rejected',
                (int) $request->user()->getKey(),
                'internal_review_rejected',
                $reason,
            );

            $audit->execute(
                $tenant,
                $lockedWorkspace,
                $request->user(),
                'tax_invoice.profile.rejected',
                $profile,
                [
                    'branch_id' => $branchId,
                    'environment' => 'sandbox',
                ],
            );
        });

        return back()->with('success', 'پروفایل در بررسی داخلی رد شد؛ دلیل و سابقه آن ثبت شد.');
    }

    public function cancelSubmission(
        Workspace $workspace,
        int $submission,
        Request $request,
        CurrentTenant $currentTenant,
        WorkspacePermission $permissions,
        EntitlementService $entitlements,
    ): RedirectResponse {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $tenant = $currentTenant->require();
        DB::transaction(function () use (
            $workspace,
            $submission,
            $request,
            $permissions,
            $entitlements,
            $tenant,
            $data,
        ): void {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($lockedWorkspace->isBusiness() && ! $lockedWorkspace->isArchived(), 404);
            $entitlements->assertCanWriteBusinessWorkspace($tenant, $lockedWorkspace);

            $membership = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('user_id', $request->user()->getKey())
                ->where('status', 'active')
                ->first(['role']);

            abort_unless($membership, 403);
            $role = (string) $membership->role;
            $permissions->assert($role, 'tax_invoices.manage', (int) $lockedWorkspace->getKey());
            abort_unless(in_array($role, ['owner', 'admin'], true), 403);

            $outbox = DB::table('tax_invoice_outbox')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $submission)
                ->lockForUpdate()
                ->first();

            abort_unless($outbox, 404);

            if ($outbox->status !== 'awaiting_provider'
                || $outbox->provider_key !== 'unconfigured'
                || $outbox->provider_tracking_id !== null
                || $outbox->submitted_at !== null
                || $outbox->confirmed_at !== null
                || $outbox->cancelled_at !== null) {
                throw ValidationException::withMessages([
                    'submission' => 'فقط Snapshot در صف داخلی و بدون شناسه ارسال خارجی قابل لغو است.',
                ]);
            }

            $reason = trim($data['reason']);
            DB::table('tax_invoice_outbox')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $submission)
                ->update([
                    'status' => 'cancelled',
                    'cancelled_at' => now(),
                    'cancelled_by' => $request->user()->getKey(),
                    'cancel_reason' => $reason,
                    'updated_at' => now(),
                ]);

            DB::table('tax_invoice_outbox_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'submission_id' => $submission,
                'event_key' => 'submission_cancelled',
                'from_status' => 'awaiting_provider',
                'to_status' => 'cancelled',
                'response_code' => null,
                'response_summary' => 'Snapshot داخلی پیش از ارسال خارجی لغو شد.',
                'actor_user_id' => $request->user()->getKey(),
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('audit_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'actor_user_id' => $request->user()->getKey(),
                'event_key' => 'tax_invoice.outbox.cancelled',
                'subject_type' => 'tax_invoice_outbox',
                'subject_id' => $submission,
                'metadata' => json_encode([
                    'invoice_uid' => (string) $outbox->invoice_uid,
                    'source_type' => (string) $outbox->source_type,
                    'source_id' => (int) $outbox->source_id,
                    'reason_length' => mb_strlen($reason),
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return back()->with('success', 'Snapshot داخلی لغو شد؛ امکان تهیه نسخه اصلاح‌شده وجود دارد و هیچ ارسال خارجی انجام نشده است.');
    }

    public function downloadInternalSnapshot(
        Workspace $workspace,
        int $submission,
        Request $request,
        CurrentTenant $currentTenant,
        WorkspacePermission $permissions,
    ): StreamedResponse {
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
        $role = (string) $membership->role;
        $permissions->assert($role, 'tax_invoices.manage', (int) $lockedWorkspace->getKey());

        $branchScope = in_array($role, ['owner', 'admin'], true)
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

        $record = DB::table('tax_invoice_outbox as outbox')
            ->leftJoin('tax_invoice_profiles as profiles', function ($join): void {
                $join->on('profiles.id', '=', 'outbox.tax_profile_id')
                    ->on('profiles.tenant_id', '=', 'outbox.tenant_id')
                    ->on('profiles.workspace_id', '=', 'outbox.workspace_id');
            })
            ->where('outbox.tenant_id', $tenant->getKey())
            ->where('outbox.workspace_id', $lockedWorkspace->getKey())
            ->where('outbox.id', $submission)
            ->when($branchScope !== null, fn ($query) => $query->whereIn('outbox.branch_id', $branchScope))
            ->first([
                'outbox.id',
                'outbox.branch_id',
                'profiles.branch_id as tax_profile_branch_id',
                'outbox.invoice_uid',
                'outbox.payload_ciphertext',
                'outbox.payload_hash',
                'outbox.status',
                'outbox.provider_key',
                'outbox.provider_tracking_id',
                'outbox.submitted_at',
                'outbox.confirmed_at',
            ]);

        abort_unless($record, 404);

        if ($branchScope !== null) {
            abort_unless(
                $record->tax_profile_branch_id !== null
                    && (int) $record->tax_profile_branch_id === (int) ($record->branch_id ?? 0),
                404,
            );
        }

        try {
            $json = Crypt::decryptString((string) $record->payload_ciphertext);
            $payload = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            abort(422, 'Snapshot رمزنگاری‌شده قابل رمزگشایی یا اعتبارسنجی نیست.');
        }

        if (! hash_equals((string) $record->payload_hash, hash('sha256', $json))) {
            abort(409, 'هش Snapshot با محتوای رمزنگاری‌شده یکسان نیست.');
        }

        abort_unless(
            is_array($payload)
                && ($payload['snapshot_schema'] ?? null) === 'lenya.tax_invoice_snapshot.v1'
                && ($payload['official_provider_schema'] ?? null) === false
                && ($payload['provenance']['external_submission_performed'] ?? null) === false,
            409,
            'این فایل Snapshot داخلی لنیاست و قالب رسمی تأییدشده صورتحساب نیست.',
        );

        abort_unless(
            in_array((string) $record->status, ['awaiting_provider', 'cancelled'], true)
                && $record->provider_key === 'unconfigured'
                && $record->provider_tracking_id === null
                && $record->submitted_at === null
                && $record->confirmed_at === null,
            409,
            'فقط Snapshot داخلی که هرگز به Provider ارسال نشده است از این مسیر قابل دریافت است.',
        );

        $exportedAt = now();
        $payload['export_metadata'] = [
            'exported_at' => $exportedAt->toIso8601String(),
            'exported_by' => (int) $request->user()->getKey(),
            'export_format' => 'lenya.internal.tax_invoice_snapshot.v1',
            'original_payload_hash' => (string) $record->payload_hash,
            'official_invoice_format' => false,
            'external_submission_performed' => false,
        ];

        DB::table('tax_invoice_outbox_events')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $lockedWorkspace->getKey(),
            'submission_id' => $submission,
            'event_key' => 'internal_snapshot_downloaded',
            'from_status' => (string) $record->status,
            'to_status' => (string) $record->status,
            'response_code' => null,
            'response_summary' => 'Snapshot داخلی توسط کاربر مجاز برای بایگانی دریافت شد؛ وضعیت ارسال تغییر نکرد.',
            'actor_user_id' => $request->user()->getKey(),
            'occurred_at' => $exportedAt,
            'created_at' => $exportedAt,
            'updated_at' => $exportedAt,
        ]);

        DB::table('audit_events')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $lockedWorkspace->getKey(),
            'actor_user_id' => $request->user()->getKey(),
            'event_key' => 'tax_invoice.outbox.internal_snapshot_downloaded',
            'subject_type' => 'tax_invoice_outbox',
            'subject_id' => $submission,
            'metadata' => json_encode([
                'invoice_uid' => (string) $record->invoice_uid,
                'branch_id' => $record->branch_id === null ? null : (int) $record->branch_id,
                'payload_hash' => (string) $record->payload_hash,
                'status' => (string) $record->status,
                'export_format' => 'lenya.internal.tax_invoice_snapshot.v1',
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'occurred_at' => $exportedAt,
            'created_at' => $exportedAt,
            'updated_at' => $exportedAt,
        ]);

        $downloadJson = json_encode(
            $payload,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT,
        );
        $filename = 'lenya-internal-tax-snapshot-'.$record->invoice_uid.'.json';

        return response()->streamDownload(
            static function () use ($downloadJson): void {
                echo $downloadJson;
            },
            $filename,
            [
                'Content-Type' => 'application/json; charset=utf-8',
                'Cache-Control' => 'private, no-store, max-age=0',
                'Pragma' => 'no-cache',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    public function approveProviderSchema(
        Workspace $workspace,
        int $submission,
        Request $request,
        ApproveTaxInvoiceProviderSchema $approval,
    ): RedirectResponse {
        $data = $request->validate([
            'provider_invoice' => ['nullable', 'array'],
            'confirm_official_schema_review' => ['required', 'accepted'],
        ]);

        $approval->execute(
            $workspace,
            $request->user(),
            $submission,
            $data['provider_invoice'] ?? null,
            true,
        );

        return back()->with(
            'success',
            'نسخهٔ Schema و شناسهٔ مالیاتی صورتحساب ثبت و برای تأیید پروتکل آماده شد؛ این اقدام به‌تنهایی ارسال خارجی را فعال نمی‌کند.',
        );
    }

    public function reconcileSubmission(
        Workspace $workspace,
        int $submission,
        Request $request,
        CurrentTenant $currentTenant,
        WorkspacePermission $permissions,
        EntitlementService $entitlements,
    ): RedirectResponse {
        $data = $request->validate([
            'attempt_uuid' => ['required', 'uuid'],
        ]);

        $tenant = $currentTenant->require();
        $lockedWorkspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspace->getKey())
            ->firstOrFail();

        abort_unless($lockedWorkspace->isBusiness() && ! $lockedWorkspace->isArchived(), 404);
        $entitlements->assertCanWriteBusinessWorkspace($tenant, $lockedWorkspace);

        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('user_id', $request->user()->getKey())
            ->where('status', 'active')
            ->first(['role']);

        abort_unless($membership, 403);
        $role = (string) $membership->role;
        $permissions->assert($role, 'tax_invoices.manage', (int) $lockedWorkspace->getKey());
        abort_unless(in_array($role, ['owner', 'admin'], true), 403);

        $record = DB::table('tax_invoice_outbox')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('id', $submission)
            ->whereIn('status', ['reconciliation_required', 'queued', 'submitted'])
            ->first(['id', 'branch_id', 'status']);

        abort_unless($record, 404);

        $attempt = DB::table('tax_invoice_submission_attempts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('submission_id', $record->id)
            ->where('attempt_uuid', $data['attempt_uuid'])
            ->whereIn('status', ['reconciliation_required', 'succeeded'])
            ->where(function ($query): void {
                $query->whereNull('next_inquiry_at')->orWhere('next_inquiry_at', '<=', now());
            })
            ->whereNotNull('request_trace_id')
            ->whereNotNull('dispatched_at')
            ->first(['id', 'attempt_uuid']);

        abort_unless($attempt, 404);

        $assignmentExists = DB::table('tax_invoice_outbox_fiscal_assignments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('submission_id', $record->id)
            ->exists();

        abort_unless($assignmentExists, 409, 'برای تطبیق باید حافظه مالیاتی و اعتبارنامه ثبت‌شده وجود داشته باشد.');

        DB::table('tax_invoice_outbox_events')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $lockedWorkspace->getKey(),
            'submission_id' => $record->id,
            'event_key' => $record->status === 'reconciliation_required' ? 'reconciliation_requested' : 'provider_status_inquiry_requested',
            'from_status' => (string) $record->status,
            'to_status' => (string) $record->status,
            'response_code' => null,
            'response_summary' => 'مالک فضای کاری درخواست استعلام وضعیت این تلاش مشخص را از سامانه ثبت کرد.',
            'actor_user_id' => $request->user()->getKey(),
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('audit_events')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $lockedWorkspace->getKey(),
            'actor_user_id' => $request->user()->getKey(),
            'event_key' => 'tax_invoice.outbox.provider_inquiry_requested',
            'subject_type' => 'tax_invoice_submission_attempt',
            'subject_id' => $attempt->id,
            'metadata' => json_encode([
                'submission_id' => (int) $record->id,
                'attempt_uuid' => (string) $attempt->attempt_uuid,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        ReconcileTaxInvoiceSubmission::dispatch(
            (int) $tenant->getKey(),
            (int) $lockedWorkspace->getKey(),
            (int) $record->id,
            (string) $attempt->attempt_uuid,
        )->onQueue('tax-moadian')->afterCommit();

        return back()->with('success', 'استعلام سامانه برای همین تلاش ثبت شد؛ تا دریافت نتیجه، ارسال مجدد همان تلاش فعال نمی‌شود.');
    }
}
