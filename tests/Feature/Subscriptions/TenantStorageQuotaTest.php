<?php

namespace Tests\Feature\Subscriptions;

use App\Models\Plan;
use App\Models\User;
use App\Services\Projects\ProjectAccountingService;
use App\Services\Storage\TenantStorageQuotaService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class TenantStorageQuotaTest extends TestCase
{
    use RefreshDatabase;

    private function business(string $name, string $planCode = 'start'): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $plan = Plan::query()->where('code', $planCode)->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $plan->getKey(),
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => null,
        ]);

        app(CurrentTenant::class)->set($tenant);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name, 'workspace_profile' => 'contracting.company'],
            ['name' => $name.' سازمان', 'contracting_type' => 'company'],
        );
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    public function test_default_storage_capacities_match_the_approved_plan_catalog(): void
    {
        $service = app(TenantStorageQuotaService::class);

        $this->assertSame(
            200 * 1024 * 1024,
            $service->quotaBytesForPlan(Plan::query()->where('code', 'personal')->firstOrFail()),
        );
        $this->assertSame(
            300 * 1024 * 1024,
            $service->quotaBytesForPlan(Plan::query()->where('code', 'start')->firstOrFail()),
        );
        $this->assertSame(
            500 * 1024 * 1024,
            $service->quotaBytesForPlan(Plan::query()->where('code', 'growth_3')->firstOrFail()),
        );
        $this->assertSame(
            1024 * 1024 * 1024,
            $service->quotaBytesForPlan(Plan::query()->where('code', 'professional')->firstOrFail()),
        );
        $this->assertNull(
            $service->quotaBytesForPlan(Plan::query()->where('code', 'enterprise')->firstOrFail()),
        );
    }

    public function test_storage_is_shared_across_personal_and_business_workspaces(): void
    {
        [$owner, $tenant, $businessWorkspace] = $this->business('سهمیه مشترک فضاها');
        $personalWorkspace = $tenant->personalWorkspace()->firstOrFail();
        $service = app(TenantStorageQuotaService::class);
        $firstSize = 250 * 1024 * 1024;

        $reservation = $service->reserve(
            (int) $tenant->getKey(),
            (int) $personalWorkspace->getKey(),
            (int) $owner->getKey(),
            'local',
            'ai-knowledge/'.$tenant->getKey().'/'.$personalWorkspace->getKey().'/'.(string) \Illuminate\Support\Str::uuid().'.txt.enc',
            $firstSize,
        );
        $service->commitReservation($reservation, 'ai_knowledge_source', 901, $firstSize);

        try {
            $service->reserve(
                (int) $tenant->getKey(),
                (int) $businessWorkspace->getKey(),
                (int) $owner->getKey(),
                'local',
                'data-exchange/'.$tenant->getKey().'/'.$businessWorkspace->getKey().'/imports/'.bin2hex(random_bytes(16)).'.csv',
                50 * 1024 * 1024 + 1,
            );
            $this->fail('A business Workspace must use the same Tenant storage allowance as the Personal Workspace.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('file', $exception->errors());
        }

        $snapshot = $service->snapshot((int) $tenant->getKey());
        $this->assertSame(250 * 1024 * 1024, $snapshot['usedBytes']);
        $this->assertSame(50 * 1024 * 1024, $snapshot['remainingBytes']);

        $service->releaseStoredFile((int) $tenant->getKey(), 'ai_knowledge_source', 901);
        $this->assertSame(0, $service->snapshot((int) $tenant->getKey())['usedBytes']);
    }

    public function test_expired_reservations_that_cannot_be_safely_cleaned_remain_counted_against_the_quota(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspace = $tenant->personalWorkspace()->firstOrFail();
        $limit = 200 * 1024 * 1024;

        DB::table('tenant_storage_files')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'created_by' => $owner->getKey(),
            'source_type' => 'reservation',
            'source_id' => null,
            'disk' => 'local',
            'path' => 'unexpected/untrusted-path.bin',
            'size_bytes' => $limit,
            'status' => 'reserved',
            'reservation_expires_at' => now()->subMinute(),
            'created_at' => now()->subMinutes(31),
            'updated_at' => now()->subMinutes(31),
        ]);

        try {
            app(TenantStorageQuotaService::class)->reserve(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $owner->getKey(),
                'local',
                'ai-knowledge/'.$tenant->getKey().'/'.$workspace->getKey().'/'.\Illuminate\Support\Str::uuid().'.txt.enc',
                1,
            );
            $this->fail('An expired but uncleanable reservation must continue to consume the Tenant allowance.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('file', $exception->errors());
        }

        $reservation = DB::table('tenant_storage_files')
            ->where('path', 'unexpected/untrusted-path.bin')
            ->firstOrFail();

        $this->assertSame('reserved', $reservation->status);
        $this->assertTrue(now()->lt($reservation->reservation_expires_at));
        $this->assertSame($limit, app(TenantStorageQuotaService::class)->snapshot((int) $tenant->getKey())['usedBytes']);
    }

    public function test_personal_storage_is_restored_after_a_paid_subscription_expires(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $start = Plan::query()->where('code', 'start')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $start->getKey(),
            'status' => 'expired',
            'starts_at' => now()->subMonth(),
            'ends_at' => now()->subDay(),
        ]);

        $workspace = $tenant->personalWorkspace()->firstOrFail();
        $service = app(TenantStorageQuotaService::class);
        $snapshot = $service->snapshot((int) $tenant->getKey());

        $this->assertSame('personal', $snapshot['planCode']);
        $this->assertSame(200 * 1024 * 1024, $snapshot['limitBytes']);

        $reservation = $service->reserve(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            (int) $owner->getKey(),
            'local',
            'ai-knowledge/'.$tenant->getKey().'/'.$workspace->getKey().'/'.\Illuminate\Support\Str::uuid().'.txt.enc',
            180 * 1024 * 1024,
        );
        $service->releaseReservation($reservation);
    }

    public function test_enterprise_uploads_fail_closed_until_the_first_custom_quota_is_configured(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $enterprise = Plan::query()->where('code', 'enterprise')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $enterprise->getKey(),
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => null,
        ]);

        $workspace = $tenant->personalWorkspace()->firstOrFail();
        $service = app(TenantStorageQuotaService::class);
        $path = 'ai-knowledge/'.$tenant->getKey().'/'.$workspace->getKey().'/'.\Illuminate\Support\Str::uuid().'.pdf.enc';

        try {
            $service->reserve(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $owner->getKey(),
                'local',
                $path,
                1024,
            );
            $this->fail('Enterprise storage must remain blocked until an administrator assigns its allowance.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('file', $exception->errors());
        }

        DB::table('plan_storage_quotas')->updateOrInsert(
            ['plan_id' => $enterprise->getKey()],
            [
                'quota_bytes' => 3 * 1024 * 1024,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );

        $this->assertSame(3 * 1024 * 1024, $service->quotaBytesForPlan($enterprise));

        $reservation = $service->reserve(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            (int) $owner->getKey(),
            'local',
            'ai-knowledge/'.$tenant->getKey().'/'.$workspace->getKey().'/'.\Illuminate\Support\Str::uuid().'.pdf.enc',
            3 * 1024 * 1024,
        );
        $service->releaseReservation($reservation);

        try {
            DB::table('plan_storage_quotas')
                ->where('plan_id', $enterprise->getKey())
                ->update(['quota_bytes' => 4 * 1024 * 1024]);

            $this->fail('An Enterprise quota with an active subscriber must not be changed after initial assignment.');
        } catch (QueryException) {
            $this->assertSame(
                3 * 1024 * 1024,
                (int) DB::table('plan_storage_quotas')
                    ->where('plan_id', $enterprise->getKey())
                    ->value('quota_bytes'),
            );
        }
    }

    public function test_project_documents_are_counted_and_rejected_when_the_tenant_allowance_is_exhausted(): void
    {
        Storage::fake('local');
        config(['upload.server_quota_bytes' => 100 * 1024 * 1024]);

        [$owner, $tenant, $workspace] = $this->business('اسناد پروژه و سهمیه');
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $projects = app(ProjectAccountingService::class);
        $projectId = $projects->createProject(
            (int) $workspace->getKey(),
            $owner,
            [
                'title' => 'پروژه آزمایش سهمیه فایل',
                'budget_amount' => '0.0000',
                'currency' => $currency,
                'idempotency_key' => 'tenant-storage-project-test-0001',
            ],
        );

        $documentId = $projects->attachDocument(
            (int) $workspace->getKey(),
            $projectId,
            $owner,
            UploadedFile::fake()->createWithContent('contract.pdf', "%PDF-1.4\n".str_repeat('x', 2048)."\n%%EOF\n"),
            'tenant-storage-project-document-0001',
        );
        $document = DB::table('project_accounting_documents')->where('id', $documentId)->firstOrFail();

        $this->assertDatabaseHas('tenant_storage_files', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'source_type' => 'project_accounting_document',
            'source_id' => $documentId,
            'size_bytes' => $document->size_bytes,
            'status' => 'stored',
        ]);

        $personalWorkspace = $tenant->personalWorkspace()->firstOrFail();
        DB::table('tenant_storage_files')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $personalWorkspace->getKey(),
            'created_by' => $owner->getKey(),
            'source_type' => 'ai_knowledge_source',
            'source_id' => 987654,
            'disk' => 'local',
            'path' => 'ai-knowledge/'.$tenant->getKey().'/'.$personalWorkspace->getKey().'/'.\Illuminate\Support\Str::uuid().'.txt.enc',
            'size_bytes' => (300 * 1024 * 1024) - (int) $document->size_bytes,
            'status' => 'stored',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $projects->attachDocument(
                (int) $workspace->getKey(),
                $projectId,
                $owner,
                UploadedFile::fake()->create('over-quota.pdf', 2, 'application/pdf'),
                'tenant-storage-project-document-0002',
            );
            $this->fail('New project documents must be rejected when the shared Tenant allowance is exhausted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('file', $exception->errors());
        }

        $this->assertDatabaseCount('project_accounting_documents', 1);
    }
}
