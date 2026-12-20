<?php

namespace Tests\Feature\Storage;

use App\Models\Growth\GrowthMediaAsset;
use App\Models\Plan;
use App\Models\User;
use App\Services\Projects\ProjectAccountingService;
use App\Services\Storage\ServerUploadQuota;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class ServerUploadQuotaTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_server_upload_lock_row_is_recreated_before_the_mutation(): void
    {
        $quota = app(ServerUploadQuota::class);

        DB::table('server_upload_quota_locks')
            ->where('id', 1)
            ->delete();

        DB::transaction(function () use ($quota): void {
            $quota->lockForMutation();
        });

        $this->assertDatabaseHas('server_upload_quota_locks', ['id' => 1]);
    }

    public function test_project_documents_and_growth_media_share_one_server_quota(): void
    {
        config(['upload.server_quota_bytes' => 10]);

        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری سهمیه فایل', 'workspace_profile' => 'contracting.company'],
            ['name' => 'سازمان سهمیه فایل', 'contracting_type' => 'company'],
        );
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));

        $projectId = app(ProjectAccountingService::class)->createProject(
            (int) $workspace->getKey(),
            $owner,
            [
                'title' => 'پروژه آزمایش سهمیه فایل',
                'budget_amount' => '0.0000',
                'currency' => $currency,
                'idempotency_key' => 'storage-quota-project-0001',
            ],
        );

        DB::table('project_accounting_documents')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'project_id' => $projectId,
            'progress_report_id' => null,
            'disk' => 'local',
            'path' => 'tenants/'.$tenant->getKey().'/workspaces/'.$workspace->getKey().'/projects/'.$projectId.'/existing.pdf',
            'original_name' => 'existing.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 6,
            'sha256' => hash('sha256', '123456'),
            'uploaded_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        GrowthMediaAsset::query()->create([
            'disk' => 'local',
            'path' => 'growth/media/existing.png',
            'original_name' => 'existing.png',
            'mime_type' => 'image/png',
            'size_bytes' => 3,
            'sha256' => hash('sha256', 'abc'),
            'alt_text' => null,
            'caption' => null,
            'retention_until' => now()->addYear(),
            'created_by' => $owner->getKey(),
        ]);

        $quota = app(ServerUploadQuota::class);
        $this->assertSame([
            'limit_bytes' => 10,
            'used_bytes' => 9,
            'available_bytes' => 1,
            'used_percent' => 90.0,
        ], $quota->usage());

        DB::transaction(function () use ($quota): void {
            $quota->assertCanStore(1);
        });

        try {
            DB::transaction(function () use ($quota): void {
                $quota->assertCanStore(2);
            });
            $this->fail('The shared server quota accepted a file larger than the remaining capacity.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('file', $exception->errors());
            $this->assertStringContainsString('ظرفیت مشترک بارگذاری سرور', $exception->errors()['file'][0]);
        }

        $this->assertSame(9, $quota->usage()['used_bytes']);
    }
}
