<?php

namespace App\Services\Growth;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use LogicException;

final class PlatformAdminAuthorization
{
    /**
     * Resolve the current platform administrator from persisted state.
     *
     * Mutations must request a row lock from inside their surrounding
     * transaction so account disablement cannot race the durable write.
     */
    public function assertEnabled(int|User $actor, bool $forUpdate = false): User
    {
        $userId = $actor instanceof User ? (int) $actor->getKey() : $actor;

        if ($forUpdate && DB::transactionLevel() < 1) {
            throw new LogicException('Platform-admin write authorization requires an active transaction.');
        }

        $query = User::query()->whereKey($userId);

        if ($forUpdate) {
            $query->lockForUpdate();
        }

        $user = $query->first();
        $allowlistedIds = array_map(
            static fn (mixed $id): int => (int) $id,
            (array) config('growth.platform_admin_ids', []),
        );

        if (
            ! $user
            || $user->disabled_at !== null
            || ! in_array((int) $user->getKey(), $allowlistedIds, true)
        ) {
            throw new AuthorizationException('An enabled allowlisted platform administrator is required.');
        }

        return $user;
    }
}
