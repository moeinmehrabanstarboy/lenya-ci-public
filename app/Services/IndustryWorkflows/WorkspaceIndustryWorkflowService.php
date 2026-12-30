<?php

namespace App\Services\IndustryWorkflows;

use App\Models\Branch;
use App\Models\IndustryWorkflowEvent;
use App\Models\IndustryWorkflowItem;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\IndustryWorkflows\IndustryWorkflowCatalog;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspaceProfileAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;

final class WorkspaceIndustryWorkflowService
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceProfileAccess $profileAccess,
        private readonly WorkspacePermission $permissions,
        private readonly FinancialAccountAuthorization $financialAuthorization,
    ) {}

    public function workspaceEntryBranchId(int $workspaceId, User $actor): ?int
    {
        $tenant = $this->currentTenant->require();
        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId)
            ->firstOrFail();

        if (! $workspace->isBusiness() || $workspace->isArchived()) {
            throw new AuthorizationException('این گردش‌کار فقط در فضای کاری تجاری فعال در دسترس است.');
        }

        $this->profileAccess->assertSupportsModule($workspace, 'industry_workflows');
        $membership = $this->membership($tenant, $workspace, $actor);
        if (! $this->permissions->allows($membership->role, 'industry_workflows.view', (int) $workspace->getKey())) {
            throw new AuthorizationException('مجوز مشاهده گردش‌کارهای تخصصی را ندارید.');
        }

        $branchScope = $this->financialAuthorization->branchScope($workspace, $tenant, $actor);

        return Branch::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->when($branchScope !== null, fn ($query) => $query->whereIn('id', $branchScope))
            ->orderByDesc('is_main')
            ->orderBy('id')
            ->value('id');
    }

    /** @return array<string, mixed> */
    public function definition(Workspace $workspace, Branch $branch, User $actor): array
    {
        [, , , $profile] = $this->context($workspace, $branch, $actor, false);

        try {
            return IndustryWorkflowCatalog::forProfile($profile);
        } catch (InvalidArgumentException $exception) {
            throw new AuthorizationException('برای این پروفایل گردش‌کار تخصصی ثبت نشده است.', previous: $exception);
        }
    }

    /** @return array<string, mixed> */
    /**
     * @param  array{q?: string|null, record_type?: string|null, status?: string|null, page?: int|string|null}  $filters
     * @return array<string, mixed>
     */
    public function pageData(Workspace $workspace, Branch $branch, User $actor, array $filters = []): array
    {
        [$tenant, $lockedWorkspace, $lockedBranch, $profile, $role, $canManage] = $this->context($workspace, $branch, $actor, false);
        $definition = IndustryWorkflowCatalog::forProfile($profile);
        $baseQuery = IndustryWorkflowItem::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('branch_id', $lockedBranch->getKey())
            ->where('domain_key', $definition['key']);
        $filteredQuery = clone $baseQuery;
        $search = trim((string) ($filters['q'] ?? ''));
        $recordTypeFilter = trim((string) ($filters['record_type'] ?? ''));
        $statusFilter = trim((string) ($filters['status'] ?? ''));

        if ($search !== '') {
            $filteredQuery->where(static function ($query) use ($search): void {
                $query->where('title', 'like', '%'.$search.'%')
                    ->orWhere('reference', 'like', '%'.$search.'%');
            });
        }

        if ($recordTypeFilter !== '') {
            $filteredQuery->where('record_type', $recordTypeFilter);
        }

        if ($statusFilter !== '') {
            $filteredQuery->where('status', $statusFilter);
        }

        $perPage = 25;
        $filteredTotal = (clone $filteredQuery)->count();
        $lastPage = max(1, (int) ceil($filteredTotal / $perPage));
        $currentPage = min(max(1, (int) ($filters['page'] ?? 1)), $lastPage);
        $items = (clone $filteredQuery)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->offset(($currentPage - 1) * $perPage)
            ->limit($perPage)
            ->get();
        $pagination = [
            'currentPage' => $currentPage,
            'lastPage' => $lastPage,
            'perPage' => $perPage,
            'total' => $filteredTotal,
            'from' => $filteredTotal === 0 ? 0 : (($currentPage - 1) * $perPage) + 1,
            'to' => min($currentPage * $perPage, $filteredTotal),
        ];

        $statusCounts = (clone $baseQuery)
            ->select('status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(static fn ($count): int => (int) $count)
            ->all();

        $canManageOperations = $this->permissions->allows(
            $role,
            'operations.manage',
            (int) $lockedWorkspace->getKey(),
        );

        $itemsPayload = $items->map(function (IndustryWorkflowItem $item) use ($definition, $canManage, $canManageOperations): array {
            $record = IndustryWorkflowCatalog::forRecordType($definition['key'], $item->record_type);
            $statusLabels = $record['statuses'];
            $details = $item->details ?? [];
            $detailRows = [];
            foreach ($details as $key => $value) {
                $field = $record['fields'][$key] ?? [];
                $optionLabels = $field['option_labels'] ?? [];
                $displayValue = is_string($value) && array_key_exists($value, $optionLabels)
                    ? $optionLabels[$value]
                    : $value;

                $detailRows[] = [
                    'key' => (string) $key,
                    'label' => $field['label'] ?? (string) $key,
                    'value' => $displayValue,
                ];
            }

            return [
                'id' => (int) $item->getKey(),
                'reference' => $item->reference,
                'recordType' => $item->record_type,
                'recordTypeLabel' => $record['label'],
                'title' => $item->title,
                'contactName' => $definition['key'] === 'medical_practice' ? null : $item->contact_name,
                'contactPhone' => $definition['key'] === 'medical_practice' ? null : $item->contact_phone,
                'scheduledAt' => $item->scheduled_at?->toIso8601String(),
                'dueOn' => $item->due_on?->toDateString(),
                'quantity' => $item->quantity === null ? null : (string) $item->quantity,
                'unit' => $item->unit,
                'amount' => $item->amount === null ? null : (string) $item->amount,
                'currency' => $item->currency,
                'status' => $item->status,
                'statusLabel' => $statusLabels[$item->status] ?? $item->status,
                'details' => $detailRows,
                'editableDetails' => $canManage ? ($item->details ?? []) : [],
                'revision' => (int) $item->revision,
                'updatedAt' => $item->updated_at?->toIso8601String(),
                'transitions' => $canManage
                    ? array_map(
                        static fn (string $status): array => [
                            'key' => $status,
                            'label' => $statusLabels[$status] ?? $status,
                        ],
                        array_values(array_filter(
                            IndustryWorkflowCatalog::allowedTransitions($definition['key'], $item->record_type, $item->status),
                            static fn (string $status): bool => ! (
                                $definition['key'] === 'auto_service'
                                && $item->record_type === 'labor_entry'
                                && ! $canManageOperations
                                && in_array($status, ['approved', 'rejected'], true)
                            ),
                        )),
                    )
                    : [],
            ];
        })->values()->all();

        $events = IndustryWorkflowEvent::query()
            ->with(['actor:id,name', 'item:id,record_type,title'])
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('branch_id', $lockedBranch->getKey())
            ->whereIn('item_id', $items->modelKeys())
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(static function (IndustryWorkflowEvent $event) use ($definition): array {
                $record = IndustryWorkflowCatalog::forRecordType(
                    $definition['key'],
                    (string) $event->item?->record_type,
                );

                return [
                    'id' => (int) $event->getKey(),
                    'itemId' => (int) $event->item_id,
                    'revision' => (int) $event->revision,
                    'eventType' => $event->event_type,
                    'fromStatus' => $event->from_status,
                    'fromStatusLabel' => $event->from_status === null
                        ? null
                        : ($record['statuses'][$event->from_status] ?? $event->from_status),
                    'toStatus' => $event->to_status,
                    'toStatusLabel' => $record['statuses'][$event->to_status] ?? $event->to_status,
                    'changedFields' => $event->event_type === 'details_updated'
                        ? array_values(array_filter(array_map(
                            static fn (string $fieldKey): ?string => $record['fields'][$fieldKey]['label'] ?? null,
                            $event->payload['changed_fields'] ?? [],
                        )))
                        : [],
                    'itemTitle' => $event->item?->title,
                    'actor' => $event->actor?->name ?? 'سامانه',
                    'createdAt' => $event->created_at?->toIso8601String(),
                ];
            })->values()->all();

        $typeOptions = [];
        $statusLabels = [];
        foreach ($definition['record_types'] as $key => $record) {
            $statusLabels += $record['statuses'];
            $typeOptions[] = [
                'key' => $key,
                'label' => $record['label'],
                'initialStatus' => $record['initial_status'],
                'fields' => array_map(
                    static fn (string $fieldKey, array $field): array => [
                        'key' => $fieldKey,
                        'label' => $field['label'],
                        'type' => $field['type'],
                        'required' => (bool) ($field['required'] ?? false),
                        'options' => array_map(
                            static fn (string $option): array => [
                                'value' => $option,
                                'label' => $field['option_labels'][$option] ?? $option,
                            ],
                            $field['options'] ?? [],
                        ),
                    ],
                    array_keys($record['fields']),
                    array_values($record['fields']),
                ),
            ];
        }

        return [
            'workspace' => [
                'id' => (int) $lockedWorkspace->getKey(),
                'name' => $lockedWorkspace->name,
                'profileId' => (string) $profile['id'],
            ],
            'branch' => [
                'id' => (int) $lockedBranch->getKey(),
                'name' => $lockedBranch->name,
            ],
            'definition' => [
                'key' => $definition['key'],
                'title' => $definition['title'],
                'workflowTitle' => $definition['workflow_title'] ?? $definition['title'],
                'description' => $definition['description'],
                'privacyMode' => $definition['privacy_mode'] ?? null,
                'recordTypes' => $typeOptions,
                'statuses' => $statusCounts,
                'statusLabels' => $statusLabels,
                'total' => (clone $baseQuery)->count(),
            ],
            'items' => $itemsPayload,
            'events' => $events,
            'filters' => [
                'q' => $search,
                'record_type' => $recordTypeFilter,
                'status' => $statusFilter,
            ],
            'pagination' => $pagination,
            'canManage' => $canManage,
        ];
    }

    /** @param array<string, mixed> $data */
    public function create(Workspace $workspace, Branch $branch, User $actor, array $data): IndustryWorkflowItem
    {
        return DB::transaction(function () use ($workspace, $branch, $actor, $data): IndustryWorkflowItem {
            [$tenant, $lockedWorkspace, $lockedBranch, $profile] = $this->context($workspace, $branch, $actor, true);
            $definition = IndustryWorkflowCatalog::forProfile($profile);
            $recordType = Validator::make($data, [
                'record_type' => ['required', 'string', Rule::in(array_keys($definition['record_types']))],
            ])->validate()['record_type'];
            $recordDefinition = IndustryWorkflowCatalog::forRecordType($definition['key'], $recordType);
            $rawDetails = $data['details'] ?? [];
            if (is_array($rawDetails)) {
                $unknownDetailKeys = array_diff(array_keys($rawDetails), array_keys($recordDefinition['fields']));

                if ($unknownDetailKeys !== []) {
                    throw ValidationException::withMessages([
                        'details' => 'فیلدهای خارج از تعریف گردش‌کار ارسال شده‌اند.',
                    ]);
                }
            }

            $validated = Validator::make(
                $data,
                IndustryWorkflowCatalog::createRules($definition['key'], $recordType),
            )->validate();
            $data = ['record_type' => $recordType, ...$validated];
            $record = IndustryWorkflowCatalog::forRecordType($definition['key'], (string) $data['record_type']);
            $details = $this->normalizeDetails($definition['key'], (string) $data['record_type'], $data['details'] ?? []);
            $normalized = [
                'tenant_id' => (int) $tenant->getKey(),
                'workspace_id' => (int) $lockedWorkspace->getKey(),
                'branch_id' => (int) $lockedBranch->getKey(),
                'domain_key' => (string) $definition['key'],
                'record_type' => (string) $data['record_type'],
                'title' => match (true) {
                    $definition['key'] === 'medical_practice' => 'نوبت اداری',
                    $definition['key'] === 'sports_facility' && $recordType === 'attendance_entry' => 'ثبت حضور ورزشی',
                    $definition['key'] === 'auto_service' && $recordType === 'labor_entry' => 'ثبت زمان نیروی کار خودرو',
                    default => trim((string) ($data['title'] ?? '')),
                },
                'contact_name' => isset($data['contact_name']) ? trim((string) $data['contact_name']) : null,
                'contact_phone' => isset($data['contact_phone']) ? trim((string) $data['contact_phone']) : null,
                'scheduled_at' => $data['scheduled_at'] ?? ($details['scheduled_at'] ?? null),
                'due_on' => $data['due_on'] ?? null,
                'quantity' => $data['quantity'] ?? null,
                'unit' => $data['unit'] ?? null,
                'amount' => $data['amount'] ?? null,
                'currency' => isset($data['currency']) ? strtoupper((string) $data['currency']) : null,
                'details' => $details,
            ];
            $payloadHash = $this->payloadHash([
                'tenant_id' => (int) $tenant->getKey(),
                'workspace_id' => (int) $lockedWorkspace->getKey(),
                'branch_id' => (int) $lockedBranch->getKey(),
                ...$normalized,
            ]);
            $existing = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', (string) $data['idempotency_key'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'کلید تکرار با اطلاعات متفاوت قابل استفاده نیست.',
                    ]);
                }

                return $existing;
            }

            $this->assertScheduleAvailability(
                $tenant,
                $lockedWorkspace,
                $lockedBranch,
                $definition['key'],
                $recordType,
                $details,
            );
            $this->assertLinkedRecordReferences(
                $tenant,
                $lockedWorkspace,
                $lockedBranch,
                $definition['key'],
                $recordType,
                $details,
            );

            $organization = $lockedWorkspace->organization;
            $item = IndustryWorkflowItem::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $lockedBranch->getKey(),
                'domain_key' => $definition['key'],
                'record_type' => $record['key'],
                'reference' => Str::upper(Str::random(10)),
                'title' => $normalized['title'],
                'contact_name' => $normalized['contact_name'],
                'contact_phone' => $normalized['contact_phone'],
                'scheduled_at' => $normalized['scheduled_at'],
                'due_on' => $normalized['due_on'],
                'quantity' => $normalized['quantity'],
                'unit' => $normalized['unit'],
                'amount' => $normalized['amount'],
                'currency' => $definition['key'] === 'currency_exchange'
                    ? null
                    : ($normalized['currency'] ?? $organization?->currency),
                'status' => $record['initial_status'],
                'details' => $details,
                'revision' => 1,
                'created_by' => $actor->getKey(),
                'updated_by' => $actor->getKey(),
                'idempotency_key' => (string) $data['idempotency_key'],
                'payload_hash' => $payloadHash,
            ]);

            $this->appendEvent(
                $tenant,
                $lockedWorkspace,
                $lockedBranch,
                $item,
                $actor,
                'created',
                null,
                $item->status,
                'create-'.hash('sha256', (string) $data['idempotency_key']),
                $payloadHash,
                ['record_type' => $item->record_type],
            );

            return $item;
        }, 3);
    }

    /**
     * Updates an allow-listed detail payload with revision and idempotency protection.
     *
     * @param  array<string, mixed>  $details
     */
    public function updateDetails(
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
        User $actor,
        array $details,
        int $expectedRevision,
        string $idempotencyKey,
    ): IndustryWorkflowItem {
        Validator::make(
            ['revision' => $expectedRevision, 'idempotency_key' => $idempotencyKey],
            [
                'revision' => ['required', 'integer', 'min:1'],
                'idempotency_key' => ['required', 'string', 'min:20', 'max:100'],
            ],
        )->validate();

        return DB::transaction(function () use (
            $workspace,
            $branch,
            $item,
            $actor,
            $details,
            $expectedRevision,
            $idempotencyKey,
        ): IndustryWorkflowItem {
            [$tenant, $lockedWorkspace, $lockedBranch, $profile] = $this->context($workspace, $branch, $actor, true);
            $definition = IndustryWorkflowCatalog::forProfile($profile);
            $lockedItem = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->where('domain_key', $definition['key'])
                ->whereKey($item->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $record = IndustryWorkflowCatalog::forRecordType($definition['key'], $lockedItem->record_type);
            $unknownFields = array_diff(array_keys($details), array_keys($record['fields']));

            if ($unknownFields !== []) {
                throw ValidationException::withMessages([
                    'details' => 'فیلدهای خارج از تعریف گردش‌کار ارسال شده‌اند.',
                ]);
            }

            $mergedDetails = array_replace($lockedItem->details ?? [], $details);
            $allRules = IndustryWorkflowCatalog::createRules($definition['key'], $lockedItem->record_type);
            $detailRules = array_filter(
                $allRules,
                static fn (string $key): bool => $key === 'details' || str_starts_with($key, 'details.'),
                ARRAY_FILTER_USE_KEY,
            );
            $validated = Validator::make(['details' => $mergedDetails], $detailRules)->validate();
            $normalizedDetails = $this->normalizeDetails(
                $definition['key'],
                $lockedItem->record_type,
                $validated['details'] ?? [],
            );

            $updatedScheduledAt = array_key_exists('scheduled_at', $details)
                ? (trim((string) $details['scheduled_at']) === ''
                    ? null
                    : ($normalizedDetails['scheduled_at'] ?? null))
                : $lockedItem->scheduled_at?->format('Y-m-d H:i:s');
            $updatedScheduledAt = $updatedScheduledAt === null
                ? null
                : CarbonImmutable::parse((string) $updatedScheduledAt)->format('Y-m-d H:i:s');
            $currentScheduledAt = $lockedItem->scheduled_at?->format('Y-m-d H:i:s');
            $normalizedPayload = [
                'item_id' => (int) $lockedItem->getKey(),
                'branch_id' => (int) $lockedBranch->getKey(),
                'revision' => $expectedRevision,
                'details' => $normalizedDetails,
                'scheduled_at' => $updatedScheduledAt,
            ];
            $payloadHash = $this->payloadHash($normalizedPayload);
            $eventKey = 'update-'.hash('sha256', $idempotencyKey);
            $existing = IndustryWorkflowEvent::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $eventKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'کلید تکرار با اطلاعات متفاوت قابل استفاده نیست.',
                    ]);
                }

                return $lockedItem;
            }

            if ((int) $lockedItem->revision !== $expectedRevision) {
                throw ValidationException::withMessages([
                    'revision' => 'این پرونده توسط کاربر دیگری تغییر کرده است؛ فهرست را تازه‌سازی کنید.',
                ]);
            }

            $this->assertDetailsUpdateWindow(
                $tenant,
                $lockedWorkspace,
                $lockedBranch,
                $lockedItem,
                $normalizedDetails,
            );

            $currentDetails = $lockedItem->details ?? [];

            if (
                $normalizedDetails === $currentDetails
                && $updatedScheduledAt === $currentScheduledAt
            ) {
                throw ValidationException::withMessages([
                    'details' => 'هیچ تغییری برای ثبت وجود ندارد.',
                ]);
            }

            $this->assertScheduleAvailability(
                $tenant,
                $lockedWorkspace,
                $lockedBranch,
                $definition['key'],
                $lockedItem->record_type,
                $normalizedDetails,
                (int) $lockedItem->getKey(),
            );
            $this->assertLinkedRecordReferences(
                $tenant,
                $lockedWorkspace,
                $lockedBranch,
                $definition['key'],
                $lockedItem->record_type,
                $normalizedDetails,
                (int) $lockedItem->getKey(),
                true,
            );
            $this->assertDependentRecordsRemainValid(
                $tenant,
                $lockedWorkspace,
                $lockedBranch,
                $lockedItem,
                $normalizedDetails,
            );

            $changedFields = array_values(array_unique(array_merge(
                array_keys(array_diff_assoc($currentDetails, $normalizedDetails)),
                array_keys(array_diff_assoc($normalizedDetails, $currentDetails)),
            )));
            sort($changedFields);

            $lockedItem->forceFill([
                'details' => $normalizedDetails,
                'scheduled_at' => $updatedScheduledAt,
                'revision' => $expectedRevision + 1,
                'updated_by' => $actor->getKey(),
            ])->save();

            $this->appendEvent(
                $tenant,
                $lockedWorkspace,
                $lockedBranch,
                $lockedItem,
                $actor,
                'details_updated',
                $lockedItem->status,
                $lockedItem->status,
                $eventKey,
                $payloadHash,
                ['changed_fields' => $changedFields],
            );

            return $lockedItem->refresh();
        }, 3);
    }

    public function transition(
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
        User $actor,
        string $toStatus,
        int $expectedRevision,
        string $idempotencyKey,
        ?string $reason = null,
    ): IndustryWorkflowItem {
        return DB::transaction(function () use (
            $workspace,
            $branch,
            $item,
            $actor,
            $toStatus,
            $expectedRevision,
            $idempotencyKey,
            $reason,
        ): IndustryWorkflowItem {
            [$tenant, $lockedWorkspace, $lockedBranch, $profile, $role] = $this->context($workspace, $branch, $actor, true);
            $definition = IndustryWorkflowCatalog::forProfile($profile);

            if ($definition['key'] === 'medical_practice') {
                if (is_string($reason) && trim($reason) !== '') {
                    throw ValidationException::withMessages([
                        'reason' => 'یادداشت آزاد در گردش‌کار اداری مطب مجاز نیست.',
                    ]);
                }

                $reason = null;
            }

            $lockedItem = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->where('domain_key', $definition['key'])
                ->whereKey($item->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $transitionKey = 'transition-'.hash('sha256', $idempotencyKey);
            $payload = ['item_id' => (int) $lockedItem->getKey(), 'branch_id' => (int) $lockedBranch->getKey(), 'to_status' => $toStatus, 'revision' => $expectedRevision, 'reason' => $reason];
            $payloadHash = $this->payloadHash($payload);
            $existing = IndustryWorkflowEvent::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $transitionKey)
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'کلید تکرار با وضعیت یا توضیح متفاوت قابل استفاده نیست.',
                    ]);
                }

                return $lockedItem;
            }

            if ((int) $lockedItem->revision !== $expectedRevision) {
                throw ValidationException::withMessages([
                    'revision' => 'این پرونده توسط کاربر دیگری تغییر کرده است؛ فهرست را تازه‌سازی کنید.',
                ]);
            }

            $allowed = IndustryWorkflowCatalog::allowedTransitions(
                $definition['key'],
                $lockedItem->record_type,
                $lockedItem->status,
            );

            if (! in_array($toStatus, $allowed, true)) {
                throw ValidationException::withMessages([
                    'status' => 'تغییر وضعیت انتخاب‌شده در گردش‌کار این شغل مجاز نیست.',
                ]);
            }

            if ($definition['key'] === 'auto_service' && $lockedItem->record_type === 'labor_entry') {
                if (in_array($toStatus, ['approved', 'rejected'], true)) {
                    $this->permissions->assert($role, 'operations.manage', (int) $lockedWorkspace->getKey());
                }

                if (in_array($toStatus, ['submitted', 'approved'], true)) {
                    $this->assertAutoServiceLaborEntryReferences(
                        $tenant,
                        $lockedWorkspace,
                        $lockedBranch,
                        is_array($lockedItem->details) ? $lockedItem->details : [],
                        true,
                    );
                    $this->assertAutoServiceLaborEntryNoOverlap(
                        $tenant,
                        $lockedWorkspace,
                        $lockedBranch,
                        $lockedItem,
                    );
                }
            }

            $this->assertOccupationalTransition($lockedItem, $toStatus);
            $this->assertSportsAttendanceTransition($tenant, $lockedWorkspace, $lockedBranch, $lockedItem, $toStatus);
            $this->assertDeliveryTransition(
                $tenant,
                $lockedWorkspace,
                $lockedBranch,
                $lockedItem,
                $toStatus,
            );

            $fromStatus = $lockedItem->status;
            $lockedItem->forceFill([
                'status' => $toStatus,
                'revision' => $expectedRevision + 1,
                'updated_by' => $actor->getKey(),
            ])->save();

            $this->appendEvent(
                $tenant,
                $lockedWorkspace,
                $lockedBranch,
                $lockedItem,
                $actor,
                'transitioned',
                $fromStatus,
                $toStatus,
                $transitionKey,
                $payloadHash,
                ['reason' => $reason],
            );

            return $lockedItem->refresh();
        }, 3);
    }

    /**
     * @return array{0: Tenant, 1: Workspace, 2: Branch, 3: array<string, mixed>, 4: string, 5: bool}
     */
    private function context(Workspace $workspace, Branch $branch, User $actor, bool $forWrite): array
    {
        $tenant = $this->currentTenant->require();
        $workspaceQuery = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspace->getKey());

        if ($forWrite) {
            $workspaceQuery->lockForUpdate();
        }

        $lockedWorkspace = $workspaceQuery->firstOrFail();
        $lockedBranch = Branch::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('status', 'active')
            ->whereKey($branch->getKey())
            ->firstOrFail();

        if (! $lockedWorkspace->isBusiness() || $lockedWorkspace->isArchived()) {
            throw new AuthorizationException('گردش‌کار تخصصی فقط در فضای کاری تجاری فعال مجاز است.');
        }

        $profile = $this->profileAccess->profile($lockedWorkspace);
        $this->profileAccess->assertSupportsModule($lockedWorkspace, 'industry_workflows');
        $membership = $this->membership($tenant, $lockedWorkspace, $actor);
        $branchScope = $this->financialAuthorization->branchScope($lockedWorkspace, $tenant, $actor);

        if ($branchScope !== null && ! in_array((int) $lockedBranch->getKey(), $branchScope, true)) {
            throw new AuthorizationException('این شعبه در محدوده دسترسی شما نیست.');
        }

        $branchMembership = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('branch_id', $lockedBranch->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first(['role']);
        $isBranchViewer = $branchMembership?->role === 'viewer';
        $canManage = ! $isBranchViewer
            && $this->permissions->allows($membership->role, 'industry_workflows.manage', (int) $lockedWorkspace->getKey());

        if ($forWrite) {
            if (! $canManage) {
                throw new AuthorizationException('مجوز مدیریت گردش‌کار تخصصی در این شعبه را ندارید.');
            }

            $this->permissions->assert($membership->role, 'industry_workflows.manage', (int) $lockedWorkspace->getKey());
        } elseif ($canManage) {
            try {
                $this->permissions->assert($membership->role, 'industry_workflows.manage', (int) $lockedWorkspace->getKey());
            } catch (AuthorizationException) {
                $canManage = false;
            }
        }

        if (! $this->permissions->allows($membership->role, 'industry_workflows.view', (int) $lockedWorkspace->getKey())) {
            throw new AuthorizationException('مجوز مشاهده گردش‌کار تخصصی را ندارید.');
        }

        return [$tenant, $lockedWorkspace, $lockedBranch, $profile, (string) $membership->role, $canManage];
    }

    /**
     * Prevents double-booking of shared time-bound resources.
     *
     * Workspace writes lock the parent Workspace row in context(), so two
     * concurrent bookings in one Workspace cannot both pass this check.
     *
     * @param  array<string, mixed>  $details
     */
    private function assertScheduleAvailability(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        string $domain,
        string $recordType,
        array $details,
        ?int $excludeItemId = null,
    ): void {
        $resourceFields = match ([$domain, $recordType]) {
            ['sports_facility', 'facility_booking'] => ['facility_name', 'instructor_name'],
            ['medical_practice', 'appointment'] => ['practitioner'],
            ['beauty_clinic', 'appointment'] => ['room_name', 'specialist_name'],
            ['hair_salon', 'appointment'] => ['staff_name', 'staff_schedule_reference'],
            default => [],
        };

        $scheduledAt = $details['scheduled_at'] ?? null;
        $durationMinutes = (int) ($details['duration_minutes'] ?? 0);

        if ($resourceFields === [] || ! is_string($scheduledAt) || $durationMinutes < 1) {
            return;
        }

        $start = CarbonImmutable::parse($scheduledAt);
        $end = $start->addMinutes($durationMinutes);
        $record = IndustryWorkflowCatalog::forRecordType($domain, $recordType);
        $nonBlockingStatuses = [
            'cancelled',
            'completed',
            'no_show',
            'rejected',
            'withdrawn',
            'closed',
            'expired',
            'returned',
            'sold_out',
            'settled',
            'delivered',
        ];
        $blockingStatuses = array_values(array_diff(
            array_keys($record['statuses']),
            $nonBlockingStatuses,
        ));

        $candidates = IndustryWorkflowItem::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('domain_key', $domain)
            ->where('record_type', $recordType)
            ->whereIn('status', $blockingStatuses)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<', $end)
            ->where('scheduled_at', '>=', $start->subHours(24))
            ->when(
                $excludeItemId !== null,
                static fn ($query) => $query->where('id', '<>', $excludeItemId),
            )
            ->lockForUpdate()
            ->get();

        foreach ($candidates as $candidate) {
            $candidateDetails = $candidate->details ?? [];
            $sharesResource = false;

            foreach ($resourceFields as $field) {
                $requestedResource = trim((string) ($details[$field] ?? ''));
                $existingResource = trim((string) ($candidateDetails[$field] ?? ''));

                if (
                    $requestedResource !== ''
                    && $existingResource !== ''
                    && Str::lower($requestedResource) === Str::lower($existingResource)
                ) {
                    $sharesResource = true;

                    break;
                }
            }

            if (! $sharesResource || $candidate->scheduled_at === null) {
                continue;
            }

            $candidateStart = CarbonImmutable::instance($candidate->scheduled_at);
            $candidateDuration = max(1, (int) ($candidateDetails['duration_minutes'] ?? 60));
            $candidateEnd = $candidateStart->addMinutes($candidateDuration);

            if ($candidateStart->lt($end) && $start->lt($candidateEnd)) {
                throw ValidationException::withMessages([
                    'details.scheduled_at' => 'این منبع یا ارائه‌دهنده خدمت در بازه انتخاب‌شده رزرو دیگری دارد.',
                ]);
            }
        }
    }

    /**
     * Validates references between records that form one occupational workflow.
     *
     * @param  array<string, mixed>  $details
     */
    private function assertLinkedRecordReferences(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        string $domain,
        string $recordType,
        array $details,
        ?int $excludeItemId = null,
        bool $allowInactivePolicy = false,
    ): void {
        if ($domain === 'auto_service' && $recordType === 'labor_entry') {
            $this->assertAutoServiceLaborEntryReferences(
                $tenant,
                $workspace,
                $branch,
                $details,
                $excludeItemId !== null,
            );
        }

        if ($domain === 'insurance_agency' && $recordType === 'policy_record') {
            $policyReference = trim((string) ($details['policy_reference'] ?? ''));

            if ($policyReference !== '' && IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'insurance_agency')
                ->where('record_type', 'policy_record')
                ->where('details->policy_reference', $policyReference)
                ->when(
                    $excludeItemId !== null,
                    static fn ($query) => $query->where('id', '<>', $excludeItemId),
                )
                ->lockForUpdate()
                ->exists()) {
                throw ValidationException::withMessages([
                    'details.policy_reference' => 'شناسه بیمه‌نامه در این شعبه قبلاً ثبت شده است.',
                ]);
            }
        }

        if ($domain === 'insurance_agency' && $recordType === 'claim_case') {
            $claimReference = trim((string) ($details['claim_reference'] ?? ''));
            $duplicateClaim = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'insurance_agency')
                ->where('record_type', 'claim_case')
                ->where('details->claim_reference', $claimReference)
                ->when(
                    $excludeItemId !== null,
                    static fn ($query) => $query->where('id', '<>', $excludeItemId),
                )
                ->lockForUpdate()
                ->exists();

            if ($claimReference !== '' && $duplicateClaim) {
                throw ValidationException::withMessages([
                    'details.claim_reference' => 'شناسه پرونده خسارت در این شعبه قبلاً ثبت شده است.',
                ]);
            }

            $policyReference = trim((string) ($details['policy_reference'] ?? ''));
            $policy = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'insurance_agency')
                ->where('record_type', 'policy_record')
                ->where('details->policy_reference', $policyReference)
                ->lockForUpdate()
                ->first();

            if (! $policy) {
                throw ValidationException::withMessages([
                    'details.policy_reference' => 'پرونده خسارت باید به بیمه‌نامه ثبت‌شده در همین شعبه متصل باشد.',
                ]);
            }

            if (! $allowInactivePolicy && ! in_array($policy->status, ['active', 'renewed'], true)) {
                throw ValidationException::withMessages([
                    'details.policy_reference' => 'پرونده خسارت جدید فقط به بیمه‌نامه صادرشده و فعال متصل می‌شود.',
                ]);
            }

            $policyDetails = $policy->details ?? [];
            $reportedOn = CarbonImmutable::parse((string) ($details['reported_on'] ?? ''))->startOfDay();
            $effectiveDate = isset($policyDetails['effective_date'])
                ? CarbonImmutable::parse((string) $policyDetails['effective_date'])->startOfDay()
                : null;
            $expiresOn = isset($policyDetails['expires_on'])
                ? CarbonImmutable::parse((string) $policyDetails['expires_on'])->startOfDay()
                : null;

            if (
                ($effectiveDate !== null && $reportedOn->lt($effectiveDate))
                || ($expiresOn !== null && $reportedOn->gt($expiresOn))
            ) {
                throw ValidationException::withMessages([
                    'details.reported_on' => 'تاریخ گزارش خسارت خارج از بازه اعتبار بیمه‌نامه ثبت‌شده است.',
                ]);
            }
        }

        if ($domain === 'distribution' && $recordType === 'delivery_stop') {
            $runReference = trim((string) ($details['run_reference'] ?? ''));
            $run = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'distribution')
                ->where('record_type', 'delivery_run')
                ->where('reference', $runReference)
                ->lockForUpdate()
                ->first();

            if (! $run || ! in_array($run->status, ['draft', 'planned'], true)) {
                throw ValidationException::withMessages([
                    'details.run_reference' => 'توقف تحویل فقط پیش از اعزام و در سری ارسال همین شعبه ثبت می‌شود.',
                ]);
            }

            $sequence = (int) ($details['stop_sequence'] ?? 0);
            $stopCount = (int) ($run->details['stop_count'] ?? 0);

            if ($sequence < 1 || $sequence > $stopCount) {
                throw ValidationException::withMessages([
                    'details.stop_sequence' => 'ترتیب توقف باید در محدوده تعداد توقف‌های سری ارسال باشد.',
                ]);
            }

            $duplicateSequence = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'distribution')
                ->where('record_type', 'delivery_stop')
                ->where('details->run_reference', $runReference)
                ->where('details->stop_sequence', $sequence)
                ->when(
                    $excludeItemId !== null,
                    static fn ($query) => $query->where('id', '<>', $excludeItemId),
                )
                ->lockForUpdate()
                ->exists();

            if ($duplicateSequence) {
                throw ValidationException::withMessages([
                    'details.stop_sequence' => 'برای این ترتیب توقف در سری ارسال، پرونده دیگری ثبت شده است.',
                ]);
            }
        }
        if ($domain === 'sports_facility' && $recordType === 'attendance_entry') {
            $bookingReference = trim((string) ($details['booking_reference'] ?? ''));
            $memberReference = trim((string) ($details['member_reference'] ?? ''));
            $attendanceDate = CarbonImmutable::parse((string) ($details['attendance_date'] ?? ''))->startOfDay();

            $booking = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'sports_facility')
                ->where('record_type', 'facility_booking')
                ->lockForUpdate()
                ->get(['id', 'status', 'scheduled_at', 'details'])
                ->first(static fn (IndustryWorkflowItem $candidate): bool => Str::lower(trim((string) ($candidate->details['booking_reference'] ?? '')))
                    === Str::lower($bookingReference)
                );

            if (! $booking) {
                throw ValidationException::withMessages([
                    'details.booking_reference' => 'ثبت حضور باید به یک رزرو واقعی در همین شعبه متصل باشد.',
                ]);
            }

            if ($booking->status !== 'checked_in') {
                throw ValidationException::withMessages([
                    'details.booking_reference' => 'ثبت حضور فقط پس از ورود رزرو به وضعیت «حضور ثبت شد» و پیش از پایان جلسه مجاز است.',
                ]);
            }

            if (
                ! $booking->scheduled_at
                || CarbonImmutable::parse((string) $booking->scheduled_at)->toDateString()
                    !== $attendanceDate->toDateString()
            ) {
                throw ValidationException::withMessages([
                    'details.attendance_date' => 'تاریخ حضور باید با تاریخ رزرو ثبت‌شده در همان شعبه مطابقت داشته باشد.',
                ]);
            }

            $membershipReferenceExpression = match (DB::connection()->getDriverName()) {
                'mysql' => "LOWER(TRIM(JSON_UNQUOTE(JSON_EXTRACT(industry_workflow_items.details, '$.member_reference'))))",
                'sqlite' => "LOWER(TRIM(json_extract(industry_workflow_items.details, '$.member_reference')))",
                default => null,
            };

            $membershipQuery = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'sports_facility')
                ->where('record_type', 'membership')
                ->orderBy('id')
                ->lockForUpdate();

            if ($membershipReferenceExpression !== null) {
                $membershipQuery->whereRaw($membershipReferenceExpression.' = ?', [Str::lower($memberReference)]);
            }

            $matchingMemberships = $membershipQuery
                ->get(['id', 'status', 'details'])
                ->filter(static fn (IndustryWorkflowItem $candidate): bool => Str::lower(trim((string) ($candidate->details['member_reference'] ?? '')))
                    === Str::lower($memberReference)
                )
                ->values();

            $eligibleMemberships = $matchingMemberships
                ->filter(static fn (IndustryWorkflowItem $candidate): bool => in_array($candidate->status, ['active', 'expired'], true))
                ->values();

            if ($eligibleMemberships->isEmpty()) {
                throw ValidationException::withMessages([
                    'details.member_reference' => 'شناسه عضویت باید به عضویت معتبر ثبت‌شده در همین شعبه اشاره کند.',
                ]);
            }

            $dateMatchingMemberships = $eligibleMemberships
                ->filter(static function (IndustryWorkflowItem $candidate) use ($attendanceDate): bool {
                    $membershipDetails = is_array($candidate->details) ? $candidate->details : [];

                    if (! isset($membershipDetails['start_date'], $membershipDetails['end_date'])) {
                        return false;
                    }

                    try {
                        $startsOn = CarbonImmutable::parse((string) $membershipDetails['start_date'])->startOfDay();
                        $endsOn = CarbonImmutable::parse((string) $membershipDetails['end_date'])->startOfDay();
                    } catch (\Throwable) {
                        return false;
                    }

                    return ! $attendanceDate->lt($startsOn) && ! $attendanceDate->gt($endsOn);
                })
                ->values();

            if ($dateMatchingMemberships->isEmpty()) {
                throw ValidationException::withMessages([
                    'details.attendance_date' => 'تاریخ حضور خارج از بازه اعتبار عضویت ثبت‌شده است.',
                ]);
            }

            if ($dateMatchingMemberships->count() !== 1) {
                throw ValidationException::withMessages([
                    'details.member_reference' => 'برای این شناسه، چند عضویت معتبر هم‌زمان وجود دارد؛ ابتدا سوابق عضویت را اصلاح کنید.',
                ]);
            }

            $duplicateAttendance = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'sports_facility')
                ->where('record_type', 'attendance_entry')
                ->when(
                    $excludeItemId !== null,
                    static fn ($query) => $query->where('id', '<>', $excludeItemId),
                )
                ->lockForUpdate()
                ->get(['id', 'details'])
                ->contains(static function (IndustryWorkflowItem $existing) use (
                    $bookingReference,
                    $memberReference,
                ): bool {
                    return Str::lower(trim((string) ($existing->details['booking_reference'] ?? '')))
                            === Str::lower($bookingReference)
                        && Str::lower(trim((string) ($existing->details['member_reference'] ?? '')))
                            === Str::lower($memberReference);
                });

            if ($duplicateAttendance) {
                throw ValidationException::withMessages([
                    'details.member_reference' => 'برای این عضو و رزرو، ثبت حضور دیگری در همین شعبه وجود دارد.',
                ]);
            }
            $bookingCapacity = isset($booking->details['capacity'])
                ? (int) $booking->details['capacity']
                : null;
            if ($bookingCapacity !== null) {
                $existingAttendanceCount = IndustryWorkflowItem::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->getKey())
                    ->where('domain_key', 'sports_facility')
                    ->where('record_type', 'attendance_entry')
                    ->lockForUpdate()
                    ->get(['details'])
                    ->filter(static fn (IndustryWorkflowItem $entry): bool => Str::lower(trim((string) ($entry->details['booking_reference'] ?? '')))
                        === Str::lower($bookingReference)
                    )
                    ->count();

                if ($existingAttendanceCount >= $bookingCapacity) {
                    throw ValidationException::withMessages([
                        'details.booking_reference' => 'ظرفیت رزرو تکمیل شده است و ثبت حضور عضو دیگری مجاز نیست.',
                    ]);
                }
            }

        }

    }

    /**
     * Enforces occupational prerequisites before a service order advances.
     */
    private function assertOccupationalTransition(
        IndustryWorkflowItem $item,
        string $toStatus,
    ): void {
        $details = $item->details ?? [];
        $requiredByStatus = match ([$item->domain_key, $item->record_type, $toStatus]) {
            ['auto_service', 'service_order', 'estimate_pending'] => ['inspection_summary', 'estimate_reference'],
            ['auto_service', 'service_order', 'approved'] => ['estimate_reference', 'customer_approval_reference'],
            ['auto_service', 'service_order', 'in_service'] => ['technician', 'customer_approval_reference'],
            ['auto_service', 'service_order', 'quality_check'] => ['labor_summary', 'technician'],
            ['auto_service', 'service_order', 'ready'] => ['quality_check_reference'],
            ['auto_service', 'service_order', 'delivered'] => ['quality_check_reference', 'delivery_reference', 'delivered_on'],
            ['sports_facility', 'membership', 'active'] => ['member_reference'],
            ['sports_facility', 'facility_booking', 'confirmed'] => ['booking_reference'],
            ['sports_facility', 'facility_booking', 'checked_in'] => ['attendance_reference'],
            ['sports_facility', 'facility_booking', 'completed'] => ['attendance_reference'],
            ['medical_practice', 'appointment', 'confirmed'] => ['confirmation_reference'],
            ['medical_practice', 'appointment', 'checked_in'] => ['attendance_reference'],
            ['medical_practice', 'appointment', 'completed'] => ['attendance_reference'],
            ['beauty_clinic', 'appointment', 'in_service'] => ['consent_reference'],
            ['beauty_clinic', 'appointment', 'completed'] => ['consent_reference', 'service_completion_reference'],
            ['wood_mdf', 'production_job', 'measured'] => ['work_order_reference'],
            ['wood_mdf', 'production_job', 'planned'] => ['formula_reference', 'waste_percent'],
            ['wood_mdf', 'production_job', 'quoted'] => ['quotation_reference'],
            ['wood_mdf', 'production_job', 'approved'] => ['customer_approval_reference'],
            ['wood_mdf', 'production_job', 'in_production'] => ['material_issue_reference'],
            ['wood_mdf', 'production_job', 'assembled'] => ['assembly_notes', 'quality_check_reference'],
            ['wood_mdf', 'production_job', 'delivered'] => ['delivery_reference', 'delivery_date'],
            ['bakery_grains', 'production_batch', 'produced'] => ['actual_quantity', 'waste_quantity', 'production_lot', 'production_date'],
            ['bakery_grains', 'production_batch', 'released'] => ['quality_check_reference', 'production_lot', 'production_date'],
            ['bakery_grains', 'production_batch', 'sold'] => ['sale_reference'],
            ['recycling', 'material_lot', 'weighed'] => ['weigh_ticket_reference'],
            ['recycling', 'material_lot', 'graded'] => ['quality_grade'],
            ['recycling', 'material_lot', 'priced'] => ['agreed_rate'],
            ['recycling', 'material_lot', 'settled'] => ['settlement_reference', 'settled_on'],
            ['insurance_agency', 'policy_record', 'issued'] => ['policy_reference'],
            ['insurance_agency', 'policy_record', 'active'] => ['policy_reference', 'effective_date', 'expires_on'],
            ['insurance_agency', 'policy_record', 'renewed'] => ['policy_reference', 'effective_date', 'expires_on'],
            ['insurance_agency', 'claim_case', 'submitted_to_insurer'] => ['documentation_reference'],
            ['insurance_agency', 'claim_case', 'under_review'] => ['insurer_case_reference'],
            ['insurance_agency', 'claim_case', 'decision_recorded'] => ['insurer_decision_reference'],
            ['insurance_agency', 'claim_case', 'closed'] => ['insurer_decision_reference'],
            default => [],
        };

        $missing = array_values(array_filter(
            $requiredByStatus,
            static fn (string $field): bool => trim((string) ($details[$field] ?? '')) === '',
        ));

        if ($missing !== []) {
            throw ValidationException::withMessages([
                'details' => 'برای عبور پرونده از این مرحله، ابتدا مدارک و شواهد عملیاتی الزامی را ثبت کنید.',
            ]);
        }
    }

    /**
     * Prevents edits to identities and operational details once a related process has started.
     *
     * @param  array<string, mixed>  $details
     */
    private function assertDetailsUpdateWindow(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
        array $details,
    ): void {
        if ($item->domain_key === 'distribution' && $item->record_type === 'delivery_run') {
            if (! in_array($item->status, ['draft', 'planned'], true)) {
                throw ValidationException::withMessages([
                    'details' => 'جزئیات سری ارسال پس از اعزام قابل ویرایش نیست.',
                ]);
            }
        }

        if ($item->domain_key === 'distribution' && $item->record_type === 'delivery_stop') {
            if ($item->status !== 'pending') {
                throw ValidationException::withMessages([
                    'details' => 'توقف لغوشده یا تعیین‌تکلیف‌شده قابل ویرایش نیست.',
                ]);
            }

            $runReference = trim((string) ($item->details['run_reference'] ?? ''));
            $run = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'distribution')
                ->where('record_type', 'delivery_run')
                ->where('reference', $runReference)
                ->lockForUpdate()
                ->first();

            if (! $run || ! in_array($run->status, ['draft', 'planned'], true)) {
                throw ValidationException::withMessages([
                    'details' => 'جزئیات توقف فقط پیش از اعزام سری ارسال قابل ویرایش است.',
                ]);
            }
        }

        if ($item->domain_key === 'sports_facility' && $item->record_type === 'facility_booking') {
            $bookingReference = trim((string) (($item->details ?? [])['booking_reference'] ?? ''));
            $hasAttendance = $bookingReference !== '' && IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'sports_facility')
                ->where('record_type', 'attendance_entry')
                ->lockForUpdate()
                ->get(['details'])
                ->contains(static fn (IndustryWorkflowItem $attendance): bool => Str::lower(trim((string) ($attendance->details['booking_reference'] ?? '')))
                    === Str::lower($bookingReference)
                );

            if ($hasAttendance) {
                throw ValidationException::withMessages([
                    'details' => 'پس از ثبت حضور اعضا، جزئیات اصلی رزرو قابل ویرایش نیست.',
                ]);
            }
        }

        if (
            $item->domain_key === 'auto_service'
            && $item->record_type === 'labor_entry'
            && $item->status === 'submitted'
        ) {
            throw ValidationException::withMessages([
                'details' => 'زمان کار ارسال‌شده تا تعیین نتیجه تأیید قابل ویرایش نیست.',
            ]);
        }

        if (IndustryWorkflowCatalog::allowedTransitions($item->domain_key, $item->record_type, $item->status) === []) {
            throw ValidationException::withMessages([
                'details' => 'پرونده پس از رسیدن به وضعیت نهایی قابل ویرایش نیست.',
            ]);
        }

        if ($item->domain_key === 'sports_facility' && $item->record_type === 'membership') {
            $currentDetails = is_array($item->details) ? $item->details : [];
            $currentMemberReference = trim((string) ($currentDetails['member_reference'] ?? ''));
            $attendanceEntries = $currentMemberReference === ''
                ? collect()
                : IndustryWorkflowItem::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->getKey())
                    ->where('domain_key', 'sports_facility')
                    ->where('record_type', 'attendance_entry')
                    ->lockForUpdate()
                    ->get(['details'])
                    ->filter(static fn (IndustryWorkflowItem $attendance): bool => Str::lower(trim((string) ($attendance->details['member_reference'] ?? '')))
                        === Str::lower($currentMemberReference)
                    )
                    ->values();

            if (! $attendanceEntries->isEmpty()) {
                $nextMemberReference = trim((string) ($details['member_reference'] ?? ''));
                if ($nextMemberReference !== $currentMemberReference) {
                    throw ValidationException::withMessages([
                        'details.member_reference' => 'شناسه عضویت پس از ثبت حضور مرتبط قابل تعویض نیست.',
                    ]);
                }

                $startDate = isset($details['start_date'])
                    ? CarbonImmutable::parse((string) $details['start_date'])->toDateString()
                    : (isset($currentDetails['start_date'])
                        ? CarbonImmutable::parse((string) $currentDetails['start_date'])->toDateString()
                        : null);
                $endDate = isset($details['end_date'])
                    ? CarbonImmutable::parse((string) $details['end_date'])->toDateString()
                    : (isset($currentDetails['end_date'])
                        ? CarbonImmutable::parse((string) $currentDetails['end_date'])->toDateString()
                        : null);

                foreach ($attendanceEntries as $attendanceEntry) {
                    $attendanceDate = isset($attendanceEntry->details['attendance_date'])
                        ? CarbonImmutable::parse((string) $attendanceEntry->details['attendance_date'])->toDateString()
                        : null;

                    if (
                        $attendanceDate === null
                        || $startDate === null
                        || $endDate === null
                        || $attendanceDate < $startDate
                        || $attendanceDate > $endDate
                    ) {
                        throw ValidationException::withMessages([
                            'details' => 'بازه اعتبار عضویت پس از ثبت حضور نباید طوری تغییر کند که سوابق حضور خارج از اعتبار قرار گیرند.',
                        ]);
                    }
                }
            }
        }

        if ($item->domain_key === 'insurance_agency' && $item->record_type === 'claim_case') {
            $current = $item->details ?? [];

            foreach (['claim_reference', 'policy_reference'] as $field) {
                if (
                    array_key_exists($field, $details)
                    && ($details[$field] ?? null) !== ($current[$field] ?? null)
                ) {
                    throw ValidationException::withMessages([
                        'details.'.$field => 'شناسه پرونده و مرجع بیمه‌نامه پس از ایجاد پرونده خسارت قابل تعویض نیست.',
                    ]);
                }
            }
        }

        if ($item->domain_key === 'insurance_agency' && $item->record_type === 'policy_record') {
            $protectedFields = ['policy_reference', 'effective_date', 'expires_on'];
            $current = $item->details ?? [];
            $changesProtectedIdentity = false;

            foreach ($protectedFields as $field) {
                if (
                    array_key_exists($field, $details)
                    && ($details[$field] ?? null) !== ($current[$field] ?? null)
                ) {
                    $changesProtectedIdentity = true;

                    break;
                }
            }

            if ($changesProtectedIdentity) {
                $hasClaims = IndustryWorkflowItem::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->getKey())
                    ->where('domain_key', 'insurance_agency')
                    ->where('record_type', 'claim_case')
                    ->where('details->policy_reference', (string) ($current['policy_reference'] ?? ''))
                    ->exists();

                if ($hasClaims) {
                    throw ValidationException::withMessages([
                        'details' => 'شناسه و بازه اعتبار بیمه‌نامه پس از ثبت پرونده خسارت وابسته قابل تغییر نیست.',
                    ]);
                }
            }
        }
    }

    /**
     * Prevents edits from invalidating child references or date constraints.
     *
     * @param  array<string, mixed>  $details
     */
    private function assertDependentRecordsRemainValid(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
        array $details,
    ): void {
        if ($item->domain_key === 'distribution' && $item->record_type === 'delivery_run') {
            $stopCount = (int) ($details['stop_count'] ?? 0);
            $existingStops = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'distribution')
                ->where('record_type', 'delivery_stop')
                ->where('details->run_reference', $item->reference)
                ->get(['id', 'details']);
            $existingStopCount = $existingStops->count();
            $highestSequence = (int) $existingStops->max(
                static fn (IndustryWorkflowItem $stop): int => (int) ($stop->details['stop_sequence'] ?? 0),
            );

            if ($stopCount < $existingStopCount || $stopCount < $highestSequence) {
                throw ValidationException::withMessages([
                    'details.stop_count' => 'تعداد توقف‌های سری ارسال نمی‌تواند کمتر از تعداد یا ترتیب توقف‌های ثبت‌شده باشد.',
                ]);
            }
        }

        if ($item->domain_key === 'insurance_agency' && $item->record_type === 'claim_case') {
            $policyReference = trim((string) ($details['policy_reference'] ?? ''));
            $policy = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'insurance_agency')
                ->where('record_type', 'policy_record')
                ->where('details->policy_reference', $policyReference)
                ->lockForUpdate()
                ->first();

            if (! $policy) {
                throw ValidationException::withMessages([
                    'details.policy_reference' => 'پرونده خسارت باید به بیمه‌نامه ثبت‌شده در همین شعبه متصل باشد.',
                ]);
            }

            $policyDetails = $policy->details ?? [];
            $reportedOn = CarbonImmutable::parse((string) ($details['reported_on'] ?? ''))->startOfDay();
            $effectiveDate = CarbonImmutable::parse((string) ($policyDetails['effective_date'] ?? ''))->startOfDay();
            $expiresOn = CarbonImmutable::parse((string) ($policyDetails['expires_on'] ?? ''))->startOfDay();

            if ($reportedOn->lt($effectiveDate) || $reportedOn->gt($expiresOn)) {
                throw ValidationException::withMessages([
                    'details.reported_on' => 'تاریخ گزارش خسارت خارج از بازه اعتبار بیمه‌نامه ثبت‌شده است.',
                ]);
            }
        }
    }

    /**
     * Keeps delivery-run state and delivery-stop child records consistent.
     */
    private function assertDeliveryTransition(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
        string $toStatus,
    ): void {
        if ($item->domain_key !== 'distribution') {
            return;
        }

        if ($item->record_type === 'delivery_stop') {
            $runReference = trim((string) ($item->details['run_reference'] ?? ''));
            $run = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'distribution')
                ->where('record_type', 'delivery_run')
                ->where('reference', $runReference)
                ->lockForUpdate()
                ->first();

            if (
                $run
                && $toStatus === 'cancelled'
                && in_array($run->status, ['draft', 'planned'], true)
            ) {
                return;
            }

            if (! $run || ! in_array($run->status, ['dispatched', 'in_transit', 'partially_delivered'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'تغییر وضعیت توقف فقط پس از اعزام و تا پیش از بسته‌شدن سری ارسال مجاز است؛ لغو توقف فقط پیش از اعزام انجام می‌شود.',
                ]);
            }

            return;
        }

        if ($item->record_type !== 'delivery_run') {
            return;
        }

        $expectedStopCount = (int) ($item->details['stop_count'] ?? 0);
        $stops = IndustryWorkflowItem::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('domain_key', 'distribution')
            ->where('record_type', 'delivery_stop')
            ->where('details->run_reference', $item->reference)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($toStatus === 'dispatched') {
            $sequences = $stops
                ->map(static fn (IndustryWorkflowItem $stop): int => (int) ($stop->details['stop_sequence'] ?? 0))
                ->sort()
                ->values()
                ->all();
            $allStopsReady = $stops->every(
                static fn (IndustryWorkflowItem $stop): bool => in_array($stop->status, ['pending', 'cancelled'], true),
            );
            $hasDispatchableStop = $stops->contains(
                static fn (IndustryWorkflowItem $stop): bool => $stop->status === 'pending',
            );

            if (
                count($sequences) !== $expectedStopCount
                || $sequences !== range(1, $expectedStopCount)
                || ! $allStopsReady
                || ! $hasDispatchableStop
            ) {
                throw ValidationException::withMessages([
                    'status' => 'برای اعزام باید همه توقف‌ها با ترتیب پیوسته ثبت شده، در وضعیت انتظار یا لغوشده باشند و دست‌کم یک توقف فعال باقی مانده باشد.',
                ]);
            }

            return;
        }

        if ($toStatus === 'cancelled') {
            $allStopsCancelled = $stops->every(
                static fn (IndustryWorkflowItem $stop): bool => $stop->status === 'cancelled',
            );

            if (! $stops->isEmpty() && ! $allStopsCancelled) {
                throw ValidationException::withMessages([
                    'status' => 'برای لغو سری ارسال، ابتدا همه توقف‌های ثبت‌شده را لغو کنید.',
                ]);
            }

            return;
        }

        if (in_array($toStatus, ['delivered', 'returned'], true)) {
            $allStopsClosed = $stops->every(
                static fn (IndustryWorkflowItem $stop): bool => in_array($stop->status, ['delivered', 'returned', 'cancelled'], true),
            );

            if (count($stops) !== $expectedStopCount || ! $allStopsClosed) {
                throw ValidationException::withMessages([
                    'status' => 'بستن سری ارسال منوط به تعیین تکلیف همه توقف‌ها و ثبت تحویل یا مرجوعی هر توقف است.',
                ]);
            }
        }
    }

    private function assertAutoServiceLaborEntryReferences(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        array $details,
        bool $allowInactiveReferences,
    ): void {
        $serviceOrderReference = Str::upper(trim((string) ($details['service_order_reference'] ?? '')));
        $serviceOrder = IndustryWorkflowItem::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('domain_key', 'auto_service')
            ->where('record_type', 'service_order')
            ->whereRaw('UPPER(reference) = ?', [$serviceOrderReference])
            ->lockForUpdate()
            ->first(['id', 'reference', 'status']);

        $allowedStatuses = $allowInactiveReferences
            ? ['in_service', 'quality_check', 'ready', 'delivered']
            : ['in_service', 'quality_check'];

        if (! $serviceOrder || ! in_array($serviceOrder->status, $allowedStatuses, true)) {
            throw ValidationException::withMessages([
                'details.service_order_reference' => 'ثبت زمان کار باید به سفارش سرویس فعال همین شعبه متصل باشد.',
            ]);
        }

        $technician = trim((string) ($details['technician'] ?? ''));
        if ($technician === '') {
            throw ValidationException::withMessages([
                'details.technician' => 'تعیین تکنسین برای ثبت زمان کار الزامی است.',
            ]);
        }

        try {
            $startedAt = CarbonImmutable::parse((string) ($details['started_at'] ?? ''));
            $endedAt = CarbonImmutable::parse((string) ($details['ended_at'] ?? ''));
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'details.started_at' => 'زمان شروع و پایان کار باید معتبر باشد.',
                'details.ended_at' => 'زمان شروع و پایان کار باید معتبر باشد.',
            ]);
        }

        $elapsedSeconds = $endedAt->getTimestamp() - $startedAt->getTimestamp();
        $breakMinutes = (int) ($details['break_minutes'] ?? 0);

        if (
            $elapsedSeconds < 60
            || $elapsedSeconds > 86400
            || ($elapsedSeconds % 60) !== 0
            || $endedAt->greaterThan(now())
            || $breakMinutes < 0
            || ($breakMinutes * 60) >= $elapsedSeconds
        ) {
            throw ValidationException::withMessages([
                'details.ended_at' => 'بازه ثبت‌شده باید مثبت، حداکثر ۲۴ ساعت، پایان‌یافته و با دقت یک دقیقه باشد؛ وقفه نیز باید از مدت کار کمتر باشد.',
                'details.break_minutes' => 'مدت وقفه باید نامنفی و کمتر از بازه ثبت‌شده باشد.',
            ]);
        }
    }


    private function assertAutoServiceLaborEntryNoOverlap(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
    ): void {
        $details = is_array($item->details) ? $item->details : [];
        $technician = Str::lower(trim((string) ($details['technician'] ?? '')));
        $startedAt = CarbonImmutable::parse((string) ($details['started_at'] ?? ''));
        $endedAt = CarbonImmutable::parse((string) ($details['ended_at'] ?? ''));

        $existingEntries = IndustryWorkflowItem::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('domain_key', 'auto_service')
            ->where('record_type', 'labor_entry')
            ->whereIn('status', ['submitted', 'approved'])
            ->where('id', '<>', $item->getKey())
            ->lockForUpdate()
            ->get(['id', 'details']);

        foreach ($existingEntries as $existing) {
            $existingDetails = is_array($existing->details) ? $existing->details : [];
            if (Str::lower(trim((string) ($existingDetails['technician'] ?? ''))) !== $technician) {
                continue;
            }

            try {
                $existingStart = CarbonImmutable::parse((string) ($existingDetails['started_at'] ?? ''));
                $existingEnd = CarbonImmutable::parse((string) ($existingDetails['ended_at'] ?? ''));
            } catch (\Throwable) {
                continue;
            }

            if ($startedAt->lt($existingEnd) && $existingStart->lt($endedAt)) {
                throw ValidationException::withMessages([
                    'details.started_at' => 'زمان ثبت‌شده با کار تأییدشده یا در انتظار تأیید همین تکنسین هم‌پوشانی دارد.',
                ]);
            }
        }
    }


    private function assertSportsAttendanceTransition(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
        string $toStatus,
    ): void {
        if (
            $item->domain_key !== 'sports_facility'
            || $item->record_type !== 'facility_booking'
            || $toStatus !== 'completed'
        ) {
            return;
        }

        $details = is_array($item->details) ? $item->details : [];
        $bookingReference = trim((string) ($details['booking_reference'] ?? ''));
        $bookingDate = isset($details['scheduled_at'])
            ? CarbonImmutable::parse((string) $details['scheduled_at'])->toDateString()
            : null;
        $entries = IndustryWorkflowItem::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('domain_key', 'sports_facility')
            ->where('record_type', 'attendance_entry')
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['status', 'details'])
            ->filter(static fn (IndustryWorkflowItem $entry): bool => Str::lower(trim((string) ($entry->details['booking_reference'] ?? '')))
                === Str::lower($bookingReference)
            )
            ->values();

        if ($entries->isEmpty()) {
            throw ValidationException::withMessages([
                'status' => 'پیش از پایان رزرو، حداقل یک رکورد حضور واقعی برای اعضای همین جلسه لازم است.',
            ]);
        }

        $capacity = isset($details['capacity']) ? (int) $details['capacity'] : null;
        if ($capacity !== null && $entries->count() > $capacity) {
            throw ValidationException::withMessages([
                'status' => 'تعداد رکوردهای حضور از ظرفیت رزرو بیشتر است؛ ابتدا مغایرت ظرفیت را رفع کنید.',
            ]);
        }

        // Restrict the locked membership snapshot to the references actually
        // present in this booking; do not load unrelated branch memberships.
        $memberReferences = $entries
            ->map(static fn (IndustryWorkflowItem $entry): string => Str::lower(trim((string) (($entry->details ?? [])['member_reference'] ?? ''))))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $membershipsByReference = [];

        if ($memberReferences !== []) {
            $membershipReferenceExpression = match (DB::connection()->getDriverName()) {
                'mysql' => "LOWER(TRIM(JSON_UNQUOTE(JSON_EXTRACT(industry_workflow_items.details, '$.member_reference'))))",
                'sqlite' => "LOWER(TRIM(json_extract(industry_workflow_items.details, '$.member_reference')))",
                default => null,
            };

            $membershipQuery = IndustryWorkflowItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('domain_key', 'sports_facility')
                ->where('record_type', 'membership')
                ->orderBy('id')
                ->lockForUpdate();

            if ($membershipReferenceExpression !== null) {
                $membershipQuery->whereIn(DB::raw($membershipReferenceExpression), $memberReferences);
            }

            foreach ($membershipQuery->get(['status', 'details']) as $membershipRow) {
                $reference = Str::lower(trim((string) ($membershipRow->details['member_reference'] ?? '')));

                if ($reference !== '') {
                    $membershipsByReference[$reference][] = $membershipRow;
                }
            }
        }

        foreach ($entries as $entry) {
            $entryDetails = is_array($entry->details) ? $entry->details : [];
            $memberReference = trim((string) ($entryDetails['member_reference'] ?? ''));
            $attendanceDate = isset($entryDetails['attendance_date'])
                ? CarbonImmutable::parse((string) $entryDetails['attendance_date'])->toDateString()
                : null;
            $membershipReference = Str::lower(trim($memberReference));

            $dateMatchingMemberships = collect($membershipsByReference[$membershipReference] ?? [])
                ->filter(static function (IndustryWorkflowItem $membership) use ($attendanceDate): bool {
                    if (
                        ! in_array($membership->status, ['active', 'expired'], true)
                        || $attendanceDate === null
                    ) {
                        return false;
                    }

                    $membershipDetails = is_array($membership->details) ? $membership->details : [];

                    if (! isset($membershipDetails['start_date'], $membershipDetails['end_date'])) {
                        return false;
                    }

                    try {
                        $membershipStart = CarbonImmutable::parse((string) $membershipDetails['start_date'])->toDateString();
                        $membershipEnd = CarbonImmutable::parse((string) $membershipDetails['end_date'])->toDateString();
                    } catch (\Throwable) {
                        return false;
                    }

                    return $attendanceDate >= $membershipStart && $attendanceDate <= $membershipEnd;
                })
                ->values();

            if (
                $entry->status !== 'recorded'
                || $attendanceDate === null
                || $attendanceDate !== $bookingDate
                || $dateMatchingMemberships->count() !== 1
            ) {
                throw ValidationException::withMessages([
                    'status' => 'یکی از رکوردهای حضور با عضویت فعال یا تاریخ رزرو تطبیق ندارد؛ ابتدا اطلاعات را اصلاح کنید.',
                ]);
            }
        }
    }


    private function membership(Tenant $tenant, Workspace $workspace, User $actor): object
    {
        $tenantMembership = DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists()
            && DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->exists();
        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first(['role']);

        if (! $tenantMembership || ! $membership) {
            throw new AuthorizationException('عضویت فعال در این فضای کاری لازم است.');
        }

        return $membership;
    }

    /** @param array<string, mixed> $details */
    private function normalizeDetails(string $domain, string $recordType, array $details): array
    {
        try {
            return IndustryWorkflowCatalog::normalizeDetails($domain, $recordType, $details);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'details' => 'فیلدهای خارج از تعریف گردش‌کار ارسال شده‌اند.',
            ]);
        }
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @throws JsonException
     */
    private function payloadHash(array $payload): string
    {
        return hash('sha256', json_encode(
            $this->canonicalizePayload($payload),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        ));
    }

    /**
     * Canonicalizes associative payload keys so MySQL JSON key ordering cannot
     * make an identical idempotent request appear to have a different payload.
     *
     * @param array<mixed> $value
     * @return array<mixed>
     */
    private function canonicalizePayload(array $value): array
    {
        foreach ($value as $key => $nested) {
            if (is_array($nested)) {
                $value[$key] = $this->canonicalizePayload($nested);
            }
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function appendEvent(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
        User $actor,
        string $eventType,
        ?string $fromStatus,
        string $toStatus,
        string $idempotencyKey,
        string $payloadHash,
        array $payload = [],
    ): IndustryWorkflowEvent {
        return IndustryWorkflowEvent::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'item_id' => $item->getKey(),
            'revision' => $item->revision,
            'event_type' => $eventType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'actor_id' => $actor->getKey(),
            'idempotency_key' => $idempotencyKey,
            'payload_hash' => $payloadHash,
            'payload' => $payload,
        ]);
    }
}
