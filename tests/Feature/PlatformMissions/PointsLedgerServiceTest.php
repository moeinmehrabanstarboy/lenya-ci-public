<?php

namespace Tests\Feature\PlatformMissions;

use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Auth\Access\AuthorizationException;
use App\Models\UserPointsLedger;
use App\Services\PlatformMissions\PointsLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PointsLedgerServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_credit_is_idempotent_for_the_same_operation(): void
    {
        $user = User::factory()->create();
        $service = app(PointsLedgerService::class);

        $first = $service->credit($user, 100, 'پاداش آزمایشی', 'test:credit:1', 'test');
        $second = $service->credit($user, 100, 'پاداش آزمایشی', 'test:credit:1', 'test');

        $this->assertSame($first->getKey(), $second->getKey());
        $this->assertSame(100, $service->balance($user));
        $this->assertSame(1, UserPointsLedger::query()->where('user_id', $user->getKey())->count());
    }

    public function test_debit_consumes_the_earliest_expiring_lot_first(): void
    {
        $user = User::factory()->create();
        $service = app(PointsLedgerService::class);
        $now = now();

        $early = $service->credit($user, 100, 'اعتبار اول', 'test:lot:early', 'test', expiresAt: $now->copy()->addDays(5));
        $late = $service->credit($user, 200, 'اعتبار دوم', 'test:lot:late', 'test', expiresAt: $now->copy()->addDays(20));

        $service->debit($user, 150, 'مصرف آزمایشی', 'test:debit:1', 'test');

        $this->assertSame(0, (int) $early->fresh()->points_delta + (int) $early->allocations()->sum('points_delta'));
        $this->assertSame(150, (int) $late->fresh()->points_delta + (int) $late->allocations()->sum('points_delta'));
        $this->assertSame(150, $service->balance($user));
    }

    public function test_debit_rejects_spending_more_than_the_available_balance(): void
    {
        $user = User::factory()->create();
        $service = app(PointsLedgerService::class);
        $service->credit($user, 50, 'اعتبار آزمایشی', 'test:credit:2', 'test');

        try {
            $service->debit($user, 51, 'مصرف نامعتبر', 'test:debit:2', 'test');
            $this->fail('An overdraft must be rejected.');
        } catch (ValidationException) {
            $this->assertSame(50, $service->balance($user));
        }
    }

    public function test_expired_lots_are_not_in_the_available_balance_and_are_recorded_once(): void
    {
        $user = User::factory()->create();
        $service = app(PointsLedgerService::class);
        $lot = $service->credit($user, 75, 'اعتبار زمان‌دار', 'test:credit:expiry', 'test', expiresAt: now()->addDay());
        $service->credit($user, 50, 'اعتبار بدون انقضا', 'test:credit:permanent', 'test');

        $this->travel(2)->days();

        $this->assertSame(50, $service->balance($user));
        $this->assertSame(1, $service->expireDuePoints());
        $this->assertSame(0, $service->expireDuePoints());
        $this->assertDatabaseHas('user_points_ledger', [
            'user_id' => $user->getKey(),
            'source_ledger_id' => $lot->getKey(),
            'entry_type' => 'expiry',
            'points_delta' => -75,
            'balance_after' => 50,
        ]);
    }

    public function test_expiring_one_lot_preserves_the_balance_of_other_valid_lots(): void
    {
        $user = User::factory()->create();
        $service = app(PointsLedgerService::class);
        $expiredLot = $service->credit($user, 75, 'اعتبار کوتاه‌مدت', 'test:credit:short', 'test', expiresAt: now()->addDay());
        $validLot = $service->credit($user, 200, 'اعتبار بلندمدت', 'test:credit:long', 'test', expiresAt: now()->addDays(10));

        $this->travel(2)->days();
        $this->assertSame(1, $service->expireDuePoints());

        $this->assertSame(200, $service->balance($user));
        $this->assertDatabaseHas('user_points_ledger', [
            'user_id' => $user->getKey(),
            'source_ledger_id' => $expiredLot->getKey(),
            'entry_type' => 'expiry',
            'points_delta' => -75,
            'balance_after' => 200,
        ]);
        $this->assertSame(200, (int) $validLot->fresh()->points_delta + (int) $validLot->allocations()->sum('points_delta'));
    }

    public function test_reusing_a_debit_operation_key_with_different_parameters_is_rejected(): void
    {
        $user = User::factory()->create();
        $service = app(PointsLedgerService::class);
        $service->credit($user, 100, 'اعتبار آزمایشی', 'test:credit:3', 'test');
        $service->debit($user, 40, 'مصرف اول', 'test:debit:collision', 'reward', 1);

        $this->expectException(HttpException::class);
        $service->debit($user, 40, 'مصرف متفاوت', 'test:debit:collision', 'reward', 1);
    }

    public function test_expiring_points_reminders_skip_disabled_account_recipients(): void
    {
        Notification::fake();
        config([
            'platform_missions.timezone' => 'Asia/Tehran',
            'platform_missions.reminder_days' => [7],
        ]);

        $user = User::factory()->create();
        $expiresAt = now('Asia/Tehran')
            ->addDays(7)
            ->startOfDay()
            ->addHours(2)
            ->utc();

        app(PointsLedgerService::class)->credit(
            $user,
            40,
            'Expiring reminder test award',
            'test:expiring-reminder:disabled',
            'test',
            expiresAt: $expiresAt,
        );

        DB::table('users')
            ->where('id', $user->getKey())
            ->update(['disabled_at' => now()]);

        Artisan::call('platform-missions:notify-expiring-points', ['--limit' => 50]);

        $this->assertDatabaseMissing('user_points_expiry_reminders', [
            'user_id' => $user->getKey(),
        ]);
        Notification::assertNothingSent();
    }


    public function test_disabled_account_cannot_spend_points_even_with_a_stale_user_model(): void
    {
        $user = User::factory()->create();
        $service = app(PointsLedgerService::class);
        $service->credit($user, 20, 'Initial award', 'test:disabled:debit:credit', 'test');
        $staleUser = User::query()->findOrFail($user->getKey());

        $user->newQuery()
            ->whereKey($user->getKey())
            ->update(['disabled_at' => now()]);

        $this->expectException(AuthorizationException::class);
        $service->debit(
            $staleUser,
            5,
            'Disabled user spend',
            'test:disabled:debit:operation',
            'test',
        );
    }



    public function test_disabled_account_cannot_receive_new_points_but_existing_idempotent_credit_can_be_retried(): void
    {
        $user = User::factory()->create();
        $service = app(PointsLedgerService::class);

        $first = $service->credit(
            $user,
            75,
            'اولین پاداش',
            'test:disabled-credit:existing',
            'test',
        );

        $user->forceFill(['disabled_at' => now()])->save();

        $retry = $service->credit(
            $user,
            75,
            'اولین پاداش',
            'test:disabled-credit:existing',
            'test',
        );

        $this->assertSame($first->getKey(), $retry->getKey());

        try {
            $service->credit(
                $user,
                25,
                'پاداش جدید',
                'test:disabled-credit:new',
                'test',
            );
            $this->fail('A disabled account must not receive a new platform points credit.');
        } catch (AuthorizationException) {
            $this->assertSame(75, $service->balance($user));
            $this->assertDatabaseCount('user_points_ledger', 1);
        }
    }


}


}
