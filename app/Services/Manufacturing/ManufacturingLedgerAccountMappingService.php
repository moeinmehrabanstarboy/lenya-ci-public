<?php

namespace App\Services\Manufacturing;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Operations\Decimal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ManufacturingLedgerAccountMappingService
{
    private const MAPPING_ROLES = [
        'inventory_asset',
        'work_in_progress_asset',
        'cost_of_goods_sold_expense',
        'opening_balance_equity',
        'wip_variance_expense',
    ];

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
    ) {}

    public function dataForPage(Workspace $workspace, Tenant $tenant, User $actor): array
    {
        $canManage = $workspace->isBusiness()
            && $this->authorization->canManage($workspace, $tenant, $actor);

        if (! $canManage) {
            return [
                'canManageLedgerAccountMappings' => false,
                'ledgerAssetAccounts' => collect(),
                'ledgerExpenseAccounts' => collect(),
                'ledgerEquityAccounts' => collect(),
                'ledgerAccountMappings' => collect(),
            ];
        }

        $scope = static fn ($query) => $query
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey());

        $latestRevisions = $scope(DB::table('manufacturing_ledger_account_mappings'))
            ->select('mapping_role')
            ->selectRaw('MAX(revision) AS current_revision')
            ->groupBy('mapping_role');

        $history = DB::table('manufacturing_ledger_account_mappings as mappings')
            ->join('financial_chart_accounts as accounts', function ($join): void {
                $join->on('accounts.id', '=', 'mappings.chart_account_id')
                    ->on('accounts.tenant_id', '=', 'mappings.tenant_id')
                    ->on('accounts.workspace_id', '=', 'mappings.workspace_id');
            })
            ->joinSub($latestRevisions, 'latest_revisions', function ($join): void {
                $join->on('latest_revisions.mapping_role', '=', 'mappings.mapping_role');
            })
            ->where('mappings.tenant_id', $tenant->getKey())
            ->where('mappings.workspace_id', $workspace->getKey())
            ->orderBy('mappings.mapping_role')
            ->orderByDesc('mappings.revision')
            ->get([
                'mappings.id',
                'mappings.mapping_role',
                'mappings.revision',
                'mappings.chart_account_id',
                'mappings.reason',
                'mappings.mapped_at',
                'mappings.created_by',
                'accounts.code as account_code',
                'accounts.name as account_name',
                DB::raw('CASE WHEN mappings.revision = latest_revisions.current_revision THEN 1 ELSE 0 END AS is_current'),
            ]);

        $assetAccounts = $scope(DB::table('financial_chart_accounts as accounts'))
            ->where('accounts.account_type', 'asset')
            ->where('accounts.normal_side', 'debit')
            ->where('accounts.is_active', true)
            ->whereNull('accounts.financial_account_id')
            ->whereNull('accounts.financial_category_id')
            ->whereNotExists(function ($children): void {
                $children->selectRaw('1')
                    ->from('financial_chart_accounts as child_accounts')
                    ->whereColumn('child_accounts.tenant_id', 'accounts.tenant_id')
                    ->whereColumn('child_accounts.workspace_id', 'accounts.workspace_id')
                    ->whereColumn('child_accounts.parent_account_id', 'accounts.id');
            })
            ->orderBy('accounts.code')
            ->get([
                'accounts.id',
                'accounts.code',
                'accounts.name',
            ]);

        $expenseAccounts = $scope(DB::table('financial_chart_accounts as accounts'))
            ->where('accounts.account_type', 'expense')
            ->where('accounts.normal_side', 'debit')
            ->where('accounts.is_active', true)
            ->whereNull('accounts.financial_account_id')
            ->whereNull('accounts.financial_category_id')
            ->whereNotExists(function ($children): void {
                $children->selectRaw('1')
                    ->from('financial_chart_accounts as child_accounts')
                    ->whereColumn('child_accounts.tenant_id', 'accounts.tenant_id')
                    ->whereColumn('child_accounts.workspace_id', 'accounts.workspace_id')
                    ->whereColumn('child_accounts.parent_account_id', 'accounts.id');
            })
            ->orderBy('accounts.code')
            ->get([
                'accounts.id',
                'accounts.code',
                'accounts.name',
            ]);

        $equityAccounts = $scope(DB::table('financial_chart_accounts as accounts'))
            ->where('accounts.account_type', 'equity')
            ->where('accounts.normal_side', 'credit')
            ->where('accounts.is_active', true)
            ->whereNull('accounts.financial_account_id')
            ->whereNull('accounts.financial_category_id')
            ->whereNotExists(function ($children): void {
                $children->selectRaw('1')
                    ->from('financial_chart_accounts as child_accounts')
                    ->whereColumn('child_accounts.tenant_id', 'accounts.tenant_id')
                    ->whereColumn('child_accounts.workspace_id', 'accounts.workspace_id')
                    ->whereColumn('child_accounts.parent_account_id', 'accounts.id');
            })
            ->orderBy('accounts.code')
            ->get([
                'accounts.id',
                'accounts.code',
                'accounts.name',
            ]);

        return [
            'canManageLedgerAccountMappings' => true,
            'ledgerAssetAccounts' => $assetAccounts,
            'ledgerExpenseAccounts' => $expenseAccounts,
            'ledgerEquityAccounts' => $equityAccounts,
            'ledgerAccountMappings' => $history,
        ];
    }

    /**
     * Append a revision while serializing workspace writers. Existing mappings
     * are never updated or deleted and no GL entry is posted by this service.
     */
    public function createRevision(int $workspaceId, User $actor, array $data): int
    {
        $mappingRole = trim((string) ($data['mapping_role'] ?? ''));
        $accountId = filter_var($data['chart_account_id'] ?? null, FILTER_VALIDATE_INT);
        $reason = trim((string) ($data['reason'] ?? ''));
        $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));

        if (! in_array($mappingRole, self::MAPPING_ROLES, true)) {
            throw ValidationException::withMessages([
                'mapping_role' => 'نوع نگاشت حساب معتبر نیست.',
            ]);
        }

        if ($accountId === false || $accountId < 1) {
            throw ValidationException::withMessages([
                'chart_account_id' => 'یک حساب معین معتبر انتخاب کنید.',
            ]);
        }

        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 255) {
            throw ValidationException::withMessages([
                'reason' => 'علت نگاشت باید حداقل ۱۰ و حداکثر ۲۵۵ نویسه باشد.',
            ]);
        }

        if (mb_strlen($idempotencyKey) < 16 || mb_strlen($idempotencyKey) > 100
            || ! preg_match('/^[A-Za-z0-9._:-]+$/', $idempotencyKey)) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'شناسه یکتای درخواست معتبر نیست.',
            ]);
        }

        $tenant = $this->currentTenant->require();
        $accountId = (int) $accountId;
        $payloadHash = hash('sha256', json_encode([
            $mappingRole,
            $accountId,
            $reason,
            (int) $actor->getKey(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        return DB::transaction(function () use (
            $workspaceId,
            $actor,
            $tenant,
            $mappingRole,
            $accountId,
            $reason,
            $idempotencyKey,
            $payloadHash,
        ): int {
            $workspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspaceId)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);
            $this->authorization->assertCanManage($workspace, $tenant, $actor, true);

            $organizationStatus = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->value('status');

            if ($organizationStatus !== 'active') {
                throw new AuthorizationException('تغییر نگاشت حساب در سازمان غیرفعال مجاز نیست.');
            }

            $existing = DB::table('manufacturing_ledger_account_mappings')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first(['id', 'payload_hash']);

            if ($existing !== null) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این شناسه قبلاً برای نگاشت متفاوتی استفاده شده است.',
                    ]);
                }

                return (int) $existing->id;
            }

            $expectedAccountType = match ($mappingRole) {
                'cost_of_goods_sold_expense', 'wip_variance_expense' => 'expense',
                'opening_balance_equity' => 'equity',
                default => 'asset',
            };
            $expectedNormalSide = $mappingRole === 'opening_balance_equity' ? 'credit' : 'debit';

            $chartAccount = DB::table('financial_chart_accounts as accounts')
                ->where('accounts.tenant_id', $tenant->getKey())
                ->where('accounts.workspace_id', $workspace->getKey())
                ->where('accounts.id', $accountId)
                ->where('accounts.account_type', $expectedAccountType)
                ->where('accounts.normal_side', $expectedNormalSide)
                ->where('accounts.is_active', true)
                ->whereNull('accounts.financial_account_id')
                ->whereNull('accounts.financial_category_id')
                ->whereNotExists(function ($children): void {
                    $children->selectRaw('1')
                        ->from('financial_chart_accounts as child_accounts')
                        ->whereColumn('child_accounts.tenant_id', 'accounts.tenant_id')
                        ->whereColumn('child_accounts.workspace_id', 'accounts.workspace_id')
                        ->whereColumn('child_accounts.parent_account_id', 'accounts.id');
                })
                ->lockForUpdate()
                ->first(['accounts.id', 'accounts.account_type', 'accounts.normal_side']);

            if ($chartAccount === null) {
                throw ValidationException::withMessages([
                    'chart_account_id' => match ($mappingRole) {
                        'cost_of_goods_sold_expense', 'wip_variance_expense' => 'حساب هزینه باید حساب معین فعال، بدهکار، از نوع هزینه و متعلق به همین فضای کاری باشد.',
                        'opening_balance_equity' => 'حساب مقابل افتتاحیه باید حساب معین فعال، بستانکار، از نوع حقوق مالکانه و متعلق به همین فضای کاری باشد.',
                        default => 'حساب انتخاب‌شده باید حساب معین فعال، بدهکار، از نوع دارایی و متعلق به همین فضای کاری باشد.',
                    },
                ]);
            }

            $currentForRole = DB::table('manufacturing_ledger_account_mappings')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('mapping_role', $mappingRole)
                ->orderByDesc('revision')
                ->lockForUpdate()
                ->first(['chart_account_id']);

            if ($currentForRole !== null && (int) $currentForRole->chart_account_id === $accountId) {
                throw ValidationException::withMessages([
                    'chart_account_id' => 'این حساب از قبل برای آخرین نسخه این نوع نگاشت ثبت شده است.',
                ]);
            }

            if ($mappingRole === 'inventory_asset') {
                $effectiveCurrentAccountId = $currentForRole !== null
                    ? (int) $currentForRole->chart_account_id
                    : (int) DB::table('financial_chart_accounts')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('code', '1200')
                        ->value('id');

                $hasPhysicalStock = DB::table('operations_stock_balances')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('quantity', '>', '0')
                    ->exists();

                if ($hasPhysicalStock && $effectiveCurrentAccountId !== $accountId) {
                    throw ValidationException::withMessages([
                        'chart_account_id' => 'تا وقتی موجودی فیزیکی در انبار باقی است، تغییر حساب کنترل موجودی مجاز نیست؛ ابتدا فرآیند رسمی تجدید طبقه‌بندی و تطبیق افتتاحیه انجام شود.',
                    ]);
                }
            }

            if ($mappingRole === 'work_in_progress_asset' && $currentForRole !== null) {
                $wipBalances = DB::table('manufacturing_wip_entries')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->select('production_order_id', 'currency')
                    ->selectRaw("SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE 0 END) AS debit_total")
                    ->selectRaw("SUM(CASE WHEN entry_type = 'credit' THEN amount ELSE 0 END) AS credit_total")
                    ->groupBy('production_order_id', 'currency')
                    ->get();

                // Check each order/currency independently; workspace-wide netting
                // could conceal equal and opposite open balances on different orders.
                $hasOpenWipBalance = $wipBalances->contains(
                    static fn (object $balance): bool => Decimal::compare(
                        Decimal::subtract((string) $balance->debit_total, (string) $balance->credit_total),
                        '0',
                    ) !== 0,
                );

                if ($hasOpenWipBalance) {
                    throw ValidationException::withMessages([
                        'chart_account_id' => 'تا زمان تعیین‌تکلیف مانده WIP، تغییر حساب کنترل تولید در جریان ساخت مجاز نیست.',
                    ]);
                }
            }

            foreach (self::MAPPING_ROLES as $otherRole) {
                if ($otherRole === $mappingRole) {
                    continue;
                }

                $otherCurrent = DB::table('manufacturing_ledger_account_mappings')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('mapping_role', $otherRole)
                    ->orderByDesc('revision')
                    ->lockForUpdate()
                    ->first(['chart_account_id']);

                if ($otherCurrent !== null && (int) $otherCurrent->chart_account_id === $accountId) {
                    throw ValidationException::withMessages([
                        'chart_account_id' => 'هر نقش نگاشت باید حساب معین مستقل داشته باشد.',
                    ]);
                }
            }

            $revision = ((int) DB::table('manufacturing_ledger_account_mappings')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('mapping_role', $mappingRole)
                ->max('revision')) + 1;
            $timestamp = now();

            $mappingId = (int) DB::table('manufacturing_ledger_account_mappings')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'mapping_role' => $mappingRole,
                'revision' => $revision,
                'chart_account_id' => $accountId,
                'reason' => $reason,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'mapped_at' => $timestamp,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);

            $memberRole = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->value('role');

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'manufacturing.ledger_account_mapping.created',
                $mappingId,
                [
                    'mapping_role' => $mappingRole,
                    'chart_account_id' => $accountId,
                    'revision' => $revision,
                    'reason' => $reason,
                    'role' => (string) $memberRole,
                ],
            );

            return $mappingId;
        });
    }
}
