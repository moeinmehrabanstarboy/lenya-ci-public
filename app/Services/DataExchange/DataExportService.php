<?php

namespace App\Services\DataExchange;

use App\Jobs\CreateDataExportJob;
use App\Models\AuditEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\ManageWorkspaceExchangeRates;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

final class DataExportService
{
    private const RECOVERY_ERROR_MESSAGES = [
        'پردازش قبلی متوقف شد؛ سیستم اجرای مجدد را در صف قرار داد.',
        'Job خروجی در صف شروع نشد؛ سیستم ارسال مجدد آن را در صف قرار داد.',
    ];

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspacePermission $permissions,
        private readonly ExportAdapterRegistry $adapters,
        private readonly SpreadsheetWriter $writer,
    ) {}

    private function context(int $workspaceId, User $actor, string $permission = 'operations.view'): array
    {
        $tenant = $this->currentTenant->require();
        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId)
            ->firstOrFail();

        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);

        $tenantMember = DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists()
            && DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->exists();

        $membership = $tenantMember
            ? DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->first()
            : null;

        if (! $membership) {
            throw new AuthorizationException('عضویت فعال در این فضای کاری لازم است.');
        }

        $role = (string) $membership->role;
        $this->permissions->assert($role, $permission, (int) $workspace->getKey());

        $allWorkspaceAccess = in_array($role, ['owner', 'admin', 'manager'], true);
        $branchMemberships = DB::table('branch_memberships as memberships')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'memberships.branch_id')
                    ->on('branches.tenant_id', '=', 'memberships.tenant_id')
                    ->on('branches.workspace_id', '=', 'memberships.workspace_id');
            })
            ->where('memberships.tenant_id', $tenant->getKey())
            ->where('memberships.workspace_id', $workspace->getKey())
            ->where('memberships.user_id', $actor->getKey())
            ->where('memberships.status', 'active')
            ->where('branches.status', 'active')
            ->get(['memberships.branch_id', 'memberships.role', 'branches.organization_id']);

        $organizationIds = $branchMemberships
            ->where('role', 'organization_manager')
            ->pluck('organization_id')
            ->filter()
            ->unique()
            ->values();

        if ($allWorkspaceAccess || ($branchMemberships->isEmpty() && $this->permissions->allows($role, 'operations.view', (int) $workspace->getKey()))) {
            $allowedBranchIds = null;
        } else {
            $allowedBranchIds = $branchMemberships->pluck('branch_id')->map(static fn ($id): int => (int) $id);
            if ($organizationIds->isNotEmpty()) {
                $organizationBranchIds = DB::table('branches')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->whereIn('organization_id', $organizationIds)
                    ->where('status', 'active')
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id);
                $allowedBranchIds = $allowedBranchIds->merge($organizationBranchIds);
            }

            $allowedBranchIds = $allowedBranchIds->unique()->values()->all();
        }

        return [$tenant, $workspace, $role, $allowedBranchIds];
    }

    private function assertBundlePermissions(string $role, int $workspaceId): void
    {
        $this->permissions->assert($role, 'finance.view', $workspaceId);

        foreach ($this->adapters->all() as $adapter) {
            $this->permissions->assert($role, $adapter->permission(), $workspaceId);
        }
    }

    private function assertResourceScope(string $resourceKey, ?array $allowedBranchIds): void
    {
        if ($allowedBranchIds !== null && in_array($resourceKey, ['parties', 'products', 'loyalty_members', 'loyalty_points_ledger', 'financial_categories', 'financial_exchange_rates', 'financial_accounting_periods', 'workspace_bundle'], true)) {
            throw new AuthorizationException(
                'خروجی این منبع شامل داده‌های سطح کل فضای کاری است و برای اعضای محدود به شعبه در دسترس نیست.'
            );
        }
    }

    private function audit(int $tenantId, int $workspaceId, ?int $actorId, string $event, int $exportId, array $metadata = []): void
    {
        AuditEvent::query()->create([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'actor_user_id' => $actorId,
            'event_key' => $event,
            'subject_type' => 'data_export',
            'subject_id' => $exportId,
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
    }

    public function resourceCatalog(): array
    {
        return $this->adapters->catalog();
    }

    public function dashboard(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace, $role, $allowedBranchIds] = $this->context($workspaceId, $actor);
        $financeAllowed = $this->permissions->allows($role, 'finance.view', (int) $workspace->getKey());
        $exportResources = array_filter(
            $this->adapters->catalog(),
            function (array $resource, string $key) use ($role, $allowedBranchIds, $workspace): bool {
                if ($key === 'workspace_bundle') {
                    if ($allowedBranchIds !== null || ! $this->permissions->allows($role, 'finance.view', (int) $workspace->getKey())) {
                        return false;
                    }

                    foreach ($this->adapters->all() as $adapter) {
                        if (! $this->permissions->allows($role, $adapter->permission(), (int) $workspace->getKey())) {
                            return false;
                        }
                    }

                    return true;
                }

                if (! $this->permissions->allows($role, $resource['permission'], (int) $workspace->getKey())) {
                    return false;
                }

                return $allowedBranchIds === null
                    || ! in_array($key, [
                        'parties',
                        'products',
                        'loyalty_members',
                        'loyalty_points_ledger',
                        'financial_categories',
                        'financial_exchange_rates',
                        'financial_accounting_periods',
                    ], true);
            },
            ARRAY_FILTER_USE_BOTH,
        );

        $branches = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->when($allowedBranchIds !== null, fn ($query) => $query->whereIn('id', $allowedBranchIds))
            ->orderBy('name')
            ->get(['id', 'name']);

        $exportsQuery = DB::table('data_exports')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey());

        if (! $financeAllowed) {
            $exportsQuery->whereNotIn('resource_key', [
                'sales',
                'purchases',
                'ledger',
                'financial_payables',
                'financial_receivables',
                'price_lists',
                'financial_categories',
                'cost_centers',
                'financial_budgets',
                'financial_exchange_rates',
                'financial_bank_transactions',
                'financial_bank_reconciliation_runs',
                'fixed_assets',
                'financial_balance_items',
                'financial_accounts',
                'financial_accounting_periods',
                'workspace_bundle',
            ]);
        }

        if ($allowedBranchIds !== null) {
            $exportsQuery->whereNotIn('resource_key', [
                'parties',
                'products',
                'loyalty_members',
                'loyalty_points_ledger',
                'financial_categories',
                'financial_exchange_rates',
                'financial_accounting_periods',
                'workspace_bundle',
            ]);
        }

        $importsQuery = DB::table('data_imports')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey());

        if ($allowedBranchIds !== null) {
            $importsQuery->whereRaw('1 = 0');
        }

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'resources' => $allowedBranchIds === null
                ? app(ImportAdapterRegistry::class)->catalog()
                : [],
            'exportResources' => $exportResources,
            'branches' => $branches,
            'imports' => $importsQuery
                ->orderByDesc('id')
                ->paginate(15, ['*'], 'imports_page')
                ->withQueryString(),
            'exports' => $exportsQuery
                ->orderByDesc('id')
                ->paginate(15, [
                    'id', 'resource_key', 'format', 'status', 'rows_exported',
                    'created_at', 'completed_at', 'download_expires_at', 'error_message',
                ], 'exports_page')
                ->withQueryString(),
        ];
    }

    public function create(
        int $workspaceId,
        User $actor,
        string $resourceKey,
        string $format,
        array $filters,
        array $columns,
        string $idempotencyKey,
    ): int {
        if (! in_array($format, ['csv', 'xlsx'], true)) {
            throw ValidationException::withMessages(['format' => 'فرمت خروجی باید CSV یا XLSX باشد.']);
        }

        if ($resourceKey === 'workspace_bundle' && $format !== 'xlsx') {
            throw ValidationException::withMessages(['format' => 'گزارش چندشیتی فقط با قالب XLSX ساخته می‌شود.']);
        }

        if (! preg_match('/^[A-Za-z0-9._:-]{16,120}$/', $idempotencyKey)) {
            throw ValidationException::withMessages(['idempotency_key' => 'کلید تکرارنشدن عملیات معتبر نیست.']);
        }

        $adapter = $resourceKey === 'workspace_bundle' ? null : $this->adapters->get($resourceKey);
        $permission = $adapter?->permission() ?? 'finance.view';
        [$tenant, $workspace, $role, $allowedBranchIds] = $this->context($workspaceId, $actor, $permission);
        $this->assertResourceScope($resourceKey, $allowedBranchIds);
        if ($resourceKey === 'workspace_bundle') {
            $this->assertBundlePermissions($role, (int) $workspace->getKey());
        }

        $resourceFilterKeys = match ($resourceKey) {
            'financial_categories' => ['type', 'is_active'],
            'cost_centers' => ['is_active'],
            'financial_budgets' => ['is_active', 'currency', 'category_name'],
            'financial_exchange_rates' => ['base_currency', 'quote_currency', 'source'],
            'financial_cheques' => ['direction', 'currency'],
            'financial_bank_transactions' => ['currency'],
            'financial_bank_reconciliation_runs' => ['currency'],
            'fixed_assets' => ['currency'],
            'financial_balance_items' => ['kind', 'currency'],
            'financial_accounts' => ['currency'],
            default => [],
        };
        $resourceFilters = [];
        foreach ($resourceFilterKeys as $filterKey) {
            $resourceFilters[$filterKey] = $filters[$filterKey] ?? null;
        }

        $filters = array_filter([
            'from' => $filters['from'] ?? null,
            'to' => $filters['to'] ?? null,
            'status' => $filters['status'] ?? null,
            'branch_id' => $filters['branch_id'] ?? null,
            'search' => $filters['search'] ?? null,
            ...$resourceFilters,
        ], static fn ($value): bool => $value !== null && $value !== '');

        if (isset($filters['type']) && ! in_array($filters['type'], ['income', 'expense'], true)) {
            throw ValidationException::withMessages(['type' => 'نوع دسته مالی معتبر نیست.']);
        }

        if (isset($filters['direction']) && ! in_array($filters['direction'], ['incoming', 'outgoing'], true)) {
            throw ValidationException::withMessages(['direction' => 'جهت چک معتبر نیست.']);
        }
        if ($resourceKey === 'financial_bank_transactions'
            && isset($filters['status'])
            && ! in_array($filters['status'], ['unmatched', 'matched', 'ignored'], true)) {
            throw ValidationException::withMessages(['status' => 'وضعیت تطبیق تراکنش بانکی معتبر نیست.']);
        }
        if ($resourceKey === 'financial_bank_reconciliation_runs'
            && isset($filters['status'])
            && ! in_array($filters['status'], ['closed_balanced', 'closed_with_discrepancy'], true)) {
            throw ValidationException::withMessages(['status' => 'نتیجه بستن دوره بانکی معتبر نیست.']);
        }
        if ($resourceKey === 'fixed_assets'
            && isset($filters['status'])
            && ! in_array($filters['status'], ['active', 'idle', 'maintenance', 'disposed'], true)) {
            throw ValidationException::withMessages(['status' => 'وضعیت دارایی ثابت معتبر نیست.']);
        }
        if ($resourceKey === 'financial_balance_items'
            && isset($filters['kind'])
            && ! in_array($filters['kind'], ['asset', 'liability'], true)) {
            throw ValidationException::withMessages(['kind' => 'نوع مانده افتتاحیه معتبر نیست.']);
        }
        if ($resourceKey === 'financial_accounts'
            && isset($filters['status'])
            && ! in_array($filters['status'], ['active', 'inactive'], true)) {
            throw ValidationException::withMessages(['status' => 'وضعیت حساب مالی معتبر نیست.']);
        }

        if (array_key_exists('is_active', $filters)) {
            $isActive = filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isActive === null) {
                throw ValidationException::withMessages(['is_active' => 'فیلتر وضعیت فعال بودن معتبر نیست.']);
            }
            $filters['is_active'] = $isActive;
        }

        if (isset($filters['currency'])) {
            $currency = strtoupper(trim((string) $filters['currency']));
            if (preg_match('/^[A-Z]{3}$/D', $currency) !== 1) {
                throw ValidationException::withMessages(['currency' => 'کد ارز باید سه حرفی باشد.']);
            }
            $filters['currency'] = $currency;
        }

        foreach (['base_currency', 'quote_currency'] as $currencyFilter) {
            if (isset($filters[$currencyFilter])) {
                $currencyValue = strtoupper(trim((string) $filters[$currencyFilter]));
                if (preg_match('/^[A-Z]{3}$/D', $currencyValue) !== 1) {
                    throw ValidationException::withMessages([$currencyFilter => 'کد ارز باید سه حرفی باشد.']);
                }
                $filters[$currencyFilter] = $currencyValue;
            }
        }

        if (isset($filters['source'])
            && ! in_array($filters['source'], ManageWorkspaceExchangeRates::SOURCES, true)) {
            throw ValidationException::withMessages(['source' => 'نوع منبع نرخ ارز معتبر نیست.']);
        }

        if (isset($filters['category_name'])) {
            $categoryName = trim((string) $filters['category_name']);
            if ($categoryName === '' || mb_strlen($categoryName) > 180) {
                throw ValidationException::withMessages(['category_name' => 'نام دسته هزینه معتبر نیست.']);
            }
            $filters['category_name'] = $categoryName;
        }

        if (isset($filters['from'], $filters['to']) && $filters['to'] < $filters['from']) {
            throw ValidationException::withMessages(['to' => 'تاریخ پایان نمی‌تواند قبل از تاریخ شروع باشد.']);
        }

        if (filled($filters['branch_id'] ?? null)
            && in_array($resourceKey, ['parties', 'products', 'loyalty_members', 'loyalty_points_ledger', 'financial_categories', 'financial_exchange_rates', 'financial_accounting_periods', 'workspace_bundle'], true)) {
            throw ValidationException::withMessages([
                'branch_id' => 'این منبع مالکیت شعبه‌ای ندارد؛ خروجی آن فقط در سطح کل فضای کاری قابل تهیه است.',
            ]);
        }

        if (filled($filters['branch_id'] ?? null)) {
            $branchId = (int) $filters['branch_id'];
            $branchExists = DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $branchId)
                ->where('status', 'active')
                ->exists();

            if (! $branchExists || ($allowedBranchIds !== null && ! in_array($branchId, $allowedBranchIds, true))) {
                throw new AuthorizationException('شعبه انتخاب‌شده در محدوده دسترسی شما نیست.');
            }

            $filters['branch_id'] = $branchId;
        }

        $allowedColumns = $adapter?->columns() ?? [];
        $columns = $resourceKey === 'workspace_bundle'
            ? []
            : (array_values(array_unique($columns)) ?: array_keys($allowedColumns));

        if ($resourceKey !== 'workspace_bundle' && (array_diff($columns, array_keys($allowedColumns)) !== [] || $columns === [])) {
            throw ValidationException::withMessages(['columns' => 'یکی از ستون‌های انتخاب‌شده برای خروجی مجاز نیست.']);
        }

        $payloadHash = hash('sha256', json_encode([
            'resource_key' => $resourceKey,
            'format' => $format,
            'filters' => $filters,
            'columns' => $columns,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($tenant, $workspace, $actor, $resourceKey, $format, $filters, $columns, $idempotencyKey, $payloadHash): int {
            // Serialize idempotency checks for this workspace, including the
            // first request where no idempotency row exists yet.
            $workspaceLock = DB::table('workspaces')
                ->where('tenant_id', $tenant->getKey())
                ->where('id', $workspace->getKey())
                ->lockForUpdate()
                ->first(['id', 'archived_at']);

            if (! $workspaceLock) {
                throw new AuthorizationException('فضای کاری برای ساخت خروجی دیگر معتبر نیست.');
            }

            if ($workspaceLock->archived_at !== null) {
                throw new AuthorizationException('فضای کاری آرشیوشده فقط‌خواندنی است و خروجی جدید در آن ساخته نمی‌شود.');
            }

            app(EntitlementService::class)
                ->assertCanWriteBusinessWorkspace($tenant, $workspace, true);

            $existing = DB::table('data_exports')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $existingHash = hash('sha256', json_encode([
                    'resource_key' => $existing->resource_key,
                    'format' => $existing->format,
                    'filters' => json_decode((string) $existing->filters, true) ?: [],
                    'columns' => json_decode((string) $existing->columns, true) ?: [],
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

                if (! hash_equals($existingHash, $payloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید قبلاً با تنظیمات خروجی متفاوت استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            $id = (int) DB::table('data_exports')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'resource_key' => $resourceKey,
                'format' => $format,
                'idempotency_key' => $idempotencyKey,
                'filters' => json_encode($filters, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'columns' => json_encode($columns, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'disk' => 'local',
                'status' => 'queued',
                'rows_exported' => 0,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            Bus::dispatch(new CreateDataExportJob($id));
            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'data.export.queued', $id, [
                'resource_key' => $resourceKey,
                'format' => $format,
                'filters' => $filters,
                'columns' => $columns,
            ]);

            return $id;
        });
    }

    private function hasExportLease(object $tenant, Workspace $workspace, int $exportId, string $processingToken): bool
    {
        return DB::table('data_exports')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $exportId)
            ->where('status', 'processing')
            ->where('processing_token', $processingToken)
            ->exists();
    }

    private function touchExportLease(object $tenant, Workspace $workspace, int $exportId, string $processingToken): bool
    {
        $query = DB::table('data_exports')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $exportId)
            ->where('status', 'processing')
            ->where('processing_token', $processingToken);

        $query->update([
            'processing_at' => now(),
            'updated_at' => now(),
        ]);

        return $query->exists();
    }

    public function build(int $exportId): void
    {
        $export = DB::transaction(function () use ($exportId): ?object {
            $locked = DB::table('data_exports')
                ->where('id', $exportId)
                ->lockForUpdate()
                ->first();

            if (! $locked || ! in_array($locked->status, ['queued', 'processing'], true)) {
                return null;
            }

            if ($locked->status === 'processing'
                && $locked->processing_at !== null
                && now()->lessThan(Carbon::parse($locked->processing_at)->addHour())) {
                return null;
            }

            $processingToken = bin2hex(random_bytes(32));
            $claimed = DB::table('data_exports')
                ->where('tenant_id', $locked->tenant_id)
                ->where('workspace_id', $locked->workspace_id)
                ->where('id', $exportId)
                ->whereIn('status', ['queued', 'processing'])
                ->update([
                    'status' => 'processing',
                    'processing_at' => now(),
                    'processing_token' => $processingToken,
                    'error_message' => null,
                    'updated_at' => now(),
                ]);

            if ($claimed !== 1) {
                return null;
            }

            return DB::table('data_exports')
                ->where('id', $exportId)
                ->first();
        });

        if (! $export || ! is_string($export->processing_token) || $export->processing_token === '') {
            return;
        }

        $processingToken = $export->processing_token;

        try {
            [$tenant, $workspace, $actor] = $this->jobContext($export);
        } catch (Throwable) {
            $this->markFailed($exportId, $processingToken);

            return;
        }

        $this->currentTenant->set($tenant);
        $relative = null;

        try {
            $filters = json_decode((string) $export->filters, true) ?: [];
            $columns = json_decode((string) $export->columns, true) ?: [];
            $resourceKey = (string) $export->resource_key;
            $permission = $resourceKey === 'workspace_bundle'
                ? 'finance.view'
                : $this->adapters->get($resourceKey)->permission();
            [, , $role, $allowedBranchIds] = $this->context((int) $workspace->getKey(), $actor, $permission);
            $this->assertResourceScope($resourceKey, $allowedBranchIds);
            if ($resourceKey === 'workspace_bundle') {
                $this->assertBundlePermissions($role, (int) $workspace->getKey());
            }
            $adapters = $resourceKey === 'workspace_bundle'
                ? $this->adapters->all()
                : [$this->adapters->get($resourceKey)];

            if ($resourceKey === 'workspace_bundle') {
                $this->permissions->assert(
                    (string) DB::table('workspace_user')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('user_id', $actor->getKey())
                        ->where('status', 'active')
                        ->value('role'),
                    'finance.view',
                    (int) $workspace->getKey(),
                );
            }

            $relative = 'data-exchange/'.$tenant->getKey().'/'.$workspace->getKey().'/exports/'.bin2hex(random_bytes(16)).'.'.$export->format;
            $absolute = Storage::disk('local')->path($relative);
            Storage::disk('local')->makeDirectory(dirname($relative));

            $rowCount = 0;
            if ($resourceKey === 'workspace_bundle') {
                $sheets = [];
                foreach ($adapters as $adapter) {
                    $rows = $this->mappedRows(
                        $adapter->rows(
                            (int) $tenant->getKey(),
                            (int) $workspace->getKey(),
                            $filters,
                            $allowedBranchIds,
                        ),
                        array_keys($adapter->columns()),
                        fn (): bool => $this->touchExportLease($tenant, $workspace, $exportId, $processingToken),
                    );
                    $sheets[] = [
                        'name' => $adapter->key(),
                        'headers' => array_values($adapter->columns()),
                        'rows' => $rows,
                    ];
                }
                $rowCount = $this->writer->writeXlsx($sheets, $absolute);
            } else {
                $adapter = $adapters[0];
                $selected = $columns === [] ? array_keys($adapter->columns()) : $columns;
                $headers = array_map(fn (string $key): string => $adapter->columns()[$key], $selected);
                $rows = $this->mappedRows(
                    $adapter->rows(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        $filters,
                        $allowedBranchIds,
                    ),
                    $selected,
                    fn (): bool => $this->touchExportLease($tenant, $workspace, $exportId, $processingToken),
                );

                $rowCount = $export->format === 'csv'
                    ? $this->writer->writeCsv($headers, $rows, $absolute)
                    : $this->writer->writeXlsx([[
                        'name' => $adapter->key(),
                        'headers' => $headers,
                        'rows' => $rows,
                    ]], $absolute);
            }

            $updated = DB::table('data_exports')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $exportId)
                ->where('status', 'processing')
                ->where('processing_token', $processingToken)
                ->update([
                    'file_path' => $relative,
                    'status' => 'completed',
                    'rows_exported' => $rowCount,
                    'completed_at' => now(),
                    'processing_at' => null,
                    'processing_token' => null,
                    'download_expires_at' => now()->addHours(24),
                    'branch_scope_snapshot' => $allowedBranchIds === null
                        ? null
                        : json_encode(
                            filled($filters['branch_id'] ?? null)
                                ? [(int) $filters['branch_id']]
                                : array_values(array_map('intval', $allowedBranchIds)),
                            JSON_THROW_ON_ERROR,
                        ),
                    'error_message' => null,
                    'updated_at' => now(),
                ]);

            if ($updated !== 1) {
                Storage::disk('local')->delete($relative);

                return;
            }

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'data.export.completed', $exportId, [
                'rows_exported' => $rowCount,
                'format' => $export->format,
            ]);
        } catch (Throwable $exception) {
            if (is_string($relative) && $relative !== '') {
                Storage::disk('local')->delete($relative);
            }

            $ownsLease = $this->hasExportLease($tenant, $workspace, $exportId, $processingToken);
            if (! $ownsLease) {
                return;
            }

            if ($exception instanceof AuthorizationException || $exception instanceof ValidationException) {
                $this->markFailed($exportId, $processingToken);

                return;
            }

            DB::table('data_exports')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $exportId)
                ->where('status', 'processing')
                ->where('processing_token', $processingToken)
                ->update([
                    'status' => 'queued',
                    'processing_at' => null,
                    'processing_token' => null,
                    'error_message' => 'ساخت خروجی در تلاش جاری با خطا متوقف شد؛ سیستم تلاش مجدد را انجام می‌دهد.',
                    'updated_at' => now(),
                ]);

            throw $exception;
        } finally {
            $this->currentTenant->set(null);
        }
    }

    /**
     * @param  iterable<array<string,mixed>>  $rows
     * @param  array<int,string>  $selectedColumns
     * @return \Generator<int,array<int,mixed>>
     */
    private function mappedRows(iterable $rows, array $selectedColumns, callable $heartbeat): \Generator
    {
        $processed = 0;

        foreach ($rows as $row) {
            $processed++;

            if ($processed % 500 === 0 && ! $heartbeat()) {
                throw new \RuntimeException('مالکیت Lease خروجی به Worker دیگری منتقل شده است.');
            }

            yield array_map(static fn (string $key): mixed => $row[$key] ?? null, $selectedColumns);
        }
    }

    public function apiStatus(int $workspaceId, int $exportId, User $actor): array
    {
        $tenant = $this->currentTenant->require();
        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId)
            ->firstOrFail();
        $export = DB::table('data_exports')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $exportId)
            ->first();

        abort_unless($export, 404);

        $permission = $export->resource_key === 'workspace_bundle'
            ? 'finance.view'
            : $this->adapters->get((string) $export->resource_key)->permission();
        [, , $role, $allowedBranchIds] = $this->context($workspaceId, $actor, $permission);
        $this->assertResourceScope((string) $export->resource_key, $allowedBranchIds);
        $this->assertDownloadBranchScope($export, $allowedBranchIds);
        if ($export->resource_key === 'workspace_bundle') {
            $this->assertBundlePermissions($role, $workspaceId);
        }

        return ['data' => [
            'id' => (int) $export->id,
            'resource_key' => $export->resource_key,
            'format' => $export->format,
            'status' => $export->status,
            'rows_exported' => (int) $export->rows_exported,
            'error_message' => $export->error_message,
            'created_at' => $export->created_at,
            'completed_at' => $export->completed_at,
            'download_expires_at' => $export->download_expires_at,
            'download_url' => $export->status === 'completed'
                && $export->download_expires_at !== null
                && now()->lessThan($export->download_expires_at)
                    ? url('/api/v1/workspaces/'.$workspaceId.'/exports/'.$exportId.'/download')
                    : null,
        ]];
    }

    private function assertDownloadBranchScope(object $export, ?array $allowedBranchIds): void
    {
        $snapshot = is_string($export->branch_scope_snapshot ?? null)
            ? json_decode($export->branch_scope_snapshot, true)
            : null;

        if (! is_array($snapshot)) {
            if ($allowedBranchIds !== null) {
                throw new AuthorizationException('این خروجی پیش از ثبت محدوده دسترسی شعب ساخته شده و برای دسترسی محدود قابل دانلود نیست.');
            }

            return;
        }

        if ($allowedBranchIds === null) {
            return;
        }

        $snapshot = array_values(array_unique(array_map('intval', $snapshot)));
        if (array_diff($snapshot, $allowedBranchIds) !== []) {
            throw new AuthorizationException('دسترسی شما به تمام شعب موجود در این فایل خروجی دیگر فعال نیست.');
        }
    }

    public function download(int $workspaceId, int $exportId, User $actor): string
    {
        $tenant = $this->currentTenant->require();
        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId)
            ->firstOrFail();
        $export = DB::table('data_exports')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $exportId)
            ->first();

        abort_unless($export, 404);
        if ((string) $export->disk !== 'local'
            || $export->status !== 'completed'
            || ! $export->file_path
            || ! $export->download_expires_at
            || now()->greaterThanOrEqualTo($export->download_expires_at)) {
            throw ValidationException::withMessages(['download' => 'فایل خروجی آماده نیست یا اعتبار دانلود آن پایان یافته است.']);
        }

        $permission = $export->resource_key === 'workspace_bundle'
            ? 'finance.view'
            : $this->adapters->get((string) $export->resource_key)->permission();
        [, , $role, $allowedBranchIds] = $this->context($workspaceId, $actor, $permission);
        $this->assertResourceScope((string) $export->resource_key, $allowedBranchIds);
        $this->assertDownloadBranchScope($export, $allowedBranchIds);
        if ($export->resource_key === 'workspace_bundle') {
            $this->assertBundlePermissions($role, $workspaceId);
        }

        $expectedPrefix = 'data-exchange/'.$tenant->getKey().'/'.$workspace->getKey().'/exports/';
        $expectedFilePattern = '#^data-exchange/'.(int) $tenant->getKey().'/'.(int) $workspace->getKey().'/exports/[a-f0-9]{32}\\.(?:csv|xlsx)$#D';
        if (! str_starts_with((string) $export->file_path, $expectedPrefix)
            || preg_match($expectedFilePattern, (string) $export->file_path) !== 1) {
            throw ValidationException::withMessages(['download' => 'مسیر فایل خروجی معتبر نیست.']);
        }

        $path = Storage::disk('local')->path($export->file_path);
        if (! is_file($path)) {
            throw ValidationException::withMessages(['download' => 'فایل خروجی دیگر موجود نیست.']);
        }

        $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'data.export.downloaded', $exportId, [
            'resource_key' => $export->resource_key,
            'format' => $export->format,
        ]);

        return $path;
    }

    public function markFailed(int $exportId, ?string $processingToken = null): void
    {
        $query = DB::table('data_exports')->where('id', $exportId);

        if ($processingToken !== null) {
            $query->where('status', 'processing')->where('processing_token', $processingToken);
        } else {
            // Queue failure hooks may only fail an unclaimed queued row.
            // They must not touch a processing row owned by another worker.
            $query->where('status', 'queued')->whereNull('processing_token');
        }

        $export = $query->first();
        if (! $export) {
            return;
        }

        // A terminal hook from the superseded queue attempt must not fail the
        // replacement job while it is still waiting to claim the export.
        if ($processingToken === null
            && in_array((string) $export->error_message, self::RECOVERY_ERROR_MESSAGES, true)) {
            return;
        }

        $update = DB::table('data_exports')
            ->where('tenant_id', $export->tenant_id)
            ->where('workspace_id', $export->workspace_id)
            ->where('id', $exportId);

        if ($processingToken !== null) {
            $update->where('status', 'processing')->where('processing_token', $processingToken);
        } else {
            $update->where('status', 'queued')->whereNull('processing_token');
        }

        $changed = $update->update([
            'status' => 'failed',
            'processing_at' => null,
            'processing_token' => null,
            'error_message' => 'ساخت خروجی پس از تلاش‌های مجاز ناموفق بود.',
            'updated_at' => now(),
        ]);

        if ($changed !== 1) {
            return;
        }

        $this->audit(
            (int) $export->tenant_id,
            (int) $export->workspace_id,
            null,
            'data.export.failed',
            $exportId,
            ['resource_key' => $export->resource_key, 'format' => $export->format],
        );
    }

    /**
     * @return array{selected:int, eligible:int, unsafe:int}
     */
    public function previewExpired(): array
    {
        $expired = DB::table('data_exports')
            ->where('status', 'completed')
            ->whereNotNull('download_expires_at')
            ->where('download_expires_at', '<=', now())
            ->whereNotNull('file_path')
            ->orderBy('id')
            ->limit(500)
            ->get(['id', 'tenant_id', 'workspace_id', 'disk', 'file_path']);

        $eligible = 0;
        $unsafe = 0;

        foreach ($expired as $export) {
            $expectedFilePattern = '#^data-exchange/'.(int) $export->tenant_id.'/'.(int) $export->workspace_id.'/exports/[a-f0-9]{32}\\.(?:csv|xlsx)$#D';
            if ((string) $export->disk !== 'local' || preg_match($expectedFilePattern, (string) $export->file_path) !== 1) {
                $unsafe++;

                continue;
            }

            $eligible++;
        }

        return [
            'selected' => $expired->count(),
            'eligible' => $eligible,
            'unsafe' => $unsafe,
        ];
    }

    public function pruneExpired(): int
    {
        $expired = DB::table('data_exports')
            ->where('status', 'completed')
            ->whereNotNull('download_expires_at')
            ->where('download_expires_at', '<=', now())
            ->whereNotNull('file_path')
            ->orderBy('id')
            ->limit(500)
            ->get();

        $removed = 0;
        foreach ($expired as $export) {
            $relative = (string) $export->file_path;

            $expectedFilePattern = '#^data-exchange/'.(int) $export->tenant_id.'/'.(int) $export->workspace_id.'/exports/[a-f0-9]{32}\\.(?:csv|xlsx)$#D';
            if ((string) $export->disk !== 'local' || preg_match($expectedFilePattern, $relative) !== 1) {
                $this->audit(
                    (int) $export->tenant_id,
                    (int) $export->workspace_id,
                    null,
                    'data.export.cleanup_skipped',
                    (int) $export->id,
                    ['reason' => 'stored_path_outside_workspace_export_directory'],
                );

                continue;
            }

            $disk = Storage::disk('local');
            if ($disk->exists($relative) && ! $disk->delete($relative)) {
                report(new \RuntimeException('Unable to delete an expired export file.'));

                continue;
            }

            $updated = DB::table('data_exports')
                ->where('tenant_id', $export->tenant_id)
                ->where('workspace_id', $export->workspace_id)
                ->where('id', $export->id)
                ->where('status', 'completed')
                ->where('file_path', $relative)
                ->update([
                    'status' => 'expired',
                    'file_path' => null,
                    'updated_at' => now(),
                ]);

            if ($updated !== 1) {
                continue;
            }

            $this->audit(
                (int) $export->tenant_id,
                (int) $export->workspace_id,
                null,
                'data.export.expired',
                (int) $export->id,
                ['format' => $export->format, 'resource_key' => $export->resource_key],
            );
            $removed++;
        }

        return $removed;
    }

    private function jobContext(object $export): array
    {
        $tenant = Tenant::query()->find((int) $export->tenant_id);
        if (! $tenant) {
            throw new AuthorizationException('فضای کاری یا مالک خروجی دیگر معتبر نیست.');
        }

        $this->currentTenant->set($tenant);

        try {
            $workspace = Workspace::query()
                ->where('tenant_id', (int) $export->tenant_id)
                ->whereKey((int) $export->workspace_id)
                ->first();
            $actor = User::query()->find((int) $export->created_by);

            if (! $workspace || ! $actor || ! $workspace->isBusiness() || $workspace->isArchived()) {
                throw new AuthorizationException('فضای کاری یا مالک خروجی دیگر معتبر نیست.');
            }

            $hasEnabledAccount = DB::table('users')
                ->where('id', $actor->getKey())
                ->whereNull('disabled_at')
                ->exists();
            $hasTenant = $hasEnabledAccount && DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->exists();
            $membership = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->first();

            if (! $hasTenant || ! $membership) {
                throw new AuthorizationException('عضویت مالک خروجی دیگر معتبر نیست.');
            }

            $permission = $export->resource_key === 'workspace_bundle'
                ? 'finance.view'
                : $this->adapters->get((string) $export->resource_key)->permission();
            $this->permissions->assert((string) $membership->role, $permission, (int) $workspace->getKey());

            return [$tenant, $workspace, $actor];
        } finally {
            $this->currentTenant->set(null);
        }
    }
}
