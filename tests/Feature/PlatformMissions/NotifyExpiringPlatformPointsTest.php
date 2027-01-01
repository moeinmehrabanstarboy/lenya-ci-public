<?php

namespace Tests\Feature\PlatformMissions;

use App\Models\User;
use App\Notifications\PlatformPointsExpiringSoon;
use App\Services\PlatformMissions\PointsLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class NotifyExpiringPlatformPointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_points_expiry_reminder_is_sent_once_per_lot_and_period(): void
    {
        $timezone = config('platform_missions.timezone', 'Asia/Tehran');
        Carbon::setTestNow(Carbon::parse('2026-12-17 08:00:00', $timezone));

        try {
            $user = User::factory()->create();
            $points = app(PointsLedgerService::class);
            $expiresAt = Carbon::now($timezone)->addDays(7)->setTime(12, 0)->utc();

            $lot = $points->credit(
                $user,
                100,
                'امتیاز مأموریت آزمایشی',
                'test:expiry-reminder:credit',
                'test',
                expiresAt: $expiresAt,
            );

            $this->artisan('platform-missions:notify-expiring-points')->assertExitCode(0);
            $this->artisan('platform-missions:notify-expiring-points')->assertExitCode(0);

            $this->assertSame(1, $user->notifications()
                ->where('type', PlatformPointsExpiringSoon::class)
                ->count());
            $this->assertDatabaseHas('user_points_expiry_reminders', [
                'user_id' => $user->getKey(),
                'source_ledger_id' => $lot->getKey(),
                'reminder_days' => 7,
                'points_remaining_snapshot' => 100,
            ]);

            $this->travel(6)->days();
            $points->debit($user, 40, 'مصرف بخشی از امتیازها', 'test:expiry-reminder:debit', 'test');
            $this->artisan('platform-missions:notify-expiring-points')->assertExitCode(0);

            $latest = $user->notifications()
                ->where('type', PlatformPointsExpiringSoon::class)
                ->latest()
                ->first();

            $this->assertSame(2, $user->notifications()
                ->where('type', PlatformPointsExpiringSoon::class)
                ->count());
            $this->assertSame(60, (int) $latest->data['points']);
            $this->assertSame(1, (int) $latest->data['reminder_days']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_fully_spent_lots_do_not_generate_reminders(): void
    {
        $timezone = config('platform_missions.timezone', 'Asia/Tehran');
        Carbon::setTestNow(Carbon::parse('2026-12-17 08:00:00', $timezone));

        try {
            $user = User::factory()->create();
            $points = app(PointsLedgerService::class);
            $lot = $points->credit(
                $user,
                50,
                'امتیاز قابل مصرف',
                'test:expiry-reminder:empty-credit',
                'test',
                expiresAt: Carbon::now($timezone)->addDays(7)->setTime(12, 0)->utc(),
            );

            $points->debit($user, 50, 'مصرف کامل', 'test:expiry-reminder:empty-debit', 'test');
            $this->artisan('platform-missions:notify-expiring-points')->assertExitCode(0);

            $this->assertSame(0, $user->notifications()
                ->where('type', PlatformPointsExpiringSoon::class)
                ->count());
            $this->assertDatabaseMissing('user_points_expiry_reminders', [
                'source_ledger_id' => $lot->getKey(),
            ]);
        } finally {
            Carbon::setTestNow();
        }
    }
}
