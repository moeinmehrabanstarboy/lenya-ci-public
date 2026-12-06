<?php

namespace App\Services\Financial;

use App\Models\AuditEvent;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Financial\CurrencyPolicy;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use App\Services\Subscriptions\EntitlementService;
use Illuminate\Auth\Access\AuthorizationException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PostFinancialJournalEntry
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly CurrencyPolicy $currencyPolicy,
        private readonly WorkspacePermission $permissions,
        private readonly EntitlementService $entitlements,
    ) {}

    public function execute(Workspace $workspace, User $actor, array $data): int
    {
        return $this->post($workspace, $actor, $data, null);
    }

    /**
     * Post only a source-backed material issue or finished output. This is
     * not a general Finance permission bypass: the order, immutable WIP row,
     * actor membership, manufacturing permission, entitlement and branch
     * scope are revalidated here before the shared journal is written.
     */
    public function executeForManufacturing(
        Workspace $workspace,
        User $actor,
        array $data,
        int $productionOrderId,
    ): int {
        if ($productionOrderId < 1) {
            throw new \InvalidArgumentException('A production order is required for manufacturing posting.');
        }

        return $this->post($workspace, $actor, $data, $productionOrderId);
    }

    private function post(
        Workspace $workspace,
        User $actor,
        array $data,
        ?int $manufacturingOrderId,
    ): int {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspace, $actor, $data, $tenant, $manufacturingOrderId): int {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($manufacturingOrderId === null) {
                $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);
            } else {
                $this->assertCanPostManufacturingWip(
                    $lockedWorkspace,
                    $tenant,
                    $actor,
                    $data,
                    $manufacturingOrderId,
                );
            }

            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->first(['currency', 'timezone', 'currency_precision', 'rounding_mode']);

            if (! $organization) {
                throw ValidationException::withMessages(['workspace' => 'تنظیمات مالی سازمان یافت نشد.']);
            }

            $currency = $this->currencyPolicy->assertCurrency((string) ($data['currency'] ?? $organization->currency));
            if ($currency !== strtoupper((string) $organization->currency)) {
                throw ValidationException::withMessages(['currency' => 'دفترکل حسابداری فقط با ارز مبنای سازمان ثبت می‌شود.']);
            }

            $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
                throw ValidationException::withMessages(['idempotency_key' => 'شناسه یکتای سند معتبر نیست.']);
            }

            $lines = $data['lines'] ?? [];
            if (! is_array($lines) || count($lines) < 2 || count($lines) > 40) {
                throw ValidationException::withMessages(['lines' => 'سند باید حداقل دو ردیف و حداکثر چهل ردیف داشته باشد.']);
            }

            $normalized = [];
            $debit = '0.0000';
            $credit = '0.0000';
            foreach (array_values($lines) as $index => $line) {
                $side = (string) ($line['side'] ?? '');
                $accountId = (int) ($line['chart_account_id'] ?? 0);
                $amountInput = $line['amount'] ?? null;

                if (! in_array($side, ['debit', 'credit'], true)
                    || $accountId < 1
                    || (! is_string($amountInput) && ! is_int($amountInput))) {
                    throw ValidationException::withMessages(['lines' => 'ساختار ردیف سند معتبر نیست.']);
                }

                $amount = $this->currencyPolicy->normalize(
                    (string) $amountInput,
                    (int) $organization->currency_precision,
                    (string) $organization->rounding_mode,
                );

                if (Decimal::compare($amount, '0') <= 0) {
                    throw ValidationException::withMessages(['lines' => 'مبلغ هر ردیف باید بزرگ‌تر از صفر باشد.']);
                }

                $costCenterId = isset($line['cost_center_id']) && $line['cost_center_id'] !== '' ? (int) $line['cost_center_id'] : null;
                if ($costCenterId !== null && $costCenterId < 1) {
                    throw ValidationException::withMessages(['lines' => 'مرکز هزینه ردیف سند معتبر نیست.']);
                }
                $normalized[] = [
                    'chart_account_id' => $accountId,
                    'cost_center_id' => $costCenterId,
                    'side' => $side,
                    'amount' => $amount,
                    'line_number' => $index + 1,
                ];

                if ($side === 'debit') {
                    $debit = Decimal::add($debit, $amount);
                } else {
                    $credit = Decimal::add($credit, $amount);
                }
            }

            if (Decimal::compare($debit, $credit) !== 0) {
                throw ValidationException::withMessages(['lines' => 'جمع بدهکار و بستانکار سند باید دقیقاً برابر باشد.']);
            }

            $accountIds = collect($normalized)->pluck('chart_account_id')->unique()->values();
            $accounts = DB::table('financial_chart_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereIn('id', $accountIds)
                ->where('is_active', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'financial_account_id'])
                ->keyBy('id');

            if ($accounts->count() !== $accountIds->count()) {
                throw ValidationException::withMessages(['lines' => 'یکی از حساب‌های سند غیرفعال یا خارج از فضای کاری است.']);
            }

            $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : null;
            if ($branchId !== null && ! DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $branchId)
                ->where('status', 'active')
                ->exists()) {
                throw ValidationException::withMessages(['branch_id' => 'شعبه سند فعال یا متعلق به همین فضای کاری نیست.']);
            }

            $costCenterIds = collect($normalized)->pluck('cost_center_id')->filter()->unique()->values();
            if ($costCenterIds->isNotEmpty()) {
                $costCenters = DB::table('cost_centers')->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())->whereIn('id', $costCenterIds)
                    ->where('is_active', true)->lockForUpdate()->get(['id', 'branch_id'])->keyBy('id');
                if ($costCenters->count() !== $costCenterIds->count()) {
                    throw ValidationException::withMessages(['lines' => 'مرکز هزینه ردیف سند فعال یا متعلق به همین فضای کاری نیست.']);
                }
                foreach ($normalized as $line) {
                    if ($line['cost_center_id'] === null) {
                        continue;
                    }
                    $center = $costCenters[$line['cost_center_id']];
                    if ($center->branch_id !== null && (int) $center->branch_id !== $branchId) {
                        throw ValidationException::withMessages(['lines' => 'مرکز هزینه باید با شعبه سند یکسان باشد.']);
                    }
                }
            }

            $occurredAt = CarbonImmutable::parse(
                (string) ($data['occurred_at'] ?? now($organization->timezone)),
                (string) $organization->timezone,
            )->utc()->toDateTimeString();

            $description = trim((string) ($data['description'] ?? ''));
            if ($description === '' || mb_strlen($description) > 255) {
                throw ValidationException::withMessages(['description' => 'شرح سند الزامی و حداکثر ۲۵۵ نویسه است.']);
            }

            $sourceType = isset($data['source_type']) ? trim((string) $data['source_type']) : null;
            $sourceId = isset($data['source_id']) ? (int) $data['source_id'] : null;
            if ($sourceType !== null && (strlen($sourceType) > 48 || $sourceId === null || $sourceId < 1)) {
                throw ValidationException::withMessages(['source_type' => 'مرجع سند معتبر نیست.']);
            }

            $storedIdempotencyKey = hash('sha256', $idempotencyKey);
            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'currency' => $currency,
                'occurred_at' => $occurredAt,
                'description' => $description,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'lines' => $normalized,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = LedgerEntry::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $storedIdempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->idempotency_hash, $payloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای سند متفاوتی استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            $journalNumber = 'JE-'.now('UTC')->format('YmdHis').'-'.strtoupper(bin2hex(random_bytes(3)));
            $entryId = (int) DB::table('ledger_entries')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $branchId,
                'type' => 'journal',
                'amount' => $debit,
                'currency' => $currency,
                'description' => $journalNumber.' · '.($sourceType ? $sourceType.' '.$sourceId.' · ' : '').$description,
                'occurred_at' => $occurredAt,
                'created_by' => $actor->getKey(),
                'reversal_of_id' => null,
                'idempotency_key' => $storedIdempotencyKey,
                'idempotency_hash' => $payloadHash,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($normalized as $line) {
                DB::table('ledger_lines')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $lockedWorkspace->getKey(),
                    'ledger_entry_id' => $entryId,
                    'financial_account_id' => $accounts[$line['chart_account_id']]->financial_account_id,
                    'category_id' => null,
                    'cost_center_id' => $line['cost_center_id'],
                    'chart_account_id' => $line['chart_account_id'],
                    'line_number' => $line['line_number'],
                    'side' => $line['side'],
                    'amount' => $line['amount'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            AuditEvent::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'actor_user_id' => $actor->getKey(),
                'event_key' => 'financial.journal.posted',
                'subject_type' => 'ledger_entry',
                'subject_id' => $entryId,
                'metadata' => [
                    'journal_number' => $journalNumber,
                    'ledger_entry_id' => $entryId,
                    'currency' => $currency,
                    'total' => $debit,
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                ],
                'occurred_at' => now(),
            ]);

            return $entryId;
        });
    }

    private function assertCanPostManufacturingWip(
        Workspace $workspace,
        \App\Models\Tenant $tenant,
        User $actor,
        array $data,
        int $productionOrderId,
    ): void {
        if (! $workspace->isBusiness() || $workspace->isArchived()) {
            throw new AuthorizationException('Manufacturing ledger posting is available only in an active business Workspace.');
        }

        if (($data['source_type'] ?? null) !== 'manufacturing_wip_entry'
            || ! is_int($data['source_id'] ?? null)
            || $data['source_id'] < 1) {
            throw new AuthorizationException('Manufacturing journal posting requires a valid WIP source.');
        }

        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first(['role']);

        $isTenantMember = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->exists();

        if (! $membership || ! $isTenantMember
            || ! $this->permissions->allows((string) $membership->role, 'manufacturing.manage', (int) $workspace->getKey())) {
            throw new AuthorizationException('Active manufacturing management permission is required for this posting.');
        }

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['status']);

        if (! $organization || $organization->status !== 'active') {
            throw new AuthorizationException('Manufacturing ledger posting is blocked for an inactive organization.');
        }

        $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace);

        $order = DB::table('manufacturing_production_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $productionOrderId)
            ->lockForUpdate()
            ->first(['id', 'branch_id']);

        $wipEntry = DB::table('manufacturing_wip_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $data['source_id'])
            ->where('production_order_id', $productionOrderId)
            ->lockForUpdate()
            ->first(['entry_type', 'source_type', 'created_by']);

        if (! $order || ! $wipEntry
            || (int) $wipEntry->created_by !== (int) $actor->getKey()
            || ! (
                ($wipEntry->source_type === 'material_issue' && $wipEntry->entry_type === 'debit')
                || ($wipEntry->source_type === 'production_output' && $wipEntry->entry_type === 'credit')
            )) {
            throw new AuthorizationException('The WIP source is not a valid material issue or finished output for this order.');
        }

        $branchId = $order->branch_id === null ? null : (int) $order->branch_id;
        $role = (string) $membership->role;
        $requestedBranchId = isset($data['branch_id']) ? (int) $data['branch_id'] : null;

        if ($requestedBranchId !== $branchId) {
            throw new AuthorizationException('The journal branch must match the source production order.');
        }

        if ($branchId === null) {
            if (! in_array($role, ['owner', 'admin', 'manager'], true)) {
                throw new AuthorizationException('Only Workspace administrators may post manufacturing entries for shared resources.');
            }

            return;
        }

        $branch = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $branchId)
            ->where('status', 'active')
            ->first(['organization_id']);

        if (! $branch) {
            throw new AuthorizationException('The production order branch is not active in this Workspace.');
        }

        if (in_array($role, ['owner', 'admin', 'manager'], true)) {
            return;
        }

        $allowed = DB::table('branch_memberships as memberships')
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
            ->where(function ($query) use ($branchId, $branch): void {
                $query->where(function ($direct) use ($branchId): void {
                    $direct->where('memberships.branch_id', $branchId)
                        ->whereIn('memberships.role', ['branch_manager', 'supervisor', 'employee', 'operator']);
                })->orWhere(function ($organizationScope) use ($branch): void {
                    $organizationScope->where('memberships.role', 'organization_manager')
                        ->where('branches.organization_id', $branch->organization_id);
                });
            })
            ->exists();

        if (! $allowed) {
            throw new AuthorizationException('The actor does not have write access to the production order branch.');
        }
    }

}
