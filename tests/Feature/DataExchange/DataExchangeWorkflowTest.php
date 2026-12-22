<?php

namespace Tests\Feature\DataExchange;

use App\Jobs\CreateDataExportJob;
use App\Jobs\PrepareDataImportJob;
use App\Jobs\ProcessDataImportJob;
use App\Models\Plan;
use App\Models\User;
use App\Services\DataExchange\DataExportService;
use App\Services\DataExchange\DataImportService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Subscriptions\ChangeSubscriptionPlan;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class DataExchangeWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function business(string $name): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name],
            ['name' => $name.' organization', 'business_type' => 'retail'],
        );

        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    private function uploadPartyImport(User $owner, int $workspaceId, string $key): int
    {
        $file = UploadedFile::fake()->createWithContent(
            'parties.csv',
            "name,type,email\nAda Customer,customer,ada@example.test\n,supplier,invalid@example.test\n",
        );

        return app(DataImportService::class)->upload(
            $workspaceId,
            $owner,
            $file,
            'parties',
            $key,
        );
    }

    public function test_import_upload_is_rejected_for_an_over_quota_workspace_after_downgrade(): void
    {
        Storage::fake('local');

        [$owner, $tenant, $firstWorkspace] = $this->business('Import downgrade first workspace');
        $readOnlyWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Import downgrade over quota'],
            ['name' => 'Import downgrade over quota organization', 'business_type' => 'retail'],
        );

        $businessPlan = Plan::query()->where('code', 'business')->firstOrFail();
        app(ChangeSubscriptionPlan::class)->execute($tenant, $businessPlan->getKey(), $owner, [$firstWorkspace->getKey()]);
        app(CurrentTenant::class)->set($tenant);

        $this->expectException(AuthorizationException::class);

        app(DataImportService::class)->upload(
            (int) $readOnlyWorkspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('parties.csv', "name,type\nBlocked,customer\n"),
            'parties',
            'import-downgrade-block-0001',
        );
    }

    public function test_party_import_dry_run_requires_explicit_confirmation_and_reports_invalid_rows(): void
    {
        Storage::fake('local');
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Import workflow');
        $workspaceId = (int) $workspace->getKey();
        $imports = app(DataImportService::class);
        $importId = $this->uploadPartyImport($owner, $workspaceId, 'party-import-workflow-0001');

        $imports->updateMapping(
            $workspaceId,
            $importId,
            $owner,
            ['name' => 'name', 'type' => 'type', 'email' => 'email'],
            'reject',
        );
        Bus::assertDispatched(PrepareDataImportJob::class);

        $this->assertDatabaseHas('data_imports', [
            'id' => $importId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'status' => 'validating',
        ]);

        $imports->prepare($importId);

        $this->assertDatabaseHas('data_imports', [
            'id' => $importId,
            'status' => 'validated',
            'rows_total' => 2,
            'rows_valid' => 1,
            'rows_rejected' => 1,
            'rows_imported' => 0,
        ]);
        $this->assertDatabaseHas('data_import_rows', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'import_id' => $importId,
            'row_number' => 2,
            'status' => 'valid',
        ]);
        $this->assertDatabaseHas('data_import_rows', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'import_id' => $importId,
            'row_number' => 3,
            'status' => 'invalid',
        ]);
        $this->assertDatabaseMissing('operations_parties', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'name' => 'Ada Customer',
        ]);

        app(CurrentTenant::class)->set($tenant);
        $imports->confirm($workspaceId, $importId, $owner);
        $this->assertDatabaseHas('data_imports', ['id' => $importId, 'status' => 'processing']);

        $imports->process($importId);

        $this->assertDatabaseHas('operations_parties', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'name' => 'Ada Customer',
            'type' => 'customer',
        ]);
        $this->assertDatabaseHas('data_imports', [
            'id' => $importId,
            'status' => 'completed_errors',
            'rows_imported' => 1,
            'rows_rejected' => 1,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'event_key' => 'data.import.dry_run_completed',
            'subject_id' => $importId,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'event_key' => 'data.import.completed',
            'subject_id' => $importId,
        ]);

        app(CurrentTenant::class)->set($tenant);
        $this->expectException(ValidationException::class);
        $imports->confirm($workspaceId, $importId, $owner);
    }

    public function test_party_import_confirmation_is_rejected_before_a_successful_dry_run(): void
    {
        Storage::fake('local');

        [$owner, $tenant, $workspace] = $this->business('Import confirmation guard');
        $importId = $this->uploadPartyImport($owner, (int) $workspace->getKey(), 'party-import-guard-0001');

        $this->expectException(ValidationException::class);

        app(DataImportService::class)->confirm((int) $workspace->getKey(), $importId, $owner);
    }

    public function test_expired_import_pruning_releases_the_tenant_storage_quota(): void
    {
        Storage::fake('local');

        [$owner, $tenant, $workspace] = $this->business('Import storage quota cleanup');
        $workspaceId = (int) $workspace->getKey();
        $importId = $this->uploadPartyImport(
            $owner,
            $workspaceId,
            'import-storage-quota-cleanup-0001',
        );

        $import = DB::table('data_imports')->where('id', $importId)->firstOrFail();
        $storedSize = Storage::disk('local')->size($import->file_path);

        $this->assertDatabaseHas('tenant_storage_files', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'source_type' => 'data_import',
            'source_id' => $importId,
            'size_bytes' => $storedSize,
            'status' => 'stored',
        ]);

        DB::table('data_imports')
            ->where('id', $importId)
            ->update([
                'completed_at' => null,
                'updated_at' => now()->subDays(91),
            ]);

        $this->assertSame(1, app(DataImportService::class)->pruneExpired());
        Storage::disk('local')->assertMissing($import->file_path);
        $this->assertDatabaseMissing('tenant_storage_files', [
            'source_type' => 'data_import',
            'source_id' => $importId,
        ]);
        $this->assertDatabaseHas('data_imports', [
            'id' => $importId,
            'status' => 'expired',
            'file_path' => null,
        ]);
    }

    public function test_export_creation_rechecks_account_after_preflight_before_insert(): void
    {
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Export create actor revalidation');
        $disabledAt = now();
        $disabledDuringPreflight = false;

        DB::listen(function (\\Illuminate\\Database\\Events\\QueryExecuted $query) use (
            $owner,
            $disabledAt,
            &$disabledDuringPreflight,
        ): void {
            $sql = strtolower($query->sql);

            if (
                $disabledDuringPreflight
                || ! str_contains($sql, 'select')
                || ! str_contains($sql, 'users')
                || ! str_contains($sql, 'disabled_at')
            ) {
                return;
            }

            $disabledDuringPreflight = true;
            DB::table('users')
                ->where('id', $owner->getKey())
                ->update(['disabled_at' => $disabledAt]);
        });

        try {
            app(DataExportService::class)->create(
                (int) $workspace->getKey(),
                $owner,
                'parties',
                'csv',
                [],
                [],
                'party-export-actor-recheck-0001',
            );
            $this->fail('Export creation must reject an account disabled after preflight.');
        } catch (AuthorizationException) {
            $this->assertTrue($disabledDuringPreflight);
        }

        $this->assertDatabaseHas('users', [
            'id' => $owner->getKey(),
            'disabled_at' => $disabledAt,
        ]);
        $this->assertDatabaseCount('data_exports', 0);
        Bus::assertNotDispatched(CreateDataExportJob::class);
    }

    public function test_export_download_expires_and_pruning_removes_only_the_private_export_file(): void
    {
        Storage::fake('local');
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Export expiry workflow');
        $workspaceId = (int) $workspace->getKey();

        app(SharedOperationsService::class)->storeParty($workspaceId, $owner, [
            'name' => 'Export customer',
            'type' => 'customer',
        ]);

        $exports = app(DataExportService::class);
        $exportId = $exports->create(
            $workspaceId,
            $owner,
            'parties',
            'csv',
            [],
            [],
            'party-export-expiry-0001',
        );

        Bus::assertDispatched(CreateDataExportJob::class, fn ($job): bool => $job->exportId === $exportId);
        $exports->build($exportId);

        $export = DB::table('data_exports')->where('id', $exportId)->first();
        $this->assertSame('completed', $export->status);
        $this->assertSame(1, (int) $export->rows_exported);
        $this->assertNotNull($export->download_expires_at);
        $this->assertStringStartsWith(
            'data-exchange/'.$tenant->getKey().'/'.$workspaceId.'/exports/',
            $export->file_path,
        );
        Storage::disk('local')->assertExists($export->file_path);

        app(CurrentTenant::class)->set($tenant);
        $downloadPath = $exports->download($workspaceId, $exportId, $owner);
        $this->assertFileExists($downloadPath);

        $this->travel(25)->hours();
        app(CurrentTenant::class)->set($tenant);

        try {
            $exports->download($workspaceId, $exportId, $owner);
            $this->fail('Expired exports must not be downloadable.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('download', $exception->errors());
        }

        $this->assertSame(1, $exports->pruneExpired());
        Storage::disk('local')->assertMissing($export->file_path);
        $this->assertDatabaseHas('data_exports', [
            'id' => $exportId,
            'status' => 'expired',
            'file_path' => null,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'event_key' => 'data.export.expired',
            'subject_id' => $exportId,
        ]);
    }

    public function test_export_download_rechecks_active_workspace_membership_before_serving_a_completed_file(): void
    {
        Storage::fake('local');
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Export membership revocation');
        $exporter = User::factory()->create();

        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $exporter->getKey(),
            'role' => 'member',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $exporter->getKey(),
            'role' => 'manager',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $exports = app(DataExportService::class);
        $workspaceId = (int) $workspace->getKey();
        $exportId = $exports->create(
            $workspaceId,
            $exporter,
            'parties',
            'csv',
            [],
            [],
            'party-export-revocation-0001',
        );
        $exports->build($exportId);

        $export = DB::table('data_exports')->where('id', $exportId)->first();
        $this->assertSame('completed', $export->status);
        Storage::disk('local')->assertExists($export->file_path);

        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $exporter->getKey())
            ->update(['status' => 'inactive']);

        app(CurrentTenant::class)->set($tenant);

        try {
            $exports->download($workspaceId, $exportId, $exporter);
            $this->fail('A revoked Workspace member must not download an existing export.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('audit_events', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspaceId,
                'event_key' => 'data.export.downloaded',
                'subject_id' => $exportId,
            ]);
        }

        Storage::disk('local')->assertExists($export->file_path);
    }

    public function test_completed_export_cannot_be_downloaded_after_creator_loses_branch_access(): void
    {
        Storage::fake('local');

        [$owner, $tenant, $workspace] = $this->business('Export branch scope retention');
        $workspaceId = (int) $workspace->getKey();
        $branchService = app(CreateBranch::class);
        $firstBranch = $branchService->execute($workspace, $owner, [
            'name' => 'Branch A',
            'code' => 'EXPORT-A',
            'status' => 'active',
        ]);
        $secondBranch = $branchService->execute($workspace, $owner, [
            'name' => 'Branch B',
            'code' => 'EXPORT-B',
            'status' => 'active',
        ]);

        $staff = User::factory()->create();
        $tenant->users()->attach($staff->getKey(), ['role' => 'member']);
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'role_key' => 'finance_branch_reader',
            'name' => 'Finance branch reader',
            'permissions' => json_encode(['finance.view', 'operations.view'], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $workspace->users()->attach($staff->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'finance_branch_reader',
            'status' => 'active',
        ]);

        $branchMembers = app(ManageBranchMembers::class);
        $branchMembers->add($firstBranch, $owner, (int) $staff->getKey(), 'employee');
        app(CurrentTenant::class)->set($tenant);

        $exports = app(DataExportService::class);
        $exportId = $exports->create(
            $workspaceId,
            $staff,
            'sales',
            'csv',
            ['branch_id' => (int) $firstBranch->getKey()],
            [],
            'sales-export-branch-scope-0001',
        );
        $exports->build($exportId);

        $export = DB::table('data_exports')->where('id', $exportId)->first();
        $this->assertSame('completed', $export->status);
        $this->assertSame(
            [(int) $firstBranch->getKey()],
            json_decode((string) $export->branch_scope_snapshot, true),
        );

        app(CurrentTenant::class)->set($tenant);
        $branchMembers->update($firstBranch, $owner, $staff, 'employee', 'inactive');
        $branchMembers->add($secondBranch, $owner, (int) $staff->getKey(), 'employee');
        app(CurrentTenant::class)->set($tenant);

        $this->expectException(AuthorizationException::class);
        $exports->download($workspaceId, $exportId, $staff);
    }

    public function test_stale_export_processing_claim_is_recovered_to_the_queue(): void
    {
        Storage::fake('local');
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Export recovery workflow');
        $workspaceId = (int) $workspace->getKey();
        $exportId = app(DataExportService::class)->create(
            $workspaceId,
            $owner,
            'parties',
            'csv',
            [],
            [],
            'party-export-recovery-0001',
        );

        DB::table('data_exports')->where('id', $exportId)->update([
            'status' => 'processing',
            'processing_at' => now()->subHours(2),
        ]);

        $this->artisan('data-exchange:recover-stuck-exports')->assertExitCode(0);
        Bus::assertDispatchedTimes(CreateDataExportJob::class, 2);
        Bus::assertDispatched(CreateDataExportJob::class, fn ($job): bool => $job->exportId === $exportId);

        $this->assertDatabaseHas('data_exports', [
            'id' => $exportId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'status' => 'queued',
            'processing_at' => null,
        ]);
        $this->assertDatabaseHas('data_exports', [
            'id' => $exportId,
            'error_message' => 'پردازش قبلی متوقف شد؛ سیستم اجرای مجدد را در صف قرار داد.',
        ]);
    }

    public function test_recovered_import_is_not_failed_by_the_previous_worker_hook(): void
    {
        Storage::fake('local');
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Import recovery fencing');
        $workspaceId = (int) $workspace->getKey();
        $importId = $this->uploadPartyImport($owner, $workspaceId, 'party-import-recovery-fencing-0001');
        $imports = app(DataImportService::class);

        $imports->updateMapping(
            $workspaceId,
            $importId,
            $owner,
            ['name' => 'name', 'type' => 'type', 'email' => 'email'],
            'reject',
        );
        $imports->prepare($importId);
        $this->assertDatabaseHas('data_imports', [
            'id' => $importId,
            'status' => 'validated',
            'rows_valid' => 1,
            'rows_rejected' => 1,
        ]);
        app(CurrentTenant::class)->set($tenant);
        $imports->confirm($workspaceId, $importId, $owner);

        DB::table('data_imports')->where('id', $importId)->update([
            'processing_at' => now()->subHours(2),
            'processing_token' => 'superseded-worker-token',
        ]);

        $this->artisan('integrations:recover-stuck-deliveries')->assertExitCode(0);
        Bus::assertDispatched(
            ProcessDataImportJob::class,
            fn (ProcessDataImportJob $job): bool => $job->importId === $importId,
        );

        $this->assertDatabaseHas('data_imports', [
            'id' => $importId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'status' => 'processing',
            'processing_token' => null,
            'error_message' => DataImportService::RECOVERY_ERROR,
        ]);

        // Simulate the terminal failed() hook from the old queue generation.
        app(DataImportService::class)->markFailed($importId);

        $this->assertDatabaseHas('data_imports', [
            'id' => $importId,
            'status' => 'processing',
            'error_message' => DataImportService::RECOVERY_ERROR,
        ]);

        // The replacement worker claims a fresh fencing token and can finish.
        $imports->process($importId);

        $this->assertDatabaseHas('data_imports', [
            'id' => $importId,
            'status' => 'completed_errors',
            'rows_imported' => 1,
            'rows_rejected' => 1,
            'processing_token' => null,
            'error_message' => null,
        ]);
        $this->assertDatabaseHas('operations_parties', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'name' => 'Ada Customer',
        ]);
    }

    public function test_recovered_export_is_not_failed_by_the_previous_worker_hook(): void
    {
        Storage::fake('local');
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Export recovery fencing');
        $workspaceId = (int) $workspace->getKey();
        $exportId = app(DataExportService::class)->create(
            $workspaceId,
            $owner,
            'parties',
            'csv',
            [],
            [],
            'party-export-recovery-fencing-0001',
        );

        DB::table('data_exports')->where('id', $exportId)->update([
            'status' => 'processing',
            'processing_at' => now()->subHours(2),
            'processing_token' => 'superseded-worker-token',
        ]);

        $this->artisan('data-exchange:recover-stuck-exports')->assertExitCode(0);
        Bus::assertDispatched(
            CreateDataExportJob::class,
            fn (CreateDataExportJob $job): bool => $job->exportId === $exportId,
        );

        $this->assertDatabaseHas('data_exports', [
            'id' => $exportId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'status' => 'queued',
            'processing_token' => null,
            'error_message' => 'پردازش قبلی متوقف شد؛ سیستم اجرای مجدد را در صف قرار داد.',
        ]);

        // Simulate the terminal failed() hook from the old queue generation.
        app(DataExportService::class)->markFailed($exportId);

        $this->assertDatabaseHas('data_exports', [
            'id' => $exportId,
            'status' => 'queued',
            'error_message' => 'پردازش قبلی متوقف شد؛ سیستم اجرای مجدد را در صف قرار داد.',
        ]);

        // The replacement worker claims the export and clears the recovery marker.
        app(DataExportService::class)->build($exportId);
        $this->assertDatabaseHas('data_exports', [
            'id' => $exportId,
            'status' => 'completed',
            'processing_token' => null,
            'error_message' => null,
        ]);
    }

    public function test_stale_queued_export_is_recovered_without_replaying_a_fresh_queued_export(): void
    {
        Storage::fake('local');
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Queued export recovery workflow');
        $workspaceId = (int) $workspace->getKey();
        $exports = app(DataExportService::class);

        $staleExportId = $exports->create(
            $workspaceId,
            $owner,
            'parties',
            'csv',
            [],
            [],
            'party-export-queued-stale-0001',
        );
        $freshExportId = $exports->create(
            $workspaceId,
            $owner,
            'parties',
            'csv',
            [],
            [],
            'party-export-queued-fresh-0001',
        );

        // Ignore the original creation dispatches. This test simulates a lost
        // initial queue message while the database row remains queued.
        Bus::fake();

        DB::table('data_exports')->where('id', $staleExportId)->update([
            'updated_at' => now()->subHours(2),
        ]);
        $freshUpdatedAt = DB::table('data_exports')
            ->where('id', $freshExportId)
            ->value('updated_at');

        $this->artisan('data-exchange:recover-stuck-exports')->assertExitCode(0);

        Bus::assertDispatched(
            CreateDataExportJob::class,
            fn (CreateDataExportJob $job): bool => $job->exportId === $staleExportId,
        );
        Bus::assertNotDispatched(
            CreateDataExportJob::class,
            fn (CreateDataExportJob $job): bool => $job->exportId === $freshExportId,
        );

        $this->assertDatabaseHas('data_exports', [
            'id' => $staleExportId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'status' => 'queued',
            'processing_token' => null,
            'error_message' => 'Job خروجی در صف شروع نشد؛ سیستم ارسال مجدد آن را در صف قرار داد.',
        ]);
        $this->assertSame(
            $freshUpdatedAt,
            DB::table('data_exports')->where('id', $freshExportId)->value('updated_at'),
        );

        // Refreshing the recovery command must not emit repeated jobs while
        // the refreshed queued timestamp is inside the recovery window.
        $this->artisan('data-exchange:recover-stuck-exports')->assertExitCode(0);
        Bus::assertDispatchedTimes(CreateDataExportJob::class, 1);
    }

    public function test_queued_import_stops_when_creator_tenant_membership_is_inactive(): void
    {
        Storage::fake('local');
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Import suspended Tenant membership');
        $workspaceId = (int) $workspace->getKey();
        $imports = app(DataImportService::class);
        $importId = $this->uploadPartyImport(
            $owner,
            $workspaceId,
            'party-import-suspended-tenant-0001',
        );

        $imports->updateMapping(
            $workspaceId,
            $importId,
            $owner,
            ['name' => 'name', 'type' => 'type', 'email' => 'email'],
            'reject',
        );
        $imports->prepare($importId);
        $imports->confirm($workspaceId, $importId, $owner);

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'suspended']);

        try {
            $imports->process($importId);
            $this->fail('The import worker must stop after its creator loses active Tenant membership.');
        } catch (AuthorizationException) {
            // The queued worker must revalidate the actual Tenant membership before row writes.
        }

        $imports->markFailed($importId);

        $this->assertDatabaseHas('data_imports', [
            'id' => $importId,
            'status' => 'failed',
        ]);
        $this->assertDatabaseMissing('operations_parties', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'name' => 'Ada Customer',
        ]);
    }


    public function test_queued_import_rechecks_creator_account_before_each_row_write(): void
    {
        Storage::fake('local');
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Import identity recheck');
        $workspaceId = (int) $workspace->getKey();
        $imports = app(DataImportService::class);
        $importId = $this->uploadPartyImport(
            $owner,
            $workspaceId,
            'party-import-identity-recheck-0001',
        );

        $imports->updateMapping(
            $workspaceId,
            $importId,
            $owner,
            ['name' => 'name', 'type' => 'type', 'email' => 'email'],
            'reject',
        );
        $imports->prepare($importId);
        $imports->confirm($workspaceId, $importId, $owner);

        $disabledAt = now();
        $disabledAfterJobContext = false;

        DB::listen(function (\Illuminate\Database\Events\QueryExecuted $query) use (
            $owner,
            $disabledAt,
            &$disabledAfterJobContext,
        ): void {
            $sql = strtolower($query->sql);

            // Simulate an account disable immediately after the queued worker
            // has passed its initial jobContext check, but before row writes.
            if (
                ! $disabledAfterJobContext
                && str_contains($sql, 'users')
                && str_contains($sql, 'disabled_at')
                && str_contains($sql, 'is null')
            ) {
                $disabledAfterJobContext = true;
                DB::table('users')
                    ->where('id', $owner->getKey())
                    ->update(['disabled_at' => $disabledAt]);
            }
        });

        try {
            $imports->process($importId);
            $this->fail('The import worker must stop when its creator account is disabled after job authorization.');
        } catch (AuthorizationException) {
            $this->assertTrue($disabledAfterJobContext);
        }

        // A failed queue job invokes this system-owned failure transition.
        $imports->markFailed($importId);

        $this->assertDatabaseHas('users', [
            'id' => $owner->getKey(),
            'disabled_at' => $disabledAt,
        ]);
        $this->assertDatabaseHas('data_imports', [
            'id' => $importId,
            'status' => 'failed',
        ]);
        $this->assertDatabaseHas('data_import_rows', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'import_id' => $importId,
            'row_number' => 2,
            'status' => 'valid',
        ]);
        $this->assertDatabaseMissing('operations_parties', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'name' => 'Ada Customer',
        ]);
    }


    public function test_queued_export_is_not_finalized_when_creator_is_disabled_during_generation(): void
    {
        Storage::fake('local');
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Export identity recheck');
        $workspaceId = (int) $workspace->getKey();

        app(SharedOperationsService::class)->storeParty($workspaceId, $owner, [
            'name' => 'Export identity customer',
            'type' => 'customer',
        ]);

        $exports = app(DataExportService::class);
        $exportId = $exports->create(
            $workspaceId,
            $owner,
            'parties',
            'csv',
            [],
            [],
            'party-export-identity-recheck-0001',
        );

        $disabledAt = now();
        $enabledAccountChecks = 0;
        $disabledDuringBuild = false;

        DB::listen(function (\Illuminate\Database\Events\QueryExecuted $query) use (
            $owner,
            $disabledAt,
            &$enabledAccountChecks,
            &$disabledDuringBuild,
        ): void {
            $sql = strtolower($query->sql);

            if (
                ! str_contains($sql, 'users')
                || ! str_contains($sql, 'disabled_at')
                || ! str_contains($sql, 'is null')
            ) {
                return;
            }

            $enabledAccountChecks++;

            // The first check belongs to jobContext. Disable the owner just
            // after the second check in build's initial scope resolution.
            if ($enabledAccountChecks === 2) {
                $disabledDuringBuild = true;
                DB::table('users')
                    ->where('id', $owner->getKey())
                    ->update(['disabled_at' => $disabledAt]);
            }
        });

        $exports->build($exportId);

        $this->assertTrue($disabledDuringBuild);
        $this->assertDatabaseHas('users', [
            'id' => $owner->getKey(),
            'disabled_at' => $disabledAt,
        ]);
        $this->assertDatabaseHas('data_exports', [
            'id' => $exportId,
            'status' => 'failed',
            'file_path' => null,
        ]);
        $this->assertSame(
            [],
            Storage::disk('local')->allFiles(
                'data-exchange/'.$tenant->getKey().'/'.$workspaceId.'/exports',
            ),
        );
    }


}
