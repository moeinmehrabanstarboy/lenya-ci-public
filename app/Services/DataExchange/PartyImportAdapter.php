<?php

namespace App\Services\DataExchange;

use App\Models\User;
use App\Services\Operations\SharedOperationsService;
use Illuminate\Support\Facades\DB;

final class PartyImportAdapter implements ImportAdapter
{
    public function key(): string
    {
        return 'parties';
    }

    public function fields(): array
    {
        return [
            'name' => 'نام',
            'code' => 'کد طرف‌حساب',
            'type' => 'نوع (customer/supplier/both)',
            'phone' => 'تلفن',
            'email' => 'ایمیل',
        ];
    }

    public function requiredFields(): array
    {
        return ['name', 'type'];
    }

    public function validateRow(array $mapped, int $tenantId, int $workspaceId): array
    {
        $errors = [];
        if (trim((string) ($mapped['name'] ?? '')) === '' || mb_strlen((string) $mapped['name']) > 180) {
            $errors['name'][] = 'نام طرف‌حساب الزامی است و باید حداکثر ۱۸۰ نویسه باشد.';
        }

        if (! in_array((string) ($mapped['type'] ?? ''), ['customer', 'supplier', 'both'], true)) {
            $errors['type'][] = 'نوع طرف‌حساب باید customer، supplier یا both باشد.';
        }

        if (filled($mapped['code'] ?? null) && mb_strlen((string) $mapped['code']) > 64) {
            $errors['code'][] = 'کد طرف‌حساب نباید بیشتر از ۶۴ نویسه باشد.';
        }

        if (filled($mapped['phone'] ?? null) && mb_strlen((string) $mapped['phone']) > 40) {
            $errors['phone'][] = 'شماره تماس نباید بیشتر از ۴۰ نویسه باشد.';
        }

        if (filled($mapped['email'] ?? null)
            && (mb_strlen((string) $mapped['email']) > 190 || filter_var($mapped['email'], FILTER_VALIDATE_EMAIL) === false)) {
            $errors['email'][] = 'نشانی ایمیل معتبر نیست.';
        }

        return $errors;
    }

    public function findDuplicate(int $tenantId, int $workspaceId, array $mapped): ?object
    {
        $query = DB::table('operations_parties')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId);

        if (filled($mapped['code'] ?? null)) {
            $query->where('code', trim((string) $mapped['code']));
        } else {
            $query->where('name', trim((string) $mapped['name']));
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
        $data = [
            'name' => trim((string) $mapped['name']),
            'code' => filled($mapped['code'] ?? null) ? trim((string) $mapped['code']) : null,
            'type' => (string) $mapped['type'],
            'phone' => filled($mapped['phone'] ?? null) ? trim((string) $mapped['phone']) : null,
            'email' => filled($mapped['email'] ?? null) ? trim((string) $mapped['email']) : null,
        ];

        if ($duplicate) {
            if ($duplicatePolicy === 'skip') {
                return ['status' => 'skipped', 'resource_id' => (int) $duplicate->id, 'errors' => []];
            }

            if ($duplicatePolicy !== 'update') {
                return ['status' => 'rejected', 'resource_id' => null, 'errors' => ['duplicate' => ['طرف‌حساب تکراری است.']]];
            }

            $operations->updateParty($workspaceId, (int) $duplicate->id, $actor, $data);

            return ['status' => 'imported', 'resource_id' => (int) $duplicate->id, 'errors' => []];
        }

        $id = $operations->storeParty($workspaceId, $actor, $data);

        return ['status' => 'imported', 'resource_id' => $id, 'errors' => []];
    }
}
