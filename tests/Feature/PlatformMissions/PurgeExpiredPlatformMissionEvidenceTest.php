<?php

namespace Tests\Feature\PlatformMissions;

use App\Models\PlatformMission;
use App\Models\User;
use App\Models\UserMissionProgress;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PurgeExpiredPlatformMissionEvidenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_evidence_is_purged_after_its_retention_deadline(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $mission = PlatformMission::query()->create([
            'code' => 'evidence-retention-'.str()->random(8),
            'title' => 'مأموریت دارای مدرک',
            'category' => 'general',
            'mission_type' => 'manual',
            'verification_method' => 'manual',
            'points_reward' => 100,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'evidence_required' => true,
            'evidence_retention_days' => 1,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);

        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $workspace = $tenant->personalWorkspace()->firstOrFail();
        $path = 'platform-missions/evidence/private-test.enc';
        Storage::disk('local')->put($path, Crypt::encryptString('private evidence'));

        $progress = UserMissionProgress::query()->create([
            'user_id' => $user->getKey(),
            'platform_mission_id' => $mission->getKey(),
            'period_key' => 'once',
            'progress_value' => 0,
            'target_value' => 1,
            'status' => 'rejected',
            'evidence_path' => $path,
            'evidence_original_name' => 'evidence.pdf',
            'evidence_mime_type' => 'application/pdf',
            'evidence_size_bytes' => 16,
            'evidence_text' => 'متن مدرک خصوصی',
            'evidence_consent_at' => now()->subDays(2),
            'evidence_consent_version' => 'v1',
            'evidence_retention_until' => now()->subDay(),
            'submitted_at' => now()->subDays(2),
        ]);

        DB::table('tenant_storage_files')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'created_by' => $user->getKey(),
            'source_type' => 'mission_evidence',
            'source_id' => $progress->getKey(),
            'disk' => 'local',
            'path' => $path,
            'size_bytes' => Storage::disk('local')->size($path),
            'status' => 'stored',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $orphanedReplacementPath = 'platform-missions/evidence/old-replacement.enc';
        Storage::disk('local')->put($orphanedReplacementPath, Crypt::encryptString('previous evidence'));
        DB::table('tenant_storage_files')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'created_by' => $user->getKey(),
            'source_type' => 'mission_evidence',
            'source_id' => $progress->getKey(),
            'disk' => 'local',
            'path' => $orphanedReplacementPath,
            'size_bytes' => Storage::disk('local')->size($orphanedReplacementPath),
            'status' => 'stored',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('platform-missions:purge-expired-evidence --limit=50 --force')
            ->assertExitCode(0);

        $this->assertFalse(Storage::disk('local')->exists($path));
        $this->assertFalse(Storage::disk('local')->exists($orphanedReplacementPath));
        $this->assertDatabaseMissing('tenant_storage_files', [
            'source_type' => 'mission_evidence',
            'source_id' => $progress->getKey(),
        ]);
        $this->assertNull($progress->fresh()->evidence_path);
        $this->assertNull($progress->fresh()->evidence_original_name);
        $this->assertNull($progress->fresh()->evidence_text);
        $this->assertNotNull($progress->fresh()->evidence_purged_at);
        $this->assertDatabaseHas('platform_mission_audit_events', [
            'subject_user_id' => $user->getKey(),
            'event_key' => 'mission.evidence_purged',
            'subject_id' => $progress->getKey(),
        ]);
    }

    public function test_evidence_is_not_purged_before_its_retention_deadline(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $mission = PlatformMission::query()->create([
            'code' => 'evidence-retention-future-'.str()->random(8),
            'title' => 'مأموریت دارای مدرک',
            'category' => 'general',
            'mission_type' => 'manual',
            'verification_method' => 'manual',
            'points_reward' => 100,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'evidence_required' => true,
            'evidence_retention_days' => 30,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);

        $path = 'platform-missions/evidence/future.enc';
        Storage::disk('local')->put($path, Crypt::encryptString('private evidence'));
        $progress = UserMissionProgress::query()->create([
            'user_id' => $user->getKey(),
            'platform_mission_id' => $mission->getKey(),
            'period_key' => 'once',
            'progress_value' => 0,
            'target_value' => 1,
            'status' => 'completed',
            'evidence_path' => $path,
            'evidence_retention_until' => now()->addDay(),
            'submitted_at' => now(),
        ]);

        $this->artisan('platform-missions:purge-expired-evidence --force')
            ->assertExitCode(0);

        $this->assertTrue(Storage::disk('local')->exists($path));
        $this->assertSame($path, $progress->fresh()->evidence_path);
        $this->assertNull($progress->fresh()->evidence_purged_at);
    }

    public function test_reviewed_text_only_evidence_is_purged_after_retention(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $mission = PlatformMission::query()->create([
            'code' => 'text-retention-'.str()->random(8),
            'title' => 'مأموریت متنی',
            'category' => 'general',
            'mission_type' => 'manual',
            'verification_method' => 'manual',
            'points_reward' => 100,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'evidence_required' => true,
            'evidence_retention_days' => 1,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);

        $progress = UserMissionProgress::query()->create([
            'user_id' => $user->getKey(),
            'platform_mission_id' => $mission->getKey(),
            'period_key' => 'once',
            'progress_value' => 0,
            'target_value' => 1,
            'status' => 'completed',
            'evidence_text' => 'اطلاعات متنی خصوصی',
            'evidence_retention_until' => now()->subDay(),
            'submitted_at' => now()->subDays(2),
            'reviewed_at' => now()->subDay(),
            'completed_at' => now()->subDay(),
        ]);

        $this->artisan('platform-missions:purge-expired-evidence --force')
            ->assertExitCode(0);

        $this->assertNull($progress->fresh()->evidence_text);
        $this->assertNotNull($progress->fresh()->evidence_purged_at);
    }

    public function test_pending_submission_is_not_purged_before_review(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $mission = PlatformMission::query()->create([
            'code' => 'pending-retention-'.str()->random(8),
            'title' => 'مأموریت در انتظار بررسی',
            'category' => 'general',
            'mission_type' => 'manual',
            'verification_method' => 'manual',
            'points_reward' => 100,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'evidence_required' => true,
            'evidence_retention_days' => 1,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);

        $path = 'platform-missions/evidence/pending.enc';
        Storage::disk('local')->put($path, Crypt::encryptString('pending evidence'));
        $progress = UserMissionProgress::query()->create([
            'user_id' => $user->getKey(),
            'platform_mission_id' => $mission->getKey(),
            'period_key' => 'once',
            'progress_value' => 0,
            'target_value' => 1,
            'status' => 'submitted',
            'evidence_path' => $path,
            'evidence_retention_until' => now()->subDay(),
            'submitted_at' => now()->subDays(2),
        ]);

        $this->artisan('platform-missions:purge-expired-evidence --force')
            ->assertExitCode(0);

        $this->assertTrue(Storage::disk('local')->exists($path));
        $this->assertSame($path, $progress->fresh()->evidence_path);
    }

    public function test_purge_requires_explicit_force_and_leaves_expired_evidence_untouched(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $mission = PlatformMission::query()->create([
            'code' => 'evidence-force-required-'.str()->random(8),
            'title' => 'نیاز به تأیید حذف مدرک',
            'category' => 'general',
            'mission_type' => 'manual',
            'verification_method' => 'manual',
            'points_reward' => 100,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'evidence_required' => true,
            'evidence_retention_days' => 1,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);
        $path = 'platform-missions/evidence/force-required.enc';
        Storage::disk('local')->put($path, Crypt::encryptString('private evidence'));
        $progress = UserMissionProgress::query()->create([
            'user_id' => $user->getKey(),
            'platform_mission_id' => $mission->getKey(),
            'period_key' => 'once',
            'progress_value' => 0,
            'target_value' => 1,
            'status' => 'rejected',
            'evidence_path' => $path,
            'evidence_text' => 'مدرک باید تا تأیید صریح باقی بماند',
            'evidence_retention_until' => now()->subDay(),
            'submitted_at' => now()->subDays(2),
        ]);

        $this->artisan('platform-missions:purge-expired-evidence')
            ->expectsOutput('Permanent evidence deletion requires explicit retention approval. Run --dry-run first, then pass --force to confirm. No files or records were changed.')
            ->assertExitCode(1);

        $this->assertTrue(Storage::disk('local')->exists($path));
        $this->assertSame($path, $progress->fresh()->evidence_path);
        $this->assertSame('مدرک باید تا تأیید صریح باقی بماند', $progress->fresh()->evidence_text);
        $this->assertNull($progress->fresh()->evidence_purged_at);
        $this->assertDatabaseMissing('platform_mission_audit_events', [
            'event_key' => 'mission.evidence_purged',
            'subject_id' => $progress->getKey(),
        ]);
    }

    public function test_compatibility_alias_forwards_explicit_force_to_the_purge_command(): void
    {
        $user = User::factory()->create();
        $mission = PlatformMission::query()->create([
            'code' => 'evidence-alias-force-'.str()->random(8),
            'title' => 'تأیید صریح مسیر سازگاری',
            'category' => 'general',
            'mission_type' => 'manual',
            'verification_method' => 'manual',
            'points_reward' => 100,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'evidence_required' => true,
            'evidence_retention_days' => 1,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);
        $progress = UserMissionProgress::query()->create([
            'user_id' => $user->getKey(),
            'platform_mission_id' => $mission->getKey(),
            'period_key' => 'once',
            'progress_value' => 0,
            'target_value' => 1,
            'status' => 'rejected',
            'evidence_text' => 'متن مدرک مجاز به پاک‌سازی',
            'evidence_retention_until' => now()->subDay(),
            'submitted_at' => now()->subDays(2),
        ]);

        $this->artisan('platform-missions:prune-evidence --force --limit=25')
            ->expectsOutput('Purged 1 expired mission evidence file(s).')
            ->assertExitCode(0);

        $this->assertNull($progress->fresh()->evidence_text);
        $this->assertNotNull($progress->fresh()->evidence_purged_at);
        $this->assertDatabaseHas('platform_mission_audit_events', [
            'event_key' => 'mission.evidence_purged',
            'subject_id' => $progress->getKey(),
        ]);
    }

    public function test_dry_run_reports_eligible_evidence_without_mutating_files_records_or_audit(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $mission = PlatformMission::query()->create([
            'code' => 'evidence-dry-run-'.str()->random(8),
            'title' => 'پیش‌نمایش پاک‌سازی مدرک',
            'category' => 'general',
            'mission_type' => 'manual',
            'verification_method' => 'manual',
            'points_reward' => 100,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'evidence_required' => true,
            'evidence_retention_days' => 1,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $workspace = $tenant->personalWorkspace()->firstOrFail();
        $path = 'platform-missions/evidence/dry-run.enc';
        Storage::disk('local')->put($path, Crypt::encryptString('private evidence'));

        $progress = UserMissionProgress::query()->create([
            'user_id' => $user->getKey(),
            'platform_mission_id' => $mission->getKey(),
            'period_key' => 'once',
            'progress_value' => 0,
            'target_value' => 1,
            'status' => 'completed',
            'evidence_path' => $path,
            'evidence_text' => 'متن مدرک خصوصی',
            'evidence_retention_until' => now()->subDay(),
            'submitted_at' => now()->subDays(2),
        ]);

        DB::table('tenant_storage_files')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'created_by' => $user->getKey(),
            'source_type' => 'mission_evidence',
            'source_id' => $progress->getKey(),
            'disk' => 'local',
            'path' => $path,
            'size_bytes' => Storage::disk('local')->size($path),
            'status' => 'stored',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('platform-missions:purge-expired-evidence --limit=50 --dry-run')
            ->expectsOutput('Dry run: inspected 1 expired mission evidence record(s); 1 eligible, 0 skipped because of unsafe storage metadata. No files or records were changed.')
            ->assertExitCode(0);

        $this->assertTrue(Storage::disk('local')->exists($path));
        $this->assertSame($path, $progress->fresh()->evidence_path);
        $this->assertSame('متن مدرک خصوصی', $progress->fresh()->evidence_text);
        $this->assertNull($progress->fresh()->evidence_purged_at);
        $this->assertDatabaseHas('tenant_storage_files', [
            'tenant_id' => $tenant->getKey(),
            'source_type' => 'mission_evidence',
            'source_id' => $progress->getKey(),
            'status' => 'stored',
        ]);
        $this->assertDatabaseMissing('platform_mission_audit_events', [
            'event_key' => 'mission.evidence_purged',
            'subject_id' => $progress->getKey(),
        ]);
    }

    public function test_dry_run_skips_unsafe_evidence_paths_without_mutation(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $mission = PlatformMission::query()->create([
            'code' => 'evidence-dry-run-unsafe-'.str()->random(8),
            'title' => 'پیش‌نمایش مسیر ناامن',
            'category' => 'general',
            'mission_type' => 'manual',
            'verification_method' => 'manual',
            'points_reward' => 100,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'evidence_required' => true,
            'evidence_retention_days' => 1,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);
        $path = 'platform-missions/evidence/../outside.enc';
        $progress = UserMissionProgress::query()->create([
            'user_id' => $user->getKey(),
            'platform_mission_id' => $mission->getKey(),
            'period_key' => 'once',
            'progress_value' => 0,
            'target_value' => 1,
            'status' => 'rejected',
            'evidence_path' => $path,
            'evidence_text' => 'مدرک نباید حذف شود',
            'evidence_retention_until' => now()->subDay(),
            'submitted_at' => now()->subDays(2),
        ]);

        $this->artisan('platform-missions:purge-expired-evidence --dry-run')
            ->expectsOutput('Dry run: inspected 1 expired mission evidence record(s); 0 eligible, 1 skipped because of unsafe storage metadata. No files or records were changed.')
            ->assertExitCode(0);

        $this->assertSame($path, $progress->fresh()->evidence_path);
        $this->assertSame('مدرک نباید حذف شود', $progress->fresh()->evidence_text);
        $this->assertNull($progress->fresh()->evidence_purged_at);
        $this->assertDatabaseMissing('platform_mission_audit_events', [
            'event_key' => 'mission.evidence_purged',
            'subject_id' => $progress->getKey(),
        ]);
    }


    public function test_compatibility_alias_forwards_dry_run_without_purging_evidence(): void
    {
        $user = User::factory()->create();
        $mission = PlatformMission::query()->create([
            'code' => 'evidence-alias-dry-run-'.str()->random(8),
            'title' => 'پیش‌نمایش مسیر سازگاری',
            'category' => 'general',
            'mission_type' => 'manual',
            'verification_method' => 'manual',
            'points_reward' => 100,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'evidence_required' => true,
            'evidence_retention_days' => 1,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);
        $progress = UserMissionProgress::query()->create([
            'user_id' => $user->getKey(),
            'platform_mission_id' => $mission->getKey(),
            'period_key' => 'once',
            'progress_value' => 0,
            'target_value' => 1,
            'status' => 'rejected',
            'evidence_text' => 'مدرک متنی از مسیر سازگاری',
            'evidence_retention_until' => now()->subDay(),
            'submitted_at' => now()->subDays(2),
        ]);

        $this->artisan('platform-missions:prune-evidence --dry-run --limit=25')
            ->expectsOutput('Dry run: inspected 1 expired mission evidence record(s); 1 eligible, 0 skipped because of unsafe storage metadata. No files or records were changed.')
            ->assertExitCode(0);

        $this->assertSame('مدرک متنی از مسیر سازگاری', $progress->fresh()->evidence_text);
        $this->assertNull($progress->fresh()->evidence_purged_at);
        $this->assertDatabaseMissing('platform_mission_audit_events', [
            'event_key' => 'mission.evidence_purged',
            'subject_id' => $progress->getKey(),
        ]);
    }
}
