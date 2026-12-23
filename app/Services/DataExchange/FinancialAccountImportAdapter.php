<?php

namespace App\Services\DataExchange;

use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Operations\SharedOperationsService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class FinancialAccountImportAdapter implements ImportAdapter, PermissionAwareImportAdapter
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly CreateFinancialAccount $createAccount,
    ) {}

    public function requiredPermission(): string
    {
        return 'finance.manage';
    }

    public function key(): string
    {
        return 'financial_accounts';
    }

    public function fields(): array
    {
        return [
            'name' => 'نام حساب مالی',
            'type' => 'نوع حساب (cash/bank/wallet/other)',
            'currency' => 'ارز سه‌حرفی',
            'branch_code' => 'کد شعبه (اختیاری)',
        ];
    }

    public function requiredFields(): array
    {
        return ['name', 'type', 'currency'];
    }

    public function validateRow(array $mapped, int $tenantId, int $workspaceId): array
    {
        $errors = [];
        $name = trim((string) ($mapped['name'] ?? ''));
        $type = trim((string) ($mapped['type'] ?? ''));
        $currency = strtoupper(trim((string) ($mapped['currency'] ?? '')));

        if ($name === '' || mb_strlen($name) > 120) {
            $errors['name'][] = 'نام حساب مالی الزامی و حداکثر ۱۲۰ نویسه است.';
        }

        if (! in_array($type, FinancialAccount::TYPES, true)) {
            $errors['type'][] = 'نوع حساب باید cash، bank، wallet یا other باشد.';
        }

        if (preg_match('/^[A-Z]{3}$/D', $currency) !== 1) {
            $errors['currency'][] = 'ارز باید یک کد سه‌حرفی معتبر باشد.';
        }

        if (filled($mapped['branch_code'] ?? null)) {
            $branchCode = trim((string) $mapped['branch_code']);
            if (mb_strlen($branchCode) > 64 || ! Branch::query()
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('code', $branchCode)
                ->where('status', 'active')
                ->exists()) {
                $errors['branch_code'][] = 'کد شعبه باید به یک شعبه فعال در همین Workspace اشاره کند.';
            }
        }

        if (! DB::table('workspaces')
            ->where('tenant_id', $tenantId)
            ->where('id', $workspaceId)
            ->where('type', 'business')
            ->whereNull('archived_at')
            ->exists()) {
            $errors['workspace'][] = 'فضای کاری فعال کسب‌وکار در این Tenant یافت نشد.';
        }

        return $errors;
    }

    public function findDuplicate(int $tenantId, int $workspaceId, array $mapped): ?object
    {
        $branchId = $this->branchIdForCode(
            $tenantId,
            $workspaceId,
            filled($mapped['branch_code'] ?? null) ? trim((string) $mapped['branch_code']) : null,
        );

        $query = FinancialAccount::query()
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->whereRaw('LOWER(TRIM(name)) = ?', [Str::lower(trim((string) ($mapped['name'] ?? '')))])
            ->where('type', trim((string) ($mapped['type'] ?? '')))
            ->where('currency', strtoupper(trim((string) ($mapped['currency'] ?? ''))));

        if ($branchId === null) {
            $query->whereNull('branch_id');
        } else {
            $query->where('branch_id', $branchId);
        }

        return $query->first();
    }

    public function importRow(
        SharedOperationsService $operations,
        int $workspaceId,
        User $actor,
        array $mapped,
        ?object $duplicate,
        string $duplicatePolicy,
        string $idempotencyKey,
    ): array {
        return DB::transaction(function () use ($workspaceId, $actor, $mapped, $duplicatePolicy): array {
            $tenant = $this->currentTenant->require();
            $workspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspaceId)
                ->where('type', 'business')
                ->whereNull('archived_at')
                ->lockForUpdate()
                ->firstOrFail();

            $branchCode = filled($mapped['branch_code'] ?? null)
                ? trim((string) $mapped['branch_code'])
                : null;
            $branchId = $this->branchIdForCode(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $branchCode,
                true,
            );

            // Import must not create personal-account aliases or expose a
            // personal bank reference. Only explicit financial workflows may
            // establish shared-account identity.
            $query = FinancialAccount::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereRaw('LOWER(TRIM(name)) = ?', [Str::lower(trim((string) $mapped['name']))])
                ->where('type', trim((string) $mapped['type']))
                ->where('currency', strtoupper(trim((string) $mapped['currency'])));

            if ($branchId === null) {
                $query->whereNull('branch_id');
            } else {
                $query->where('branch_id', $branchId);
            }

            // Dry Run results can be stale; evaluate the duplicate policy
            // against the current locked Workspace state.
            $currentDuplicate = $query->lockForUpdate()->first();
            if ($currentDuplicate !== null) {
                if ($duplicatePolicy === 'skip') {
                    return [
                        'status' => 'skipped',
                        'resource_id' => (int) $currentDuplicate->getKey(),
                        'errors' => [],
                    ];
                }

                return [
                    'status' => 'rejected',
                    'resource_id' => null,
                    'errors' => [
                        'duplicate' => ['حساب مالی با همین نام، نوع، ارز و محدوده شعبه از قبل وجود دارد؛ تغییر حساب موجود از مسیر Import مجاز نیست.'],
                    ],
                ];
            }

            $account = $this->createAccount->execute($workspace, $actor, [
                'name' => trim((string) $mapped['name']),
                'type' => trim((string) $mapped['type']),
                'currency' => strtoupper(trim((string) $mapped['currency'])),
                'branch_id' => $branchId,
                // institution_name, reference_hint, shared_account_id and any
                // account-number value are intentionally excluded.
            ]);

            return [
                'status' => 'imported',
                'resource_id' => (int) $account->getKey(),
                'errors' => [],
            ];
        }, attempts: 1);
    }

    private function branchIdForCode(
        int $tenantId,
        int $workspaceId,
        ?string $branchCode,
        bool $lock = false,
    ): ?int {
        if ($branchCode === null) {
            return null;
        }

        $query = Branch::query()
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('code', $branchCode)
            ->where('status', 'active');

        if ($lock) {
            $query->lockForUpdate();
        }

        $branch = $query->first();
        if ($branch === null) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'branch_code' => ['شعبه پس از Dry Run غیرفعال یا از Workspace خارج شده است.'],
            ]);
        }

        return (int) $branch->getKey();
    }
}
