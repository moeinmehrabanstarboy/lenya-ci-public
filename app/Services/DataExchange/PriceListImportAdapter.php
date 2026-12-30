<?php

namespace App\Services\DataExchange;

use App\Models\User;
use App\Support\Operations\Decimal;
use App\Services\Operations\SharedOperationsService;
use App\Support\Financial\CurrencyPolicy;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PriceListImportAdapter implements BatchImportAdapter
{
    public function key(): string
    {
        return 'price_lists';
    }

    public function fields(): array
    {
        return [
            'source_reference' => 'شناسه فهرست در سامانه مبدأ',
            'name' => 'نام فهرست قیمت',
            'currency' => 'کد ارز ISO',
            'branch_code' => 'کد شعبه (اختیاری)',
            'valid_from' => 'شروع اعتبار (YYYY-MM-DD)',
            'valid_until' => 'پایان اعتبار (YYYY-MM-DD)',
            'product_sku' => 'SKU کالا یا خدمت',
            'unit_price' => 'قیمت واحد',
        ];
    }

    public function requiredFields(): array
    {
        return [
            'source_reference',
            'name',
            'currency',
            'product_sku',
            'unit_price',
        ];
    }

    public function groupKey(array $mapped): ?string
    {
        $reference = trim((string) ($mapped['source_reference'] ?? ''));

        if ($reference === '' || mb_strlen($reference) > 100) {
            return null;
        }

        return hash('sha256', $reference);
    }

    public function validateRow(array $mapped, int $tenantId, int $workspaceId): array
    {
        $errors = [];
        $reference = trim((string) ($mapped['source_reference'] ?? ''));
        if ($reference === '' || mb_strlen($reference) > 100) {
            $errors['source_reference'][] = 'شناسه فهرست مبدأ الزامی است و باید حداکثر ۱۰۰ نویسه باشد.';
        }

        $name = trim((string) ($mapped['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 150) {
            $errors['name'][] = 'نام فهرست قیمت الزامی است و باید حداکثر ۱۵۰ نویسه باشد.';
        }

        $currency = strtoupper(trim((string) ($mapped['currency'] ?? '')));
        try {
            app(CurrencyPolicy::class)->assertCurrency($currency);
        } catch (ValidationException) {
            $errors['currency'][] = 'کد ارز باید سه حرف بزرگ ISO باشد.';
        }

        $branchCode = trim((string) ($mapped['branch_code'] ?? ''));
        if ($branchCode !== '') {
            if (mb_strlen($branchCode) > 64) {
                $errors['branch_code'][] = 'کد شعبه نباید بیشتر از ۶۴ نویسه باشد.';
            } elseif (! DB::table('branches')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('code', $branchCode)
                ->where('status', 'active')
                ->exists()) {
                $errors['branch_code'][] = 'کد شعبه فعال و متعلق به همین Workspace پیدا نشد.';
            }
        }

        $validFrom = trim((string) ($mapped['valid_from'] ?? ''));
        $validUntil = trim((string) ($mapped['valid_until'] ?? ''));

        foreach (['valid_from' => $validFrom, 'valid_until' => $validUntil] as $field => $date) {
            if ($date === '') {
                continue;
            }

            $parsedDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1
                ? \DateTimeImmutable::createFromFormat('!Y-m-d', $date)
                : false;

            if (! $parsedDate || $parsedDate->format('Y-m-d') !== $date) {
                $errors[$field][] = 'تاریخ باید با قالب معتبر YYYY-MM-DD وارد شود.';
            }
        }

        if ($validFrom !== '' && $validUntil !== '' && $validUntil < $validFrom) {
            $errors['valid_until'][] = 'پایان اعتبار نمی‌تواند پیش از شروع اعتبار باشد.';
        }

        $sku = trim((string) ($mapped['product_sku'] ?? ''));
        if ($sku === '' || mb_strlen($sku) > 80) {
            $errors['product_sku'][] = 'SKU کالا یا خدمت الزامی و حداکثر ۸۰ نویسه است.';
        } elseif (! DB::table('operations_products')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('sku', $sku)
            ->where('status', 'active')
            ->exists()) {
            $errors['product_sku'][] = 'کالا یا خدمت فعال با این SKU در همین Workspace پیدا نشد.';
        }

        $price = trim((string) ($mapped['unit_price'] ?? ''));
        if (preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', $price) !== 1
            || preg_match('/[1-9]/', $price) !== 1) {
            $errors['unit_price'][] = 'قیمت واحد باید مثبت و حداکثر با چهار رقم اعشار باشد.';
        } elseif (preg_match('/^[A-Z]{3}$/', $currency) === 1) {
            try {
                $policy = app(CurrencyPolicy::class);
                $normalized = $policy->normalize($price, $policy->precision($currency));
                if (Decimal::compare($price, $normalized) !== 0) {
                    $errors['unit_price'][] = 'تعداد ارقام اعشار قیمت با دقت ارز '.$currency.' سازگار نیست.';
                }
            } catch (ValidationException) {
                $errors['unit_price'][] = 'قیمت واحد با سیاست دقت ارز انتخاب‌شده سازگار نیست.';
            }
        }

        return $errors;
    }

    public function validateGroup(array $rows, int $tenantId, int $workspaceId): array
    {
        if (! array_is_list($rows) || $rows === []) {
            return ['group' => ['گروه فهرست قیمت باید حداقل یک قلم داشته باشد.']];
        }

        if (count($rows) > 100) {
            return ['group' => ['هر فهرست قیمت حداکثر می‌تواند ۱۰۰ قلم داشته باشد.']];
        }

        $shared = [
            'source_reference' => static fn (array $row): string => trim((string) ($row['source_reference'] ?? '')),
            'name' => static fn (array $row): string => trim((string) ($row['name'] ?? '')),
            'currency' => static fn (array $row): string => strtoupper(trim((string) ($row['currency'] ?? ''))),
            'branch_code' => static fn (array $row): string => trim((string) ($row['branch_code'] ?? '')),
            'valid_from' => static fn (array $row): string => trim((string) ($row['valid_from'] ?? '')),
            'valid_until' => static fn (array $row): string => trim((string) ($row['valid_until'] ?? '')),
        ];

        foreach ($shared as $field => $normalize) {
            $expected = $normalize($rows[0]);
            foreach ($rows as $index => $row) {
                if ($normalize($row) !== $expected) {
                    return [
                        $field => ['مقدار '.$field.' باید در تمام اقلام یک فهرست قیمت یکسان باشد؛ اختلاف در قلم '.($index + 1).' پیدا شد.'],
                    ];
                }
            }
        }

        $seenSkus = [];
        foreach ($rows as $index => $row) {
            $sku = strtoupper(trim((string) ($row['product_sku'] ?? '')));
            if ($sku !== '' && isset($seenSkus[$sku])) {
                return [
                    'product_sku' => ['SKU تکراری در همین فهرست قیمت وجود دارد؛ قلم '.($index + 1).' را ادغام یا اصلاح کنید.'],
                ];
            }
            if ($sku !== '') {
                $seenSkus[$sku] = true;
            }
        }

        return [];
    }

    public function findDuplicate(int $tenantId, int $workspaceId, array $mapped): ?object
    {
        $reference = trim((string) ($mapped['source_reference'] ?? ''));
        if ($reference === '') {
            return null;
        }

        return DB::table('operations_price_lists')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('source_reference', $reference)
            ->first();
    }

    public function importGroup(
        SharedOperationsService $operations,
        int $workspaceId,
        User $actor,
        array $rows,
        ?object $duplicate,
        string $duplicatePolicy,
        string $idempotencyKey,
    ): array {
        $tenant = app(CurrentTenant::class)->require();
        $groupErrors = $this->validateGroup($rows, (int) $tenant->getKey(), $workspaceId);
        if ($groupErrors !== []) {
            throw ValidationException::withMessages($groupErrors);
        }

        $first = $rows[0];
        $sourceReference = trim((string) $first['source_reference']);
        $name = trim((string) $first['name']);
        $currency = app(CurrencyPolicy::class)->assertCurrency((string) $first['currency']);
        $branchCode = trim((string) ($first['branch_code'] ?? ''));
        $branchId = null;

        if ($branchCode !== '') {
            $branchId = DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('code', $branchCode)
                ->where('status', 'active')
                ->value('id');

            if ($branchId === null) {
                throw ValidationException::withMessages([
                    'branch_code' => 'شعبه هنگام پردازش تغییر کرده است؛ Dry Run را دوباره اجرا کنید.',
                ]);
            }
        }

        $validFrom = trim((string) ($first['valid_from'] ?? ''));
        $validUntil = trim((string) ($first['valid_until'] ?? ''));
        $validFrom = $validFrom === '' ? null : $validFrom;
        $validUntil = $validUntil === '' ? null : $validUntil;

        $productSkus = array_map(
            static fn (array $row): string => trim((string) $row['product_sku']),
            $rows,
        );
        $products = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->whereIn('sku', $productSkus)
            ->where('status', 'active')
            ->get(['id', 'sku'])
            ->keyBy('sku');

        if ($products->count() !== count($rows)) {
            throw ValidationException::withMessages([
                'product_sku' => 'یکی از کالاها در زمان پردازش تغییر کرده یا غیرفعال شده است؛ Dry Run را دوباره اجرا کنید.',
            ]);
        }

        // Serialize imports for a Workspace before re-checking the source reference.
        // The dry-run duplicate snapshot may be stale when another import created the
        // same source reference after validation but before this group is processed.
        $workspaceLock = DB::table('workspaces')
            ->where('tenant_id', $tenant->getKey())
            ->where('id', $workspaceId)
            ->lockForUpdate()
            ->first(['id']);

        if ($workspaceLock === null) {
            throw ValidationException::withMessages([
                'workspace' => 'فضای کاری در زمان پردازش Import در دسترس نیست.',
            ]);
        }

        $catalog = app(\App\Services\Operations\StoreCatalogExtensionService::class);

        $duplicate = DB::table('operations_price_lists')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('source_reference', $sourceReference)
            ->lockForUpdate()
            ->first();

        if ($duplicate !== null) {
            $sameHeader = (string) $duplicate->source_reference === $sourceReference
                && (string) $duplicate->name === $name
                && strtoupper((string) $duplicate->currency) === $currency
                && ($duplicate->branch_id === null ? null : (int) $duplicate->branch_id) === ($branchId === null ? null : (int) $branchId)
                && ($duplicate->valid_from ?? null) === $validFrom
                && ($duplicate->valid_until ?? null) === $validUntil;

            if (! $sameHeader || (string) $duplicate->status !== 'active') {
                return [
                    'status' => 'rejected',
                    'resource_id' => (int) $duplicate->id,
                    'errors' => ['duplicate' => ['فهرست موجود با همین شناسه مبدأ، اطلاعات سرآیند متفاوت یا وضعیت غیرفعال دارد؛ اصلاح خودکار سرآیند مجاز نیست.']],
                ];
            }

            if ($duplicatePolicy === 'skip') {
                return [
                    'status' => 'skipped',
                    'resource_id' => (int) $duplicate->id,
                    'errors' => [],
                ];
            }

            if ($duplicatePolicy !== 'update') {
                return [
                    'status' => 'rejected',
                    'resource_id' => (int) $duplicate->id,
                    'errors' => ['duplicate' => ['فهرست قیمت با همین شناسه مبدأ از قبل وجود دارد.']],
                ];
            }

            foreach ($rows as $row) {
                $product = $products->get(trim((string) $row['product_sku']));
                $catalog->setPriceListItem(
                    $workspaceId,
                    (int) $duplicate->id,
                    (int) $product->id,
                    $actor,
                    trim((string) $row['unit_price']),
                );
            }

            return [
                'status' => 'imported',
                'resource_id' => (int) $duplicate->id,
                'errors' => [],
            ];
        }

        $priceListId = $catalog->createPriceList($workspaceId, $actor, [
                'name' => $name,
                'currency' => $currency,
                'branch_id' => $branchId === null ? null : (int) $branchId,
                'valid_from' => $validFrom,
                'valid_until' => $validUntil,
                'source_reference' => $sourceReference,
                'idempotency_key' => hash('sha256', $idempotencyKey),
            ]);

        foreach ($rows as $row) {
            $product = $products->get(trim((string) $row['product_sku']));
            $catalog->setPriceListItem(
                $workspaceId,
                $priceListId,
                (int) $product->id,
                $actor,
                trim((string) $row['unit_price']),
            );
        }

        return [
            'status' => 'imported',
            'resource_id' => $priceListId,
            'errors' => [],
        ];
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
        $errors = ['group' => ['فهرست قیمت به‌صورت چندقلمی وارد می‌شود و باید شناسه مبدأ مشترک داشته باشد.']];

        return [
            'status' => 'rejected',
            'resource_id' => null,
            'errors' => $errors,
        ];
    }
}
