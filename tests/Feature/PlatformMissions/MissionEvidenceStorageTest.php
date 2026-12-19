<?php

namespace Tests\Feature\PlatformMissions;

use App\Models\Plan;
use App\Models\PlatformMission;
use App\Models\User;
use App\Models\UserMissionProgress;
use App\Services\PlatformMissions\MissionSubmissionService;
use App\Services\PlatformMissions\PointsLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MissionEvidenceStorageTest extends TestCase
{
    use RefreshDatabase;

    private function assertEvidenceIsCountedForThePersonalTenant(User $user, UserMissionProgress $progress): void
    {
        $tenant = DB::table('tenants')
            ->where('personal_owner_id', $user->getKey())
            ->first(['id']);
        $this->assertNotNull($tenant);

        $workspace = DB::table('workspaces')
            ->where('tenant_id', $tenant->id)
            ->where('type', 'personal')
            ->where('personal_tenant_id', $tenant->id)
            ->first(['id']);
        $this->assertNotNull($workspace);

        $this->assertStringStartsWith(
            'platform-missions/evidence/'.$tenant->id.'/'.$workspace->id.'/',
            (string) $progress->evidence_path,
        );
        $this->assertDatabaseHas('tenant_storage_files', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'created_by' => $user->getKey(),
            'source_type' => 'mission_evidence',
            'source_id' => $progress->getKey(),
            'size_bytes' => Storage::disk('local')->size($progress->evidence_path),
            'status' => 'stored',
        ]);
    }

    public function test_video_mission_evidence_is_accepted_and_encrypted_with_the_video_limit(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $mission = PlatformMission::query()->create([
            'code' => 'video-evidence-'.str()->random(8),
            'title' => 'احراز هویت ویدیویی',
            'category' => 'verification',
            'mission_type' => 'manual',
            'verification_method' => 'manual',
            'points_reward' => 300,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'evidence_required' => true,
            'evidence_retention_days' => 30,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);

        $file = UploadedFile::fake()->createWithContent('identity-check.mp4', str_repeat('v', 100 * 1024))->mimeType('video/mp4');

        $this->actingAs($user)->post('/missions/'.$mission->getKey().'/submissions', [
            'evidence_file' => $file,
            'evidence_consent' => '1',
        ])->assertRedirect();

        $progress = $user->missionProgress()->where('platform_mission_id', $mission->getKey())->firstOrFail();
        $this->assertSame('video/mp4', $progress->evidence_mime_type);
        $this->assertNotNull($progress->evidence_path);
        $this->assertTrue(Storage::disk('local')->exists($progress->evidence_path));
        $this->assertEvidenceIsCountedForThePersonalTenant($user, $progress);
        $this->assertNotSame(
            Storage::disk('local')->get($progress->evidence_path),
            Crypt::decryptString(Storage::disk('local')->get($progress->evidence_path)),
        );
        $this->assertNull($progress->evidence_retention_until);
    }

    public function test_personal_mission_evidence_upload_is_rejected_when_the_tenant_storage_quota_is_full(): void
    {
        Storage::fake('local');
        $personalPlan = Plan::query()->where('code', 'personal')->firstOrFail();
        DB::table('plan_storage_quotas')
            ->where('plan_id', $personalPlan->getKey())
            ->update(['quota_bytes' => 1]);

        $user = User::factory()->create();
        $mission = PlatformMission::query()->create([
            'code' => 'storage-full-'.str()->random(8),
            'title' => 'مدرک با سهمیه تکمیل‌شده',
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

        $this->actingAs($user)->post('/missions/'.$mission->getKey().'/submissions', [
            'evidence_file' => UploadedFile::fake()->createWithContent('proof.pdf', "%PDF-1.4
proof
%%EOF"),
            'evidence_consent' => '1',
        ])->assertRedirect()->assertSessionHasErrors('file');

        $this->assertDatabaseMissing('user_mission_progress', [
            'user_id' => $user->getKey(),
            'platform_mission_id' => $mission->getKey(),
        ]);
        $this->assertSame([], Storage::disk('local')->allFiles('platform-missions/evidence'));
    }

    public function test_mission_rejects_a_proof_format_that_the_admin_did_not_enable(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $mission = PlatformMission::query()->create([
            'code' => 'image-only-'.str()->random(8),
            'title' => 'ارسال تصویر',
            'category' => 'general',
            'mission_type' => 'manual',
            'verification_method' => 'manual',
            'points_reward' => 100,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'requirements' => [
                'instructions' => 'از صفحه نتیجه عکس بگیرید.',
                'evidence_title' => 'اسکرین‌شات نتیجه',
                'evidence_types' => ['image'],
            ],
            'evidence_required' => true,
            'evidence_retention_days' => 30,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);

        $this->actingAs($user)->post('/missions/'.$mission->getKey().'/submissions', [
            'evidence_file' => UploadedFile::fake()->create('proof.mp4', 100, 'video/mp4'),
            'evidence_consent' => '1',
        ])->assertSessionHasErrors('evidence_file');

        $this->assertDatabaseMissing('user_mission_progress', [
            'user_id' => $user->getKey(),
            'platform_mission_id' => $mission->getKey(),
        ]);
        $this->assertSame(0, app(PointsLedgerService::class)->balance($user));
    }

    public function test_text_only_proof_is_rejected_without_storage_consent(): void
    {
        $user = User::factory()->create();
        $mission = PlatformMission::query()->create([
            'code' => 'text-consent-'.str()->random(8),
            'title' => 'توضیح نتیجه کار',
            'category' => 'general',
            'mission_type' => 'manual',
            'verification_method' => 'manual',
            'points_reward' => 100,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'requirements' => ['evidence_types' => ['text']],
            'evidence_required' => true,
            'evidence_retention_days' => 30,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);

        $this->actingAs($user)->post('/missions/'.$mission->getKey().'/submissions', [
            'evidence_text' => 'مدرک متنی بدون رضایت نباید ثبت شود.',
        ])->assertRedirect()->assertSessionHasErrors('evidence_consent');

        $this->assertDatabaseMissing('user_mission_progress', [
            'user_id' => $user->getKey(),
            'platform_mission_id' => $mission->getKey(),
        ]);
    }

    public function test_text_only_proof_is_accepted_when_the_mission_requires_text(): void
    {
        $user = User::factory()->create();
        $mission = PlatformMission::query()->create([
            'code' => 'text-only-'.str()->random(8),
            'title' => 'توضیح نتیجه کار',
            'category' => 'general',
            'mission_type' => 'manual',
            'verification_method' => 'manual',
            'points_reward' => 100,
            'recurrence' => 'once',
            'per_user_limit' => 1,
            'requirements' => [
                'instructions' => 'نتیجه را در چند جمله توضیح دهید.',
                'evidence_title' => 'توضیح انجام مأموریت',
                'evidence_types' => ['text'],
            ],
            'evidence_required' => true,
            'evidence_retention_days' => 30,
            'status' => PlatformMission::STATUS_ACTIVE,
        ]);

        $this->actingAs($user)->post('/missions/'.$mission->getKey().'/submissions', [
            'evidence_text' => 'مراحل انجام شد و نتیجه با موفقیت ثبت شد.',
            'evidence_consent' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $progress = $user->missionProgress()
            ->where('platform_mission_id', $mission->getKey())
            ->firstOrFail();

        $this->assertSame('submitted', $progress->status);
        $this->assertSame('مراحل انجام شد و نتیجه با موفقیت ثبت شد.', $progress->evidence_text);
        $this->assertNull($progress->evidence_path);
    }

    public function test_platform_admin_can_preview_video_evidence_inline_without_public_storage(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);
        $mission = PlatformMission::query()->create([
            'code' => 'video-preview-'.str()->random(8),
            'title' => 'ارسال ویدئو',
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

        $this->actingAs($user)->post('/missions/'.$mission->getKey().'/submissions', [
            'evidence_file' => UploadedFile::fake()->createWithContent('proof.mp4', str_repeat('v', 100 * 1024))->mimeType('video/mp4'),
            'evidence_consent' => '1',
        ])->assertRedirect();

        $progress = $user->missionProgress()
            ->where('platform_mission_id', $mission->getKey())
            ->firstOrFail();

        $response = $this->actingAs($admin)->get(
            '/admin/growth/missions/submissions/'.$progress->getKey().'/evidence?inline=1',
        );

        $response->assertOk();
        $this->assertSame('video/mp4', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('inline;', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertDatabaseHas('platform_mission_audit_events', [
            'actor_user_id' => $admin->getKey(),
            'subject_type' => UserMissionProgress::class,
            'subject_id' => $progress->getKey(),
            'event_key' => 'mission.evidence_downloaded',
        ]);
    }

    public function test_uploaded_mission_evidence_is_encrypted_in_private_storage(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $mission = PlatformMission::query()->create([
            'code' => 'encrypted-evidence-'.str()->random(8),
            'title' => 'ارسال مدرک',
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

        $expectedContent = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF";
        $file = UploadedFile::fake()->createWithContent('proof.pdf', $expectedContent);

        $this->actingAs($user)->post('/missions/'.$mission->getKey().'/submissions', [
            'evidence_file' => $file,
            'evidence_consent' => '1',
        ])->assertRedirect();

        $progress = $user->missionProgress()->where('platform_mission_id', $mission->getKey())->firstOrFail();
        $this->assertNotNull($progress->evidence_path);
        $this->assertTrue(Storage::disk('local')->exists($progress->evidence_path));
        $this->assertEvidenceIsCountedForThePersonalTenant($user, $progress);

        $stored = Storage::disk('local')->get($progress->evidence_path);
        $this->assertNotSame($expectedContent, $stored);
        $this->assertSame($expectedContent, Crypt::decryptString($stored));
        $this->assertStringEndsWith('.enc', $progress->evidence_path);
        $this->assertNull($progress->evidence_retention_until);

        $reviewer = User::factory()->create();
        app(MissionSubmissionService::class)->review($progress, $reviewer, 'approve');
        $this->assertNotNull($progress->fresh()->evidence_retention_until);
    }
}
