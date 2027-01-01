<?php

namespace App\Services\DataExchange;

use App\Models\Branch;
use App\Models\FixedAsset;
use App\Models\User;
use App\Models\Workspace;
use App\Services\FixedAssets\WorkspaceFixedAssetService;
use App\Services\Operations\SharedOperationsService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FixedAssetImportAdapter implements ImportAdapter, PermissionAwareImportAdapter
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceFixedAssetService $fixedAssets,
    ) {}

    public function requiredPermission(): string
    {
        return 'finance.manage';
    }

    public function key(): string
    {
        return 'fixed_assets';
    }

    public function fields(): array
    {
        return [
            'asset_code' => 'شناسه دارایی در Lenya',
            'name' => 'نام دارایی',
            'category' => 'دسته دارایی',
            'manufacturer' => 'سازنده (اختیاری)',
            'model' => 'مدل (اختیاری)',
            'serial_number' => 'شماره سریال (اختیاری)',
            'acquired_on' => 'تاریخ تحصیل (YYYY-MM-DD)',
            'acquisition_cost' => 'بهای تحصیل',
            'currency' => 'ارز سه‌حرفی',
            'source_reference' => 'مرجع سامانه مبدأ (اختیاری)',
            'branch_code' => 'کد شعبه (اختیاری)',
            'location' => 'محل استقرار (اختیاری)',
        ];
    }

    public function requiredFields(): array
    {
        return ['asset_code', 'name', 'category', 'acquired_on', 'acquisition_cost', 'currency'];
    }

    public function validateRow(array $mapped, int $tenantId, int $workspaceId): array
    {
        $errors = [];
        $assetCode = strtoupper(trim((string) ($mapped['asset_code'] ?? '')));
        $name = trim((string) ($mapped['name'] ?? ''));
        $category = trim((string) ($mapped['category'] ?? ''));
        $currency = strtoupper(trim((string) ($mapped['currency'] ?? '')));
        $amount = trim((string) ($mapped['acquisition_cost'] ?? ''));
        $date = trim((string) ($mapped['acquired_on'] ?? ''));

        if (preg_match('/^[A-Z0-9][A-Z0-9._\/-]{0,63}$/D', $assetCode) !== 1) {
            $errors['asset_code'][] = 'شناسه دارایی فقط می‌تواند شامل حروف لاتین، عدد و . _ / - باشد.';
        }

        if ($name === '' || mb_strlen($name) > 160) {
            $errors['name'][] = 'نام دارایی الزامی و حداکثر ۱۶۰ نویسه است.';
        }

        if ($category === '' || mb_strlen($category) > 100) {
            $errors['category'][] = 'دسته دارایی الزامی و حداکثر ۱۰۰ نویسه است.';
        }

        foreach ([
            'manufacturer' => 120,
            'model' => 120,
            'serial_number' => 120,
            'source_reference' => 150,
            'location' => 160,
        ] as $field => $maxLength) {
            if (filled($mapped[$field] ?? null) && mb_strlen(trim((string) $mapped[$field])) > $maxLength) {
                $errors[$field][] = "مقدار این فیلد نباید بیشتر از {$maxLength} نویسه باشد.";
            }
        }

        if (preg_match('/^[A-Z]{3}$/D', $currency) !== 1) {
            $errors['currency'][] = 'واحد پول باید کد سه‌حرفی معتبر باشد.';
        }

        if (preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/D', $amount) !== 1) {
            $errors['acquisition_cost'][] = 'بهای تحصیل باید عدد غیرمنفی با حداکثر چهار رقم اعشار باشد.';
        }

        if ($this->validDate($date) === null) {
            $errors['acquired_on'][] = 'تاریخ تحصیل باید یک تاریخ واقعی با قالب YYYY-MM-DD باشد.';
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
            ->exists()) {
            $errors['workspace'][] = 'فضای کاری واردشده متعلق به این Tenant نیست.';
        }

        return $errors;
    }

    public function findDuplicate(int $tenantId, int $workspaceId, array $mapped): ?object
    {
        return DB::table('fixed_assets')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('asset_code', strtoupper(trim((string) ($mapped['asset_code'] ?? ''))))
            ->first();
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
                ->lockForUpdate()
                ->firstOrFail();

            $assetCode = strtoupper(trim((string) $mapped['asset_code']));
            $currentDuplicate = FixedAsset::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('asset_code', $assetCode)
                ->lockForUpdate()
                ->first();

            // A Dry Run duplicate result is advisory. Recheck under the
            // Workspace lock and never overwrite an existing asset history.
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
                        'duplicate' => ['شناسه دارایی از قبل وجود دارد؛ به‌روزرسانی رکورد دارایی از مسیر Import مجاز نیست.'],
                    ],
                ];
            }

            $branchCode = filled($mapped['branch_code'] ?? null)
                ? trim((string) $mapped['branch_code'])
                : null;
            $branchId = $this->branchIdForCode(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $branchCode,
            );

            $asset = $this->fixedAssets->create($workspace, $actor, [
                'asset_code' => $assetCode,
                'name' => trim((string) $mapped['name']),
                'category' => trim((string) $mapped['category']),
                'manufacturer' => $mapped['manufacturer'] ?? null,
                'model' => $mapped['model'] ?? null,
                'serial_number' => $mapped['serial_number'] ?? null,
                'acquired_on' => trim((string) $mapped['acquired_on']),
                'acquisition_cost' => trim((string) $mapped['acquisition_cost']),
                'currency' => strtoupper(trim((string) $mapped['currency'])),
                'source_reference' => $mapped['source_reference'] ?? null,
                'branch_id' => $branchId,
                'location' => $mapped['location'] ?? null,
            ]);

            return [
                'status' => 'imported',
                'resource_id' => (int) $asset->getKey(),
                'errors' => [],
            ];
        }, attempts: 1);
    }

    private function branchIdForCode(int $tenantId, int $workspaceId, ?string $branchCode): ?int
    {
        if ($branchCode === null) {
            return null;
        }

        $branch = Branch::query()
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('code', $branchCode)
            ->where('status', 'active')
            ->lockForUpdate()
            ->first();

        if ($branch === null) {
            throw ValidationException::withMessages([
                'branch_code' => ['کد شعبه دیگر فعال یا متعلق به همین Workspace نیست.'],
            ]);
        }

        return (int) $branch->getKey();
    }

    private function validDate(string $value): ?string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }
}
