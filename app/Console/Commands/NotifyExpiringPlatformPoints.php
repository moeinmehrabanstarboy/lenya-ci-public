<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\UserPointsLedger;
use App\Notifications\PlatformPointsExpiringSoon;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class NotifyExpiringPlatformPoints extends Command
{
    protected $signature = 'platform-missions:notify-expiring-points {--limit=1000}';

    protected $description = 'Notify users before eligible platform points lots expire';

    public function handle(): int
    {
        $timezone = (string) config('platform_missions.timezone', 'Asia/Tehran');
        $reminderDays = collect(config('platform_missions.reminder_days', [7, 1]))
            ->map(static fn ($days): int => (int) $days)
            ->filter(static fn (int $days): bool => $days > 0 && $days <= 30)
            ->unique()
            ->sortDesc()
            ->values();

        $limit = max(1, min(5000, (int) $this->option('limit')));
        $sent = 0;

        foreach ($reminderDays as $days) {
            $windowStart = Carbon::now($timezone)->addDays($days)->startOfDay()->utc();
            $windowEnd = Carbon::now($timezone)->addDays($days)->endOfDay()->utc();

            $lotIds = UserPointsLedger::query()
                ->where('points_delta', '>', 0)
                ->whereNotNull('expires_at')
                ->whereBetween('expires_at', [$windowStart, $windowEnd])
                ->orderBy('expires_at')
                ->limit($limit)
                ->pluck('id');

            foreach ($lotIds as $lotId) {
                $candidateUserId = UserPointsLedger::query()
                    ->whereKey($lotId)
                    ->value('user_id');

                if ($candidateUserId === null) {
                    continue;
                }

                $wasSent = DB::transaction(function () use ($lotId, $days, $candidateUserId): bool {
                    // Follow the points ledger's user -> ledger lock order so
                    // account disable cannot race a reminder delivery.
                    $user = User::query()
                        ->whereKey($candidateUserId)
                        ->lockForUpdate()
                        ->first();

                    if (! $user || $user->disabled_at !== null) {
                        return false;
                    }

                    $lot = UserPointsLedger::query()
                        ->whereKey($lotId)
                        ->where('user_id', $user->getKey())
                        ->lockForUpdate()
                        ->first();

                    if (! $lot || $lot->expires_at === null || ! $lot->expires_at->isFuture()) {
                        return false;
                    }

                    $alreadySent = DB::table('user_points_expiry_reminders')
                        ->where('source_ledger_id', $lot->getKey())
                        ->where('reminder_days', $days)
                        ->exists();

                    if ($alreadySent) {
                        return false;
                    }

                    $remaining = max(
                        0,
                        (int) $lot->points_delta + (int) $lot->allocations()->sum('points_delta'),
                    );
                    if ($remaining === 0) {
                        return false;
                    }

                    $notifiedAt = now();
                    DB::table('user_points_expiry_reminders')->insert([
                        'user_id' => $user->getKey(),
                        'source_ledger_id' => $lot->getKey(),
                        'reminder_days' => $days,
                        'points_remaining_snapshot' => $remaining,
                        'expires_at' => $lot->expires_at,
                        'notified_at' => $notifiedAt,
                        'created_at' => $notifiedAt,
                        'updated_at' => $notifiedAt,
                    ]);

                    $user->notify(new PlatformPointsExpiringSoon(
                        (int) $lot->getKey(),
                        $remaining,
                        $days,
                        $lot->expires_at->toIso8601String(),
                    ));

                    return true;
                }, 3);

                if ($wasSent) {
                    $sent++;
                }
            }
        }

        $this->info("Sent {$sent} platform points expiry reminder(s).");

        return self::SUCCESS;
    }
}
