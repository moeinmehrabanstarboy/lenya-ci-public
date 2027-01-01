<?php

namespace Tests\Feature\PlatformMissions;

use App\Models\User;
use App\Models\UserPointsLedger;
use App\Services\PlatformMissions\PointsLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformMissionsAdminAdjustPointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_adjustments_are_atomic_and_idempotent_when_the_default_expiry_window_moves(): void
    {
        $admin = User::factory()->create();
        $user = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $url = '/admin/growth/missions/users/'.$user->getKey().'/points';
        $payload = [
            'points' => 100,
            'reason' => 'اصلاح موجودی حساب',
            'operation_key' => 'admin-adjust:retry-test-0001',
        ];

        $this->actingAs($admin)->post($url, $payload)->assertRedirect();

        $firstEntry = UserPointsLedger::query()
            ->where('user_id', $user->getKey())
            ->where('operation_key', $payload['operation_key'])
            ->firstOrFail();
        $firstExpiry = $firstEntry->expires_at?->getTimestamp();

        $this->travel(2)->days();
        $this->actingAs($admin)->post($url, $payload)->assertRedirect();

        $this->assertSame(100, app(PointsLedgerService::class)->balance($user));
        $this->assertSame(
            $firstExpiry,
            UserPointsLedger::query()
                ->where('user_id', $user->getKey())
                ->where('operation_key', $payload['operation_key'])
                ->firstOrFail()
                ->expires_at?->getTimestamp(),
        );
        $this->assertSame(
            1,
            UserPointsLedger::query()
                ->where('user_id', $user->getKey())
                ->where('operation_key', $payload['operation_key'])
                ->count(),
        );
        $this->assertDatabaseCount('platform_mission_audit_events', 1);

        $this->actingAs($admin)->post($url, [
            ...$payload,
            'points' => 150,
        ])->assertStatus(409);

        $this->assertSame(100, app(PointsLedgerService::class)->balance($user));
        $this->assertDatabaseCount('platform_mission_audit_events', 1);
    }

    public function test_admin_cannot_credit_a_disabled_account(): void
    {
        $admin = User::factory()->create();
        $user = User::factory()->create();
        $user->forceFill(['disabled_at' => now()])->save();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $this->actingAs($admin)
            ->post('/admin/growth/missions/users/'.$user->getKey().'/points', [
                'points' => 100,
                'reason' => 'اعتبار حساب غیرفعال',
                'operation_key' => 'admin-adjust:disabled-user-0001',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('user_points_ledger', [
            'user_id' => $user->getKey(),
            'operation_key' => 'admin-adjust:disabled-user-0001',
        ]);
        $this->assertDatabaseMissing('platform_mission_audit_events', [
            'subject_user_id' => $user->getKey(),
            'event_key' => 'points.manually_adjusted',
        ]);
    }

    public function test_admin_cannot_debit_a_disabled_account(): void
    {
        $admin = User::factory()->create();
        $user = User::factory()->create();
        $user->forceFill(['disabled_at' => now()])->save();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $this->actingAs($admin)
            ->post('/admin/growth/missions/users/'.$user->getKey().'/points', [
                'points' => -25,
                'reason' => 'کسر امتیاز حساب غیرفعال',
                'operation_key' => 'admin-adjust:disabled-debit-0001',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('user_points_ledger', [
            'user_id' => $user->getKey(),
            'operation_key' => 'admin-adjust:disabled-debit-0001',
        ]);
        $this->assertDatabaseMissing('platform_mission_audit_events', [
            'subject_user_id' => $user->getKey(),
            'event_key' => 'points.manually_adjusted',
        ]);
    }
}
