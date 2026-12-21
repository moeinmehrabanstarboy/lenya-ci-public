<?php

namespace App\Services\PlatformMissions;

use App\Models\User;
use App\Models\UserPointsLedger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PointsLedgerService
{
    public function balance(User $user): int
    {
        $lots = UserPointsLedger::query()
            ->where('user_id', $user->getKey())
            ->where('points_delta', '>', 0)
            ->where(function ($query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->withSum('allocations', 'points_delta')
            ->get();

        return max(0, $lots->sum(
            static fn (UserPointsLedger $lot): int => max(
                0,
                (int) $lot->points_delta + (int) ($lot->allocations_sum_points_delta ?? 0),
            ),
        ));
    }

    public function credit(
        User $user,
        int $points,
        string $reason,
        string $operationKey,
        string $sourceType,
        ?int $sourceId = null,
        ?User $actor = null,
        ?\DateTimeInterface $expiresAt = null,
        string $entryType = 'mission_award',
        array $metadata = [],
    ): UserPointsLedger {
        if ($expiresAt !== null && $expiresAt <= now()) {
            throw ValidationException::withMessages(['expires_at' => 'تاریخ انقضای امتیاز باید در آینده باشد.']);
        }

        if ($points < 1 || $operationKey === '' || $reason === '') {
            throw ValidationException::withMessages(['points' => 'مقدار امتیاز، شناسه عملیات و علت باید معتبر باشند.']);
        }

        return DB::transaction(function () use ($user, $points, $reason, $operationKey, $sourceType, $sourceId, $actor, $expiresAt, $entryType, $metadata): UserPointsLedger {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedUser->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot earn or spend platform points.');
            }
            $existing = UserPointsLedger::query()
                ->where('user_id', $lockedUser->getKey())
                ->where('operation_key', $operationKey)
                ->first();

            if ($existing) {
                $sameExpiry = ($existing->expires_at?->getTimestamp()) === ($expiresAt ? Carbon::instance($expiresAt)->getTimestamp() : null);
                abort_unless(
                    (int) $existing->points_delta === $points
                    && $existing->entry_type === $entryType
                    && $existing->source_type === $sourceType
                    && (($existing->source_id === null && $sourceId === null) || (int) $existing->source_id === $sourceId)
                    && $existing->reason === $reason
                    && $sameExpiry,
                    409,
                );

                return $existing;
            }

            if ($lockedUser->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot receive new platform points.');
            }

            return UserPointsLedger::query()->create([
                'user_id' => $lockedUser->getKey(),
                'entry_type' => $entryType,
                'points_delta' => $points,
                'balance_after' => $this->balance($lockedUser) + $points,
                'operation_key' => $operationKey,
                'idempotency_key' => $operationKey,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'actor_user_id' => $actor?->getKey(),
                'reason' => $reason,
                'metadata' => $metadata ?: null,
                'expires_at' => $expiresAt,
                'occurred_at' => now(),
            ]);
        }, 3);
    }

    /**
     * Consume expiring credit lots in FIFO expiry order. Each allocation is an
     * independent immutable row, tied to the original credit lot.
     *
     * @return Collection<int, UserPointsLedger>
     */
    public function debit(
        User $user,
        int $points,
        string $reason,
        string $operationKey,
        string $sourceType,
        ?int $sourceId = null,
        ?User $actor = null,
        string $entryType = 'manual_debit',
        array $metadata = [],
    ): Collection {
        if ($points < 1 || $operationKey === '' || $reason === '') {
            throw ValidationException::withMessages(['points' => 'مقدار امتیاز، شناسه عملیات و علت باید معتبر باشند.']);
        }

        return DB::transaction(function () use ($user, $points, $reason, $operationKey, $sourceType, $sourceId, $actor, $entryType, $metadata): Collection {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedUser->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot earn or spend platform points.');
            }
            $existing = UserPointsLedger::query()
                ->where('user_id', $lockedUser->getKey())
                ->where('operation_key', $operationKey)
                ->orderBy('id')
                ->get();

            if ($existing->isNotEmpty()) {
                abort_unless(
                    -1 * (int) $existing->sum('points_delta') === $points
                    && $existing->every(fn (UserPointsLedger $row): bool => $row->entry_type === $entryType
                        && $row->source_type === $sourceType
                        && (($row->source_id === null && $sourceId === null) || (int) $row->source_id === $sourceId)
                        && $row->reason === $reason),
                    409,
                );

                return $existing;
            }

            $balance = $this->balance($lockedUser);
            if ($balance < $points) {
                throw ValidationException::withMessages([
                    'points' => 'موجودی امتیاز برای انجام این عملیات کافی نیست.',
                ]);
            }

            $lots = UserPointsLedger::query()
                ->where('user_id', $lockedUser->getKey())
                ->where('points_delta', '>', 0)
                ->where(function ($query): void {
                    $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
                })
                ->withSum('allocations', 'points_delta')
                ->orderByRaw('CASE WHEN expires_at IS NULL THEN 1 ELSE 0 END')
                ->orderBy('expires_at')
                ->orderBy('occurred_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $remainingToSpend = $points;
            $entries = collect();

            foreach ($lots as $lot) {
                $lotBalance = max(
                    0,
                    (int) $lot->points_delta + (int) ($lot->allocations_sum_points_delta ?? 0),
                );
                if ($lotBalance === 0) {
                    continue;
                }

                $allocated = min($remainingToSpend, $lotBalance);
                $balance -= $allocated;
                $entries->push(UserPointsLedger::query()->create([
                    'user_id' => $lockedUser->getKey(),
                    'entry_type' => $entryType,
                    'points_delta' => -$allocated,
                    'balance_after' => $balance,
                    'operation_key' => $operationKey,
                    'idempotency_key' => $operationKey.':lot:'.$lot->getKey(),
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'source_ledger_id' => $lot->getKey(),
                    'actor_user_id' => $actor?->getKey(),
                    'reason' => $reason,
                    'metadata' => $metadata ?: null,
                    'expires_at' => null,
                    'occurred_at' => now(),
                ]));

                $remainingToSpend -= $allocated;
                if ($remainingToSpend === 0) {
                    break;
                }
            }

            if ($remainingToSpend > 0) {
                throw ValidationException::withMessages([
                    'points' => 'موجودی قابل استفاده تغییر کرده است؛ عملیات دوباره بررسی شود.',
                ]);
            }

            return $entries;
        }, 3);
    }

    public function expireDuePoints(int $limit = 500): int
    {
        $expiredCount = 0;
        $candidateIds = UserPointsLedger::query()
            ->where('points_delta', '>', 0)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->limit(max(1, min(2000, $limit)))
            ->pluck('id');

        foreach ($candidateIds as $candidateId) {
            $candidate = UserPointsLedger::query()->select(['id', 'user_id'])->find($candidateId);
            if (! $candidate) {
                continue;
            }

            DB::transaction(function () use ($candidate, &$expiredCount): void {
                // All balance mutations lock the user first. Keep the same lock order
                // here to avoid a user/lot deadlock with a concurrent redemption.
                $lockedUser = User::query()->whereKey($candidate->user_id)->lockForUpdate()->first();
                if (! $lockedUser) {
                    return;
                }

                $lot = UserPointsLedger::query()
                    ->whereKey($candidate->getKey())
                    ->where('user_id', $lockedUser->getKey())
                    ->lockForUpdate()
                    ->first();

                if (! $lot || $lot->expires_at === null || $lot->expires_at->isFuture()) {
                    return;
                }

                $operationKey = 'expiry:lot:'.$lot->getKey();
                $existing = UserPointsLedger::query()
                    ->where('user_id', $lockedUser->getKey())
                    ->where('operation_key', $operationKey)
                    ->exists();
                if ($existing) {
                    return;
                }

                $allocated = (int) UserPointsLedger::query()
                    ->where('source_ledger_id', $lot->getKey())
                    ->sum('points_delta');
                $remaining = max(0, (int) $lot->points_delta + $allocated);
                if ($remaining === 0) {
                    return;
                }

                UserPointsLedger::query()->create([
                    'user_id' => $lockedUser->getKey(),
                    'entry_type' => 'expiry',
                    'points_delta' => -$remaining,
                    'balance_after' => $this->balance($lockedUser),
                    'operation_key' => $operationKey,
                    'idempotency_key' => $operationKey,
                    'source_type' => 'points_lot',
                    'source_id' => $lot->getKey(),
                    'source_ledger_id' => $lot->getKey(),
                    'reason' => 'انقضای امتیاز بر اساس سیاست اعتبار ثبت‌شده',
                    'occurred_at' => now(),
                ]);

                $expiredCount++;
            }, 3);
        }

        return $expiredCount;
    }

    /**
     * @return Collection<int, UserPointsLedger>
     */
    public function history(User $user, int $limit = 100): Collection
    {
        return UserPointsLedger::query()
            ->where('user_id', $user->getKey())
            ->with('actor:id,name')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(max(1, min(250, $limit)))
            ->get();
    }
}
