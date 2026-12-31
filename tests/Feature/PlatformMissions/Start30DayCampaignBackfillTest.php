<?php

namespace Tests\Feature\PlatformMissions;

use App\Models\PlatformMission;
use App\Models\User;
use App\Services\PlatformMissions\PointsLedgerService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class Start30DayCampaignBackfillTest extends TestCase
{
    use RefreshDatabase;

    public function test_backfill_awards_only_verified_existing_email_and_profile_facts_and_is_idempotent(): void
    {
        $verified = User::factory()->create([
            'name' => 'Existing verified account',
            'email_verified_at' => now()->subMonths(2),
        ]);
        $unverified = User::factory()->unverified()->create([
            'name' => 'Existing unverified account',
        ]);
        $legacyWorkspaceOwner = User::factory()->unverified()->create([
            'name' => 'Legacy Personal Tenant owner',
        ]);
        // Create the Personal Tenant before the mission exists: this represents
        // an existing account whose workspace event was never recorded.
        app(ProvisionPersonalTenant::class)->execute($legacyWorkspaceOwner);

        PlatformMission::query()->create([
            'code' => 'legacy-personal-workspace-backfill',
            'title' => 'فضای شخصی موجود',
            'category' => 'account',
            'mission_type' => 'event',
            'verification_method' => 'automatic',
            'event_key' => 'user.personal_workspace_provisioned',
            'points_reward' => 70,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);

        $this->artisan('platform-missions:backfill-start-30d --limit=100')
            ->assertExitCode(0);

        $points = app(PointsLedgerService::class);
        $this->assertSame(200, $points->balance($verified));
        $this->assertSame(0, $points->balance($unverified));
        $this->assertSame(70, $points->balance($legacyWorkspaceOwner));
        $this->assertDatabaseCount('user_mission_progress', 3);
        $this->assertDatabaseHas('user_mission_progress', [
            'user_id' => $verified->getKey(),
            'status' => 'completed',
        ]);
        $this->assertDatabaseHas('user_mission_progress', [
            'user_id' => $legacyWorkspaceOwner->getKey(),
            'platform_mission_id' => PlatformMission::query()
                ->where('code', 'legacy-personal-workspace-backfill')
                ->value('id'),
            'status' => 'completed',
        ]);
        $this->assertDatabaseMissing('user_mission_progress', [
            'user_id' => $unverified->getKey(),
            'status' => 'completed',
        ]);

        $this->artisan('platform-missions:backfill-start-30d --limit=100')
            ->assertExitCode(0);

        $this->assertSame(200, $points->balance($verified));
        $this->assertSame(70, $points->balance($legacyWorkspaceOwner));
        $this->assertDatabaseCount('user_mission_progress', 3);
        $this->assertDatabaseCount('user_points_ledger', 3);
    }

    public function test_backfill_restores_owned_club_and_product_evidence_with_original_activity_dates(): void
    {
        $user = User::factory()->create([
            'name' => 'Legacy verified Club member',
            'email_verified_at' => CarbonImmutable::parse('2026-10-15 09:00:00', 'Asia/Tehran')->utc(),
            'activity_timezone' => 'Asia/Tehran',
        ]);

        $at = static fn (string $date): CarbonImmutable => CarbonImmutable::parse($date, 'Asia/Tehran')->utc();

        $qrAt = $at('2026-12-20 10:00:00');
        $qrId = DB::table('lenya_club_qr_codes')->insertGetId([
            'user_id' => $user->getKey(),
            'title' => 'Legacy product QR',
            'payload' => 'https://example.test/legacy-product',
            'foreground_color' => '#172554',
            'background_color' => '#FFFFFF',
            'image_size' => 512,
            'created_at' => $qrAt,
            'updated_at' => $qrAt,
        ]);

        $posterAt = $at('2026-12-21 11:00:00');
        $templateId = DB::table('lenya_club_poster_templates')
            ->where('template_key', 'product')
            ->value('id');
        $this->assertNotNull($templateId);
        $posterId = DB::table('lenya_club_posters')->insertGetId([
            'user_id' => $user->getKey(),
            'template_id' => $templateId,
            'title' => 'Legacy poster',
            'canvas_size' => 'portrait',
            'design_data' => json_encode([
                'brand' => 'Lenya',
                'headline' => 'Legacy poster',
                'body' => 'Persisted design',
                'call_to_action' => 'Explore',
                'foreground_color' => '#172554',
                'background_color' => '#FFFFFF',
                'accent_color' => '#8B5CF6',
                'canvas_size' => 'portrait',
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'created_at' => $posterAt,
            'updated_at' => $posterAt,
        ]);

        $financialScenarios = DB::table('lenya_club_game_scenarios')
            ->where('game_key', 'financial')
            ->orderBy('id')
            ->limit(2)
            ->get(['id', 'scenario_version', 'ruleset_version']);
        $inventoryScenario = DB::table('lenya_club_game_scenarios')
            ->where('game_key', 'inventory')
            ->orderBy('id')
            ->first(['id', 'scenario_version', 'ruleset_version']);
        $this->assertCount(2, $financialScenarios);
        $this->assertNotNull($inventoryScenario);

        $gameFixtures = [
            [$financialScenarios[0], 'financial', '2026-12-22 09:00:00'],
            [$inventoryScenario, 'inventory', '2026-12-23 09:00:00'],
            [$financialScenarios[1], 'financial', '2026-12-24 09:00:00'],
        ];
        $gameAttemptIds = [];
        foreach ($gameFixtures as [$scenario, $gameKey, $localTime]) {
            $completedAt = $at($localTime);
            $gameAttemptIds[] = DB::table('lenya_club_game_attempts')->insertGetId([
                'user_id' => $user->getKey(),
                'scenario_id' => $scenario->id,
                'game_key' => $gameKey,
                'period_key' => '2026-W52',
                'attempt_key' => (string) Str::uuid(),
                'status' => 'completed',
                'answer_code' => 'verified-correct',
                'is_correct' => true,
                'score' => 100,
                'xp_awarded' => 0,
                'started_at' => $completedAt->subMinutes(5),
                'completed_at' => $completedAt,
                'scenario_version_snapshot' => max(1, (int) $scenario->scenario_version),
                'ruleset_version_snapshot' => max(1, (int) $scenario->ruleset_version),
                'scenario_snapshot' => json_encode(['gameKey' => $gameKey], JSON_THROW_ON_ERROR),
                'current_step_index' => 1,
                'step_responses' => json_encode([], JSON_THROW_ON_ERROR),
                'step_feedback' => null,
                'created_at' => $completedAt,
                'updated_at' => $completedAt,
            ]);
        }

        $guideAt = $at('2026-12-25 10:00:00');
        $guideId = DB::table('lenya_club_learning_guide_completions')->insertGetId([
            'user_id' => $user->getKey(),
            'guide_version' => 'club-finance-inventory-v1',
            'correct_answers' => 3,
            'completed_at' => $guideAt,
            'created_at' => $guideAt,
            'updated_at' => $guideAt,
        ]);

        $businessAt = $at('2026-12-26 10:00:00');
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => 'Legacy business tenant',
            'created_by' => $user->getKey(),
            'personal_owner_id' => null,
            'created_at' => $businessAt,
            'updated_at' => $businessAt,
        ]);
        DB::table('tenant_user')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $user->getKey(),
            'role' => 'owner',
            'status' => 'active',
            'created_at' => $businessAt,
            'updated_at' => $businessAt,
        ]);
        $workspaceId = DB::table('workspaces')->insertGetId([
            'tenant_id' => $tenantId,
            'type' => 'business',
            'workspace_profile' => 'commercial.retail',
            'name' => 'Legacy retail workspace',
            'slug' => 'legacy-retail-workspace',
            'archived_at' => null,
            'personal_tenant_id' => null,
            'created_at' => $businessAt,
            'updated_at' => $businessAt,
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'user_id' => $user->getKey(),
            'role' => 'owner',
            'status' => 'active',
            'created_at' => $businessAt,
            'updated_at' => $businessAt,
        ]);

        $moduleAt = $at('2026-12-27 10:00:00');
        $auditId = DB::table('audit_events')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'actor_user_id' => $user->getKey(),
            'event_key' => 'store.product.created',
            'subject_type' => 'Product',
            'subject_id' => 9001,
            'metadata' => json_encode(['legacy' => true], JSON_THROW_ON_ERROR),
            'occurred_at' => $moduleAt,
            'created_at' => $moduleAt,
            'updated_at' => $moduleAt,
        ]);
        DB::table('user_activity_events')->insert([
            'user_id' => $user->getKey(),
            'tenant_id' => $tenantId,
            'source_audit_event_id' => $auditId,
            'event_key' => 'store.product.created',
            'timezone' => 'Asia/Tehran',
            'activity_date' => $moduleAt->setTimezone('Asia/Tehran')->toDateString(),
            'occurred_at' => $moduleAt,
            'dedupe_key' => hash('sha256', 'legacy-module-'.$auditId),
            'created_at' => $moduleAt,
            'updated_at' => $moduleAt,
        ]);

        $feedbackAt = $at('2026-12-28 10:00:00');
        $feedbackId = DB::table('platform_product_feedback')->insertGetId([
            'user_id' => $user->getKey(),
            'tenant_id' => null,
            'workspace_id' => null,
            'rating' => 5,
            'category' => 'ease_of_use',
            'module' => 'club',
            'feature_key' => 'club.educational-route',
            'status' => 'new',
            'submitted_at' => $feedbackAt,
            'created_at' => $feedbackAt,
            'updated_at' => $feedbackAt,
        ]);

        $this->artisan('platform-missions:backfill-start-30d --limit=100')
            ->assertExitCode(0);

        $points = app(PointsLedgerService::class);
        $this->assertSame(1300, $points->balance($user));
        $this->assertDatabaseCount('user_mission_progress', 12);
        $this->assertDatabaseCount('user_points_ledger', 12);
        $this->assertDatabaseHas('user_mission_progress', [
            'user_id' => $user->getKey(),
            'platform_mission_id' => DB::table('platform_missions')->where('code', 'start-30d-extra-scenario')->value('id'),
            'status' => 'completed',
        ]);
        $this->assertDatabaseHas('user_mission_progress', [
            'user_id' => $user->getKey(),
            'platform_mission_id' => DB::table('platform_missions')->where('code', 'start-30d-module')->value('id'),
            'status' => 'completed',
        ]);
        $this->assertDatabaseHas('platform_mission_activity_days', [
            'user_id' => $user->getKey(),
            'source_type' => 'qr',
            'source_id' => $qrId,
            'activity_date' => '2026-12-20',
        ]);
        $this->assertDatabaseHas('platform_mission_activity_days', [
            'user_id' => $user->getKey(),
            'source_type' => 'poster',
            'source_id' => $posterId,
            'activity_date' => '2026-12-21',
        ]);
        $this->assertDatabaseHas('platform_mission_activity_days', [
            'user_id' => $user->getKey(),
            'source_type' => 'guide',
            'source_id' => $guideId,
            'activity_date' => '2026-12-25',
        ]);
        $this->assertDatabaseHas('platform_mission_activity_days', [
            'user_id' => $user->getKey(),
            'source_type' => 'business_profile',
            'source_id' => $workspaceId,
            'activity_date' => '2026-12-26',
        ]);
        $this->assertDatabaseHas('platform_mission_activity_days', [
            'user_id' => $user->getKey(),
            'source_type' => 'module',
            'source_id' => $auditId,
            'activity_date' => '2026-12-27',
        ]);

        $this->assertNotEmpty($gameAttemptIds);
        $this->assertSame(
            9,
            DB::table('platform_mission_activity_days')
                ->where('user_id', $user->getKey())
                ->distinct()
                ->count('activity_date'),
        );

        $this->artisan('platform-missions:backfill-start-30d --limit=100')
            ->assertExitCode(0);

        $this->assertSame(1300, $points->balance($user));
        $this->assertDatabaseCount('user_mission_progress', 12);
        $this->assertDatabaseCount('user_points_ledger', 12);
        $this->assertSame(
            9,
            DB::table('platform_mission_activity_days')
                ->where('user_id', $user->getKey())
                ->distinct()
                ->count('activity_date'),
        );
    }

    public function test_backfill_resume_cursor_respects_source_ownership_and_skips_disabled_users(): void
    {
        $firstUser = User::factory()->unverified()->create([
            'name' => 'First legacy account',
        ]);
        $qrOwner = User::factory()->unverified()->create([
            'name' => 'QR owner account',
        ]);
        $disabledUser = User::factory()->unverified()->create([
            'name' => 'Disabled legacy account',
        ]);
        $disabledUser->forceFill(['disabled_at' => now()])->save();

        $createdAt = CarbonImmutable::parse('2026-12-12 10:00:00', 'Asia/Tehran')->utc();
        foreach ([$qrOwner, $disabledUser] as $owner) {
            DB::table('lenya_club_qr_codes')->insert([
                'user_id' => $owner->getKey(),
                'title' => 'Legacy owned QR',
                'payload' => 'https://example.test/legacy/'.$owner->getKey(),
                'foreground_color' => '#172554',
                'background_color' => '#FFFFFF',
                'image_size' => 512,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);
        }

        $qrMission = PlatformMission::query()
            ->where('code', 'start-30d-qr')
            ->firstOrFail();
        $points = app(PointsLedgerService::class);

        $this->artisan('platform-missions:backfill-start-30d --limit=1')
            ->assertExitCode(0);

        $this->assertSame(0, $points->balance($firstUser));
        $this->assertSame(0, $points->balance($qrOwner));
        $this->assertDatabaseMissing('user_mission_progress', [
            'user_id' => $firstUser->getKey(),
            'platform_mission_id' => $qrMission->getKey(),
        ]);

        $this->artisan('platform-missions:backfill-start-30d --after='.$firstUser->getKey().' --limit=1')
            ->assertExitCode(0);

        $this->assertSame((int) $qrMission->points_reward, $points->balance($qrOwner));
        $this->assertSame(0, $points->balance($disabledUser));
        $this->assertDatabaseHas('user_mission_progress', [
            'user_id' => $qrOwner->getKey(),
            'platform_mission_id' => $qrMission->getKey(),
            'status' => 'completed',
        ]);
        $this->assertDatabaseMissing('user_mission_progress', [
            'user_id' => $disabledUser->getKey(),
            'platform_mission_id' => $qrMission->getKey(),
        ]);

        $this->artisan('platform-missions:backfill-start-30d --after='.$qrOwner->getKey().' --limit=10')
            ->assertExitCode(0);

        $this->assertSame(0, $points->balance($disabledUser));
        $this->assertDatabaseCount('user_points_ledger', 1);
        $this->assertDatabaseCount('platform_mission_activity_days', 1);
    }
}
