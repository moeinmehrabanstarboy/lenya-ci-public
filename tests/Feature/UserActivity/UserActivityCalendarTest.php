<?php

namespace Tests\Feature\UserActivity;

use App\Models\Plan;
use App\Models\User;
use App\Models\Tenant;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserActivityCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_successful_domain_audit_event_is_recorded_with_its_local_date_snapshot(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $owner->forceFill(['activity_timezone' => 'Europe/Berlin'])->save();

        $instant = CarbonImmutable::parse('2026-12-18 23:30:00', 'UTC');
        Carbon::setTestNow($instant);
        CarbonImmutable::setTestNow($instant);

        try {
            app(RecordAuditEvent::class)->execute(
                $tenant,
                $workspace,
                $owner,
                'workspace.updated',
                (int) $workspace->getKey(),
                ['changed_fields' => ['name']],
            );
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }

        $this->assertDatabaseHas('user_activity_events', [
            'user_id' => $owner->getKey(),
            'event_key' => 'workspace.updated',
            'timezone' => 'Europe/Berlin',
            'activity_date' => '2026-12-19',
        ]);

        $activity = DB::table('user_activity_events')
            ->where('user_id', $owner->getKey())
            ->first();

        $this->assertNotNull($activity);
        $this->assertSame(64, strlen($activity->dedupe_key));
        $this->assertNotNull($activity->source_audit_event_id);
    }

    public function test_actorless_and_non_action_audit_events_do_not_create_activity_days(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();

        app(RecordAuditEvent::class)->execute(
            $tenant,
            $workspace,
            null,
            'workspace.updated',
            (int) $workspace->getKey(),
            ['changed_fields' => ['name']],
        );

        app(RecordAuditEvent::class)->execute(
            $tenant,
            $workspace,
            $owner,
            'tenant.switched',
            (int) $tenant->getKey(),
        );

        $this->assertDatabaseCount('user_activity_events', 0);
        $this->assertDatabaseHas('audit_events', [
            'actor_user_id' => null,
            'event_key' => 'workspace.updated',
            'subject_id' => $workspace->getKey(),
        ]);
    }

    public function test_repeated_same_action_in_the_same_second_does_not_duplicate_activity(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $instant = CarbonImmutable::parse('2026-12-18 10:15:00', 'UTC');
        Carbon::setTestNow($instant);
        CarbonImmutable::setTestNow($instant);

        try {
            foreach ([1, 2] as $attempt) {
                app(RecordAuditEvent::class)->execute(
                    $tenant,
                    $workspace,
                    $owner,
                    'workspace.updated',
                    (int) $workspace->getKey(),
                    ['changed_fields' => ['name']],
                );
            }
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }

        $this->assertSame(
            2,
            DB::table('audit_events')
                ->where('event_key', 'workspace.updated')
                ->where('subject_id', $workspace->getKey())
                ->count(),
        );
        $this->assertSame(
            1,
            DB::table('user_activity_events')
                ->where('user_id', $owner->getKey())
                ->where('event_key', 'workspace.updated')
                ->count(),
        );
    }

    public function test_calendar_api_and_day_details_only_return_the_authenticated_users_activity(): void
    {
        [$ownerA, $tenantA, $workspaceA] = $this->createWorkspace();
        [$ownerB, $tenantB, $workspaceB] = $this->createWorkspace();

        $instant = CarbonImmutable::parse('2026-12-18 12:00:00', 'UTC');
        Carbon::setTestNow($instant);
        CarbonImmutable::setTestNow($instant);

        try {
            app(RecordAuditEvent::class)->execute(
                $tenantA,
                $workspaceA,
                $ownerA,
                'workspace.updated',
                (int) $workspaceA->getKey(),
                ['changed_fields' => ['name']],
            );
            app(RecordAuditEvent::class)->execute(
                $tenantB,
                $workspaceB,
                $ownerB,
                'financial.transaction.recorded',
                $this->createLedgerSubject($tenantB, $workspaceB, $ownerB),
                ['type' => 'income', 'currency' => 'EUR'],
            );
        } finally {
            Carbon::setTestNow($instant);
            CarbonImmutable::setTestNow($instant);
        }

        $calendar = $this->actingAs($ownerA)->getJson(
            '/dashboard/activity?from=2026-12-18&to=2026-12-18',
        );

        $calendar->assertOk()
            ->assertJsonPath('summary.activeDays', 1)
            ->assertJsonPath('summary.totalActivities', 1)
            ->assertJsonPath('summary.currentStreak', 1)
            ->assertJsonPath('summary.longestStreak', 1)
            ->assertJsonPath('summary.currentMonthActivities', 1)
            ->assertJsonPath('summary.activeDayPercentage', 100)
            ->assertJsonCount(1, 'days')
            ->assertJsonPath('days.0.count', 1)
            ->assertJsonPath('days.0.types.0.key', 'workspace.updated');

        $details = $this->getJson('/dashboard/activity/day?date=2026-12-18');

        $details->assertOk()
            ->assertJsonCount(1, 'events')
            ->assertJsonPath('events.0.type', 'workspace.updated')
            ->assertJsonMissingPath('events.0.sourceAuditEventId')
            ->assertJsonMissingPath('events.0.subjectId');

        $this->assertSame(
            1,
            DB::table('user_activity_events')
                ->where('user_id', $ownerA->getKey())
                ->count(),
        );
    }

    public function test_calendar_api_requires_authentication(): void
    {
        $this->getJson('/dashboard/activity')->assertUnauthorized();
        $this->getJson('/dashboard/activity/day?date=2026-12-18')->assertUnauthorized();
    }

    public function test_user_can_update_only_their_own_valid_timezone_preference(): void
    {
        [$owner] = $this->createWorkspace();

        $this->actingAs($owner)
            ->from('/dashboard')
            ->patch('/dashboard/activity/timezone', ['timezone' => 'Europe/Berlin'])
            ->assertRedirect('/dashboard');

        $this->assertDatabaseHas('users', [
            'id' => $owner->getKey(),
            'activity_timezone' => 'Europe/Berlin',
        ]);

        $this->actingAs($owner)
            ->from('/dashboard')
            ->patch('/dashboard/activity/timezone', ['timezone' => 'not/a-real-zone'])
            ->assertSessionHasErrors('timezone');
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function createWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای آزمایشی'],
            [
                'name' => 'سازمان آزمایشی',
                'business_type' => 'retail',
            ],
        );

        return [$owner, $tenant, $workspace];
    }

    private function createLedgerSubject(Tenant $tenant, Workspace $workspace, User $actor): int
    {
        $accountId = (int) DB::table('financial_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('id');

        if ($accountId < 1) {
            $accountId = (int) DB::table('financial_accounts')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'name' => 'آزمایشی',
                'type' => 'cash',
                'currency' => 'EUR',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $entryId = (int) DB::table('ledger_entries')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'account_id' => $accountId,
            'entry_type' => 'income',
            'amount' => '1.00',
            'currency' => 'EUR',
            'description' => 'Test entry',
            'created_by' => $actor->getKey(),
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $entryId;
    }
}
