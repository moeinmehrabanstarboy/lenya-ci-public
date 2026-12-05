<?php

namespace App\Services\DataExchange;

use App\Models\User;
use App\Services\Loyalty\LoyaltyService;
use App\Services\Operations\SharedOperationsService;
use Illuminate\Support\Facades\DB;

final class LoyaltyMemberImportAdapter implements ImportAdapter
{
    public function __construct(private readonly LoyaltyService $loyalty) {}

    public function key(): string
    {
        return 'loyalty_members';
    }

    public function fields(): array
    {
        return [
            'party_id' => 'شناسه مشتری فعال در همین Workspace',
        ];
    }

    public function requiredFields(): array
    {
        return ['party_id'];
    }

    public function validateRow(array $mapped, int $tenantId, int $workspaceId): array
    {
        $partyId = filter_var($mapped['party_id'] ?? null, FILTER_VALIDATE_INT);
        if ($partyId === false || $partyId < 1) {
            return ['party_id' => ['شناسه مشتری باید یک عدد صحیح مثبت باشد.']];
        }

        $partyExists = DB::table('operations_parties')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('id', $partyId)
            ->where('status', 'active')
            ->whereIn('type', ['customer', 'both'])
            ->exists();

        if (! $partyExists) {
            return ['party_id' => ['مشتری فعال با این شناسه در همین Workspace پیدا نشد.']];
        }

        return [];
    }

    public function findDuplicate(int $tenantId, int $workspaceId, array $mapped): ?object
    {
        $partyId = filter_var($mapped['party_id'] ?? null, FILTER_VALIDATE_INT);
        if ($partyId === false || $partyId < 1) {
            return null;
        }

        return DB::table('loyalty_memberships')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('party_id', $partyId)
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
        $partyId = (int) $mapped['party_id'];

        if ($duplicate !== null && $duplicatePolicy === 'skip') {
            return ['status' => 'skipped', 'resource_id' => (int) $duplicate->id, 'errors' => []];
        }

        if ($duplicate !== null && $duplicatePolicy === 'reject') {
            return [
                'status' => 'rejected',
                'resource_id' => null,
                'errors' => ['duplicate' => ['این مشتری از قبل عضو باشگاه است.']],
            ];
        }

        if ($duplicate !== null && $duplicatePolicy === 'update' && $duplicate->status === 'active') {
            return ['status' => 'skipped', 'resource_id' => (int) $duplicate->id, 'errors' => []];
        }

        // enroll() is idempotent for existing memberships and reactivates an
        // inactive membership without resetting its points or ledger history.
        $membershipId = $this->loyalty->enroll($workspaceId, $partyId, $actor);

        return ['status' => 'imported', 'resource_id' => $membershipId, 'errors' => []];
    }
}
