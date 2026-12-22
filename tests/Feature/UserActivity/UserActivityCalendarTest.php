<?php

namespace Tests\Feature\UserActivity;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\UserActivity\BuildUserActivityCalendar;
use App\Services\UserActivity\RecordUserActivityEvent;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\UserPreferences\UserPreferenceService;
use App\Support\Calendar\LocaleCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserActivityCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_calendar_service_rejects_disabled_and_inactive_tenant_users(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $calendar = app(BuildUserActivityCalendar::class);
        $from = CarbonImmutable::parse('2026-12-01', 'UTC');
        $to = CarbonImmutable::parse('2026-12-21', 'UTC');

        $calendar->execute(
            $owner,
            (int) $tenant->getKey(),
            $from,
            $to,
            'UTC',
        );

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        try {
            $calendar->execute($owner, (int) $tenant->getKey(), $from, $to, 'UTC');
            $this->fail('A disabled account must not read activity calendar data.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('users', [
                'id' => $owner->getKey(),
            ]);
        }

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => null]);
        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        $this->expectException(AuthorizationException::class);
        $calendar->execute($owner, (int) $tenant->getKey(), $from, $to, 'UTC');
    }

    public function test_a_successful_domain_audit_event_is_recorded_with_its_local_date_snapshot(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $this->clearActivity($owner);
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

        $activity = DB::table('user_activity_events')
            ->where('user_id', $owner->getKey())
            ->where('event_key', 'workspace.updated')
            ->first();

        $this->assertNotNull($activity);
        $this->assertSame('Europe/Berlin', $activity->timezone);
        $this->assertSame('2026-12-19', $activity->activity_date);
        $this->assertSame(64, strlen($activity->dedupe_key));
        $this->assertNotNull($activity->source_audit_event_id);

        $this->actingAs($owner)
            ->getJson('/dashboard/activity/day?date=2026-12-19')
            ->assertOk()
            ->assertJsonPath('events.0.timezone', 'Europe/Berlin')
            ->assertJsonPath('events.0.occurredAt', '2026-12-19T00:30:00+01:00');

        $owner->forceFill(['activity_timezone' => 'America/Los_Angeles'])->save();

        $this->assertDatabaseHas('user_activity_events', [
            'id' => $activity->id,
            'timezone' => 'Europe/Berlin',
            'activity_date' => '2026-12-19',
        ]);
    }

    public function test_actorless_and_non_action_audit_events_do_not_create_activity_days(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $this->clearActivity($owner);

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

        $this->assertDatabaseMissing('user_activity_events', [
            'user_id' => $owner->getKey(),
            'event_key' => 'workspace.updated',
        ]);
        $this->assertDatabaseMissing('user_activity_events', [
            'user_id' => $owner->getKey(),
            'event_key' => 'tenant.switched',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'actor_user_id' => null,
            'event_key' => 'workspace.updated',
            'subject_id' => $workspace->getKey(),
        ]);
    }

    public function test_repeated_same_action_in_the_same_second_does_not_duplicate_activity(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $this->clearActivity($owner);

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
        $this->clearActivity($ownerA, $ownerB);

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
                'workspace.updated',
                (int) $workspaceB->getKey(),
                ['changed_fields' => ['name']],
            );

            $calendar = $this->actingAs($ownerA)->getJson(
                '/dashboard/activity?from=2026-12-18&to=2026-12-18',
            );

            $calendar->assertOk()
                ->assertHeader('Cache-Control', 'no-store, private')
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
                ->assertHeader('Cache-Control', 'no-store, private')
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
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }
    }

    public function test_range_percentage_counts_local_calendar_days_across_daylight_saving_transition(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $this->clearActivity($owner);
        $owner->forceFill(['activity_timezone' => 'Europe/Berlin'])->save();

        $eventAt = CarbonImmutable::parse('2026-03-28 12:00:00', 'UTC');
        Carbon::setTestNow($eventAt);
        CarbonImmutable::setTestNow($eventAt);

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

        $reportAt = CarbonImmutable::parse('2026-03-29 12:00:00', 'UTC');
        Carbon::setTestNow($reportAt);
        CarbonImmutable::setTestNow($reportAt);

        try {
            $this->actingAs($owner)
                ->getJson('/dashboard/activity?from=2026-03-28&to=2026-03-29')
                ->assertOk()
                ->assertJsonPath('summary.rangeDays', 2)
                ->assertJsonPath('summary.activeDays', 1)
                ->assertJsonPath('summary.activeDayPercentage', 50);
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }
    }

    public function test_failed_and_rejected_domain_outcomes_never_create_activity_events(): void
    {
        $owner = User::factory()->create();
        $recorder = app(RecordUserActivityEvent::class);

        foreach ([
            'workspace.ownership_transfer.expired',
            'workspace.invitation.delivery_failed',
            'subscription.expired',
            'projects.document.integrity_failed',
            'branch.operation_transfer.rejected',
            'tax_invoice.profile.rejected',
            'payroll.run.correction.rejected',
            'projects.progress.rejected',
        ] as $eventKey) {
            $recorder->execute(
                $owner,
                1,
                1,
                $eventKey,
                'Workspace',
                1,
                now(),
            );
        }

        $this->assertDatabaseCount('user_activity_events', 0);
    }

    public function test_activity_history_is_scoped_to_the_active_tenant_for_multi_tenant_users(): void
    {
        [$owner, $tenantA, $workspaceA] = $this->createWorkspace();
        [$tenantOwnerB, $tenantB, $workspaceB] = $this->createWorkspace();

        $tenantB->users()->attach($owner->getKey(), ['role' => 'member']);
        $workspaceB->users()->attach($owner->getKey(), [
            'tenant_id' => $tenantB->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        $this->clearActivity($owner);

        $instant = CarbonImmutable::parse('2026-12-18 12:00:00', 'UTC');
        Carbon::setTestNow($instant);
        CarbonImmutable::setTestNow($instant);

        try {
            app(RecordAuditEvent::class)->execute(
                $tenantA,
                $workspaceA,
                $owner,
                'workspace.updated',
                (int) $workspaceA->getKey(),
                ['changed_fields' => ['name']],
            );
            app(RecordAuditEvent::class)->execute(
                $tenantB,
                $workspaceB,
                $owner,
                'workspace.updated',
                (int) $workspaceB->getKey(),
                ['changed_fields' => ['name']],
            );

            $this->actingAs($owner)
                ->withSession(['current_tenant_id' => $tenantA->getKey()])
                ->getJson('/dashboard/activity?from=2026-12-18&to=2026-12-18')
                ->assertOk()
                ->assertJsonPath('summary.totalActivities', 1)
                ->assertJsonPath('summary.activeDays', 1)
                ->assertJsonCount(1, 'days');

            $this->actingAs($owner)
                ->withSession(['current_tenant_id' => $tenantA->getKey()])
                ->getJson('/dashboard/activity/day?date=2026-12-18')
                ->assertOk()
                ->assertJsonCount(1, 'events');

            $this->actingAs($owner)
                ->withSession(['current_tenant_id' => $tenantB->getKey()])
                ->getJson('/dashboard/activity?from=2026-12-18&to=2026-12-18')
                ->assertOk()
                ->assertJsonPath('summary.totalActivities', 1)
                ->assertJsonPath('summary.activeDays', 1)
                ->assertJsonCount(1, 'days');

            $this->actingAs($owner)
                ->withSession(['current_tenant_id' => $tenantB->getKey()])
                ->getJson('/dashboard/activity/day?date=2026-12-18')
                ->assertOk()
                ->assertJsonCount(1, 'events');
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }
    }

    public function test_current_month_activity_summary_uses_the_users_selected_calendar(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $owner->forceFill(['activity_timezone' => 'Asia/Tehran'])->save();
        $this->clearActivity($owner);

        $reference = CarbonImmutable::parse('2026-03-22 12:00:00', 'Asia/Tehran');
        $solarMonth = app(LocaleCalendar::class)->monthBounds(
            $reference,
            'Asia/Tehran',
            'fa',
        );
        $previousMonthDay = $solarMonth['start']->subDay()->setTime(12, 0);
        $currentMonthDay = $solarMonth['start']->addHours(12);

        foreach ([$previousMonthDay, $currentMonthDay] as $instant) {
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
        }

        Carbon::setTestNow($reference);
        CarbonImmutable::setTestNow($reference);

        try {
            $this->actingAs($owner)
                ->withSession(['current_tenant_id' => $tenant->getKey()])
                ->getJson('/dashboard/activity')
                ->assertOk()
                ->assertJsonPath('summary.currentMonthActivities', 1);

            app(UserPreferenceService::class)->update($owner, ['locale' => 'en']);

            $this->actingAs($owner)
                ->withSession(['current_tenant_id' => $tenant->getKey()])
                ->getJson('/dashboard/activity')
                ->assertOk()
                ->assertJsonPath('summary.currentMonthActivities', 2);
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }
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
        $owner = User::factory()->create(['email_verified_at' => now()]);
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

    private function clearActivity(User ...$users): void
    {
        DB::table('user_activity_events')
            ->whereIn('user_id', array_map(
                static fn (User $user): int => (int) $user->getKey(),
                $users,
            ))
            ->delete();
    }

    public function test_activity_event_writer_rejects_disabled_or_suspended_actor_even_with_a_valid_source_audit_event(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $auditEventId = DB::table('audit_events')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'actor_user_id' => $owner->getKey(),
            'event_key' => 'workspace.updated',
            'subject_type' => 'workspace',
            'subject_id' => $workspace->getKey(),
            'metadata' => json_encode(['changed_fields' => ['name']], JSON_THROW_ON_ERROR),
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        app(RecordUserActivityEvent::class)->execute(
            $owner,
            (int) $tenant->getKey(),
            (int) $auditEventId,
            'workspace.updated',
            'workspace',
            (int) $workspace->getKey(),
            now(),
        );

        $this->assertDatabaseMissing('user_activity_events', [
            'source_audit_event_id' => $auditEventId,
        ]);

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => null]);
        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        app(RecordUserActivityEvent::class)->execute(
            $owner,
            (int) $tenant->getKey(),
            (int) $auditEventId,
            'workspace.updated',
            'workspace',
            (int) $workspace->getKey(),
            now(),
        );

        $this->assertDatabaseMissing('user_activity_events', [
            'source_audit_event_id' => $auditEventId,
        ]);
    }


    public function test_activity_event_writer_rejects_audit_ids_not_owned_by_the_actor_and_scope(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $other = User::factory()->create();
        $auditEventId = DB::table('audit_events')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'actor_user_id' => $other->getKey(),
            'event_key' => 'workspace.updated',
            'subject_type' => 'workspace',
            'subject_id' => $workspace->getKey(),
            'metadata' => json_encode(['changed_fields' => ['name']], JSON_THROW_ON_ERROR),
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(RecordUserActivityEvent::class)->execute(
            $owner,
            (int) $tenant->getKey(),
            (int) $auditEventId,
            'workspace.updated',
            'workspace',
            (int) $workspace->getKey(),
            now(),
        );

        $this->assertDatabaseMissing('user_activity_events', [
            'source_audit_event_id' => $auditEventId,
        ]);
    }

}