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

    public function test_disabled_account_cannot_upload_import_through_service(): void
    {
        [$owner, , $workspace] = $this->business('Disabled Import owner');
        $owner->forceFill(['disabled_at' => now()])->save();

        $this->expectException(AuthorizationException::class);

        app(DataImportService::class)->upload(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent(
                'parties.csv',
                "name,type,email\nDisabled Customer,customer,disabled@example.test\n",
            ),
            'parties',
            'disabled-import-owner-upload-0001',
        );
    }

    public function test_disabled_account_cannot_create_export_through_service(): void
    {
        [$owner, , $workspace] = $this->business('Disabled Export owner');
        $owner->forceFill(['disabled_at' => now()])->save();

        $this->expectException(AuthorizationException::class);

        app(DataExportService::class)->create(
            (int) $workspace->getKey(),
            $owner,
            'parties',
            'csv',
            [],
            [],
            'disabled-export-owner-create-0001',
        );
    }

    public function test_import_and_export_dashboards_require_active_tenant_membership(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Inactive tenant membership data exchange');

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'status' => 'active',
        ]);

        foreach ([
            fn () => app(DataExportService::class)->dashboard($workspace->getKey(), $owner),
            fn () => app(DataImportService::class)->dashboard($workspace->getKey(), $owner),
        ] as $access) {
            try {
                $access();
                $this->fail('Data Exchange must reject users without active Tenant membership.');
            } catch (AuthorizationException) {
                // Both services must deny before returning workspace data.
            }
        }
    }

    public function test_background_export_is_failed_when_its_owner_account_is_disabled(): void
    {
        Storage::fake('local');
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Disabled export owner');
        $workspaceId = (int) $workspace->getKey();
        $exports = app(DataExportService::class);
        $exportId = $exports->create(
            $workspaceId,
            $owner,
            'parties',
            'csv',
            [],
            [],
            'disabled-owner-export-0001',
        );

        $owner->forceFill(['disabled_at' => now()])->save();

        $exports->build($exportId);

        $this->assertDatabaseHas('data_exports', [
            'id' => $exportId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'status' => 'failed',
            'file_path' => null,
        ]);
        Storage::disk('local')->assertDirectoryEmpty(
            'data-exchange/'.$tenant->getKey().'/'.$workspaceId.'/exports',
        );
    }

    public function test_import_preparation_is_rejected_when_its_owner_account_is_disabled(): void
    {
        Storage::fake('local');
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Disabled import preparation owner');
        $workspaceId = (int) $workspace->getKey();
        $imports = app(DataImportService::class);
        $importId = $this->uploadPartyImport(
            $owner,
            $workspaceId,
            'disabled-owner-import-prepare-0001',
        );

        $imports->updateMapping(
            $workspaceId,
            $importId,
            $owner,
            ['name' => 'name', 'type' => 'type', 'email' => 'email'],
            'reject',
        );
        $owner->forceFill(['disabled_at' => now()])->save();

        $imports->prepare($importId);

        $this->assertDatabaseHas('data_imports', [
            'id' => $importId,
            'status' => 'failed',
        ]);
        $this->assertDatabaseMissing('data_import_rows', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'import_id' => $importId,
        ]);
    }

    public function test_import_processing_is_rejected_when_its_owner_account_is_disabled(): void
    {
        Storage::fake('local');
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Disabled import processing owner');
        $workspaceId = (int) $workspace->getKey();
        $imports = app(DataImportService::class);
        $importId = $this->uploadPartyImport(
            $owner,
            $workspaceId,
            'disabled-owner-import-process-0001',
        );

        $imports->updateMapping(
            $workspaceId,
            $importId,
            $owner,
            ['name' => 'name', 'type' => 'type', 'email' => 'email'],
            'reject',
        );
        $imports->prepare($importId);
        app(CurrentTenant::class)->set($tenant);
        $imports->confirm($workspaceId, $importId, $owner);

        $owner->forceFill(['disabled_at' => now()])->save();

        $imports->process($importId);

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

    public function test_data_exchange_resources_respect_module_entitlements(): void
    {
        $traceStage = static function (string $stage): void {
            fwrite(STDERR, '[data-exchange-stage] '.$stage.PHP_EOL);
        };
        $traceStage('start');
        Storage::fake('local');
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Data Exchange module entitlement');
        $traceStage('business-fixture-ready');

        $restrictedPlan = Plan::query()->create([
            'code' => 'test-data-exchange-finance-only',
            'name' => 'Data Exchange Finance Only',
            'tagline' => 'Test-only module entitlement fixture',
            'description' => null,
            'level' => ((int) Plan::query()->max('level')) + 1,
            'is_active' => true,
            'sort_order' => 97,
        ]);
        $restrictedPlan->entitlements()->createMany([
            [
                'feature_key' => 'business_workspaces',
                'value' => ['mode' => 'multi'],
            ],
            [
                'feature_key' => 'workspace_modules',
                'value' => ['modules' => ['finance']],
            ],
        ]);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $restrictedPlan->getKey(),
        ]);

        $traceStage('service-resolution-before');
        $exports = app(DataExportService::class);
        $traceStage('service-resolution-after');
        $traceStage('dashboard-finance-only-before');
        $exportDashboard = $exports->dashboard($workspace->getKey(), $owner);
        $traceStage('dashboard-finance-only-after');
        $this->assertArrayHasKey('ledger', $exportDashboard['exportResources']);
        $this->assertArrayNotHasKey('sales', $exportDashboard['exportResources']);
        $this->assertArrayNotHasKey('purchases', $exportDashboard['exportResources']);
        $this->assertArrayNotHasKey('parties', $exportDashboard['exportResources']);
        $this->assertArrayNotHasKey('products', $exportDashboard['exportResources']);
        $this->assertArrayNotHasKey('loyalty_members', $exportDashboard['exportResources']);
        $this->assertArrayNotHasKey('workspace_bundle', $exportDashboard['exportResources']);

        $traceStage('import-dashboard-before');
        $imports = app(DataImportService::class)->dashboard($workspace->getKey(), $owner);
        $this->assertArrayNotHasKey('parties', $imports['resources']);
        $this->assertArrayNotHasKey('products', $imports['resources']);
        $this->assertArrayNotHasKey('loyalty_members', $imports['resources']);

        $financeAndStorePlan = Plan::query()->create([
            'code' => 'test-data-exchange-finance-store',
            'name' => 'Data Exchange Finance and Store',
            'tagline' => 'Test-only module entitlement fixture',
            'description' => null,
            'level' => ((int) Plan::query()->max('level')) + 1,
            'is_active' => true,
            'sort_order' => 98,
        ]);
        $financeAndStorePlan->entitlements()->createMany([
            [
                'feature_key' => 'business_workspaces',
                'value' => ['mode' => 'multi'],
            ],
            [
                'feature_key' => 'workspace_modules',
                'value' => ['modules' => ['finance', 'store']],
            ],
        ]);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $financeAndStorePlan->getKey(),
        ]);

        $traceStage('dashboard-finance-store-before');
        $storeLicensedExports = $exports->dashboard($workspace->getKey(), $owner)['exportResources'];
        $this->assertArrayHasKey('ledger', $storeLicensedExports);
        $this->assertArrayHasKey('sales', $storeLicensedExports);
        $this->assertArrayNotHasKey('purchases', $storeLicensedExports);

        $traceStage('sales-export-create-before');
        $salesExportId = $exports->create(
            $workspace->getKey(),
            $owner,
            'sales',
            'csv',
            [],
            [],
            'data-exchange-sales-module-entitlement-0001',
        );
        $traceStage('sales-export-build-before');
        $exports->build($salesExportId);
        $traceStage('sales-export-build-after');
        app(CurrentTenant::class)->set($tenant);
        $traceStage('sales-export-read-after-build');
        $salesExport = DB::table('data_exports')->where('id', $salesExportId)->firstOrFail();
        $this->assertSame('completed', $salesExport->status);
        Storage::disk('local')->assertExists($salesExport->file_path);

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $restrictedPlan->getKey(),
        ]);
        app(CurrentTenant::class)->set($tenant);

        try {
            $exports->apiStatus((int) $workspace->getKey(), $salesExportId, $owner);
            $this->fail('A completed Sales export status must not reveal a download URL after the Store module entitlement is removed.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('audit_events', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'event_key' => 'data.export.downloaded',
                'subject_id' => $salesExportId,
            ]);
        }

        try {
            $exports->download((int) $workspace->getKey(), $salesExportId, $owner);
            $this->fail('A completed Sales export must not be downloadable after the Store module entitlement is removed.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('audit_events', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'event_key' => 'data.export.downloaded',
                'subject_id' => $salesExportId,
            ]);
        }

        Storage::disk('local')->assertExists($salesExport->file_path);

        $financeAndOperationsPlan = Plan::query()->create([
            'code' => 'test-data-exchange-finance-operations',
            'name' => 'Data Exchange Finance and Operations',
            'tagline' => 'Test-only module entitlement fixture',
            'description' => null,
            'level' => ((int) Plan::query()->max('level')) + 1,
            'is_active' => true,
            'sort_order' => 99,
        ]);
        $financeAndOperationsPlan->entitlements()->createMany([
            [
                'feature_key' => 'business_workspaces',
                'value' => ['mode' => 'multi'],
            ],
            [
                'feature_key' => 'workspace_modules',
                'value' => ['modules' => ['finance', 'operations']],
            ],
        ]);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $financeAndOperationsPlan->getKey(),
        ]);

        $traceStage('dashboard-finance-operations-before');
        $operationsLicensedExports = $exports->dashboard($workspace->getKey(), $owner)['exportResources'];
        $this->assertArrayHasKey('ledger', $operationsLicensedExports);
        $this->assertArrayNotHasKey('sales', $operationsLicensedExports);
        $this->assertArrayHasKey('purchases', $operationsLicensedExports);

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $restrictedPlan->getKey(),
        ]);

        $traceStage('denied-party-export-before');
        try {
            $exports->create(
                $workspace->getKey(),
                $owner,
                'parties',
                'csv',
                [],
                [],
                'data-exchange-parties-no-ops-0001',
            );
            $this->fail('A resource without a licensed Operations/Projects/Inventory module must not be exportable.');
        } catch (AuthorizationException) {
            // Expected: the selected resource is not licensed.
        }

        $traceStage('denied-party-import-before');
        try {
            $this->uploadPartyImport($owner, (int) $workspace->getKey(), 'data-import-parties-no-ops-0001');
            $this->fail('A resource without a licensed Operations/Inventory module must not be importable.');
        } catch (AuthorizationException) {
            // Expected: the selected resource is not licensed.
        }
    }

    public function test_queued_export_is_failed_when_its_resource_module_entitlement_is_removed(): void
    {
        Storage::fake('local');
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Queued export module entitlement');
        $workspaceId = (int) $workspace->getKey();
        $exports = app(DataExportService::class);
        $exportId = $exports->create(
            $workspaceId,
            $owner,
            'parties',
            'csv',
            [],
            [],
            'queued-export-module-entitlement-0001',
        );

        $restrictedPlan = Plan::query()->create([
            'code' => 'test-queued-export-finance-only',
            'name' => 'Queued Export Finance Only',
            'tagline' => 'Test-only module entitlement fixture',
            'description' => null,
            'level' => ((int) Plan::query()->max('level')) + 1,
            'is_active' => true,
            'sort_order' => 98,
        ]);
        $restrictedPlan->entitlements()->createMany([
            [
                'feature_key' => 'business_workspaces',
                'value' => ['mode' => 'multi'],
            ],
            [
                'feature_key' => 'workspace_modules',
                'value' => ['modules' => ['finance']],
            ],
        ]);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $restrictedPlan->getKey(),
        ]);

        $exports->build($exportId);

        $this->assertDatabaseHas('data_exports', [
            'id' => $exportId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'resource_key' => 'parties',
            'status' => 'failed',
            'file_path' => null,
        ]);
        Storage::disk('local')->assertDirectoryEmpty(
            'data-exchange/'.$tenant->getKey().'/'.$workspaceId.'/exports',
        );
    }

    public function test_confirmed_import_is_not_processed_after_its_module_entitlement_is_removed(): void
    {
        Storage::fake('local');
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Queued import module entitlement');
        $workspaceId = (int) $workspace->getKey();
        $imports = app(DataImportService::class);
        $importId = $this->uploadPartyImport(
            $owner,
            $workspaceId,
            'queued-import-module-entitlement-0001',
        );

        $imports->updateMapping(
            $workspaceId,
            $importId,
            $owner,
            ['name' => 'name', 'type' => 'type', 'email' => 'email'],
            'reject',
        );
        $imports->prepare($importId);
        app(CurrentTenant::class)->set($tenant);
        $imports->confirm($workspaceId, $importId, $owner);

        $this->assertDatabaseHas('data_imports', [
            'id' => $importId,
            'status' => 'processing',
        ]);

        $restrictedPlan = Plan::query()->create([
            'code' => 'test-queued-import-finance-only',
            'name' => 'Queued Import Finance Only',
            'tagline' => 'Test-only module entitlement fixture',
            'description' => null,
            'level' => ((int) Plan::query()->max('level')) + 1,
            'is_active' => true,
            'sort_order' => 98,
        ]);
        $restrictedPlan->entitlements()->createMany([
            [
                'feature_key' => 'business_workspaces',
                'value' => ['mode' => 'multi'],
            ],
            [
                'feature_key' => 'workspace_modules',
                'value' => ['modules' => ['finance']],
            ],
        ]);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $restrictedPlan->getKey(),
        ]);

        try {
            $imports->process($importId);
            $this->fail('A confirmed Import must stop when its required module entitlement is removed.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('data_imports', [
                'id' => $importId,
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspaceId,
                'resource_key' => 'parties',
                'status' => 'failed',
            ]);
            $this->assertDatabaseMissing('operations_parties', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspaceId,
                'name' => 'Ada Customer',
            ]);
        }
    }

    public function test_preparation_stops_before_next_batch_when_owner_account_is_disabled_mid_job(): void
    {
        Storage::fake('local');
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Mid-job preparation account disable');
        $workspaceId = (int) $workspace->getKey();
        $imports = app(DataImportService::class);
        $lines = ['name,type,email'];

        for ($row = 1; $row <= 501; $row++) {
            $lines[] = sprintf(
                'Preparation Customer %03d,customer,prepare-account-%03d@example.test',
                $row,
                $row,
            );
        }

        $importId = $imports->upload(
            $workspaceId,
            $owner,
            UploadedFile::fake()->createWithContent('parties.csv', implode("\n", $lines)."\n"),
            'parties',
            'mid-job-prepare-account-disable-0001',
        );
        $imports->updateMapping(
            $workspaceId,
            $importId,
            $owner,
            ['name' => 'name', 'type' => 'type', 'email' => 'email'],
            'reject',
        );

        $disabled = false;
        DB::listen(function ($query) use ($owner, &$disabled): void {
            $sql = strtolower(ltrim((string) $query->sql));

            if (! $disabled && str_starts_with($sql, 'insert into') && str_contains($sql, 'data_import_rows')) {
                DB::table('users')
                    ->where('id', $owner->getKey())
                    ->update(['disabled_at' => now()]);
                $disabled = true;
            }
        });

        try {
            $imports->prepare($importId);
            $this->fail('Import preparation must stop when its owner account is disabled between batches.');
        } catch (AuthorizationException) {
            app(CurrentTenant::class)->set($tenant);
            $this->assertTrue($disabled, 'The fixture must disable the owner after the first prepared batch.');
            $this->assertSame(
                500,
                DB::table('data_import_rows')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspaceId)
                    ->where('import_id', $importId)
                    ->count(),
            );
            $this->assertDatabaseHas('data_imports', [
                'id' => $importId,
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspaceId,
                'status' => 'failed',
            ]);
        } finally {
            $disabled = true;
            app(CurrentTenant::class)->set($tenant);
        }
    }

    public function test_processing_stops_before_the_next_row_when_owner_account_is_disabled_mid_job(): void
    {
        Storage::fake('local');
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Mid-job import account disable');
        $workspaceId = (int) $workspace->getKey();
        $imports = app(DataImportService::class);
        $file = UploadedFile::fake()->createWithContent(
            'parties.csv',
            "name,type,email\nFirst Active Customer,customer,first-active@example.test\nSecond Disabled Customer,customer,second-disabled@example.test\n",
        );
        $importId = $imports->upload(
            $workspaceId,
            $owner,
            $file,
            'parties',
            'mid-job-import-account-disable-0001',
        );
        $imports->updateMapping(
            $workspaceId,
            $importId,
            $owner,
            ['name' => 'name', 'type' => 'type', 'email' => 'email'],
            'reject',
        );
        $imports->prepare($importId);
        app(CurrentTenant::class)->set($tenant);
        $imports->confirm($workspaceId, $importId, $owner);

        $disabled = false;
        DB::listen(function ($query) use ($owner, &$disabled): void {
            $sql = strtolower(ltrim((string) $query->sql));

            if (! $disabled && str_starts_with($sql, 'insert into') && str_contains($sql, 'operations_parties')) {
                DB::table('users')
                    ->where('id', $owner->getKey())
                    ->update(['disabled_at' => now()]);
                $disabled = true;
            }
        });

        try {
            $imports->process($importId);
            $this->fail('Import processing must stop when its owner account is disabled between rows.');
        } catch (AuthorizationException) {
            $this->assertTrue($disabled, 'The fixture must disable the owner after the first row is written.');
            $this->assertDatabaseHas('operations_parties', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspaceId,
                'name' => 'First Active Customer',
            ]);
            $this->assertDatabaseMissing('operations_parties', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspaceId,
                'name' => 'Second Disabled Customer',
            ]);
            $this->assertDatabaseHas('data_imports', [
                'id' => $importId,
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspaceId,
                'status' => 'failed',
            ]);
        } finally {
            $disabled = true;
            app(CurrentTenant::class)->set($tenant);
        }
    }

    public function test_export_is_failed_before_publish_when_owner_account_is_disabled_during_generation(): void
    {
        Storage::fake('local');
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Mid-build export account disable');
        $workspaceId = (int) $workspace->getKey();
        app(SharedOperationsService::class)->storeParty($workspaceId, $owner, [
            'name' => 'Export account disable customer',
            'type' => 'customer',
            'email' => 'export-disabled@example.test',
        ]);

        $exports = app(DataExportService::class);
        $exportId = $exports->create(
            $workspaceId,
            $owner,
            'parties',
            'csv',
            [],
            [],
            'mid-build-export-account-disable-0001',
        );

        $disabled = false;
        DB::listen(function ($query) use ($owner, &$disabled): void {
            $sql = strtolower(ltrim((string) $query->sql));

            if (! $disabled && str_starts_with($sql, 'select') && str_contains($sql, 'operations_parties')) {
                DB::table('users')
                    ->where('id', $owner->getKey())
                    ->update(['disabled_at' => now()]);
                $disabled = true;
            }
        });

        try {
            $exports->build($exportId);
            app(CurrentTenant::class)->set($tenant);

            $this->assertTrue($disabled, 'The fixture must disable the owner while export rows are read.');
            $this->assertDatabaseHas('data_exports', [
                'id' => $exportId,
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspaceId,
                'status' => 'failed',
                'file_path' => null,
            ]);
            Storage::disk('local')->assertDirectoryEmpty(
                'data-exchange/'.$tenant->getKey().'/'.$workspaceId.'/exports',
            );
        } finally {
            $disabled = true;
            app(CurrentTenant::class)->set($tenant);
        }
    }

    public function test_processing_stops_before_the_next_row_when_module_entitlement_is_revoked_mid_job(): void
    {
        Storage::fake('local');
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Mid-job import entitlement revocation');
        $workspaceId = (int) $workspace->getKey();
        $imports = app(DataImportService::class);
        $file = UploadedFile::fake()->createWithContent(
            'parties.csv',
            "name,type,email\nFirst Authorized Customer,customer,first@example.test\nSecond Unauthorized Customer,customer,second@example.test\n",
        );
        $importId = $imports->upload(
            $workspaceId,
            $owner,
            $file,
            'parties',
            'mid-job-import-entitlement-revocation-0001',
        );
        $imports->updateMapping(
            $workspaceId,
            $importId,
            $owner,
            ['name' => 'name', 'type' => 'type', 'email' => 'email'],
            'reject',
        );
        $imports->prepare($importId);
        app(CurrentTenant::class)->set($tenant);
        $imports->confirm($workspaceId, $importId, $owner);

        $financeOnlyPlan = Plan::query()->create([
            'code' => 'test-mid-job-import-finance-only',
            'name' => 'Mid-job Import Finance Only',
            'tagline' => 'Test-only module entitlement fixture',
            'description' => null,
            'level' => ((int) Plan::query()->max('level')) + 1,
            'is_active' => true,
            'sort_order' => 102,
        ]);
        $financeOnlyPlan->entitlements()->createMany([
            [
                'feature_key' => 'business_workspaces',
                'value' => ['mode' => 'multi'],
            ],
            [
                'feature_key' => 'workspace_modules',
                'value' => ['modules' => ['finance']],
            ],
        ]);

        $revoked = false;
        DB::listen(function ($query) use ($tenant, $financeOnlyPlan, &$revoked): void {
            $sql = strtolower(ltrim((string) $query->sql));

            if (! $revoked && str_starts_with($sql, 'insert into') && str_contains($sql, 'operations_parties')) {
                $tenant->subscription()->firstOrFail()->update([
                    'plan_id' => $financeOnlyPlan->getKey(),
                ]);
                $revoked = true;
            }
        });

        try {
            $imports->process($importId);
            $this->fail('Import processing must stop when its module entitlement is revoked between rows.');
        } catch (AuthorizationException) {
            $this->assertTrue($revoked, 'The fixture must revoke the entitlement after the first row is written.');
            $this->assertDatabaseHas('operations_parties', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspaceId,
                'name' => 'First Authorized Customer',
            ]);
            $this->assertDatabaseMissing('operations_parties', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspaceId,
                'name' => 'Second Unauthorized Customer',
            ]);
            $this->assertDatabaseHas('data_imports', [
                'id' => $importId,
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspaceId,
                'status' => 'failed',
            ]);
        } finally {
            // Do not leak the query listener's captured fixture into later tests.
            $revoked = true;
        }
    }

    public function test_preparation_stops_before_next_batch_when_module_entitlement_is_revoked(): void
    {
        Storage::fake('local');
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Prepared batch module entitlement revocation');
        $workspaceId = (int) $workspace->getKey();
        $imports = app(DataImportService::class);

        $lines = ['name,type,email'];
        for ($row = 1; $row <= 501; $row++) {
            $lines[] = sprintf(
                'Prepared Customer %03d,customer,prepared-%03d@example.test',
                $row,
                $row,
            );
        }

        $importId = $imports->upload(
            $workspaceId,
            $owner,
            UploadedFile::fake()->createWithContent(
                'parties.csv',
                implode("\n", $lines)."\n",
            ),
            'parties',
            'prepared-batch-entitlement-revocation-0001',
        );
        $imports->updateMapping(
            $workspaceId,
            $importId,
            $owner,
            ['name' => 'name', 'type' => 'type', 'email' => 'email'],
            'reject',
        );

        $financeOnlyPlan = Plan::query()->create([
            'code' => 'test-prepared-batch-finance-only',
            'name' => 'Prepared Batch Finance Only',
            'tagline' => 'Test-only module entitlement fixture',
            'description' => null,
            'level' => ((int) Plan::query()->max('level')) + 1,
            'is_active' => true,
            'sort_order' => 103,
        ]);
        $financeOnlyPlan->entitlements()->createMany([
            [
                'feature_key' => 'business_workspaces',
                'value' => ['mode' => 'multi'],
            ],
            [
                'feature_key' => 'workspace_modules',
                'value' => ['modules' => ['finance']],
            ],
        ]);

        $revoked = false;
        DB::listen(function ($query) use ($tenant, $financeOnlyPlan, &$revoked): void {
            $sql = strtolower(ltrim((string) $query->sql));

            if (! $revoked
                && str_starts_with($sql, 'insert into')
                && str_contains($sql, 'data_import_rows')) {
                $tenant->subscription()->firstOrFail()->update([
                    'plan_id' => $financeOnlyPlan->getKey(),
                ]);
                $revoked = true;
            }
        });

        try {
            $imports->prepare($importId);
            $this->fail('Import preparation must stop when its module entitlement is revoked between row batches.');
        } catch (AuthorizationException) {
            $this->assertTrue($revoked, 'The fixture must revoke the entitlement after the first prepared batch.');
            $this->assertDatabaseHas('data_imports', [
                'id' => $importId,
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspaceId,
                'status' => 'failed',
            ]);
            $this->assertSame(
                500,
                DB::table('data_import_rows')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspaceId)
                    ->where('import_id', $importId)
                    ->count(),
            );
        } finally {
            // Keep the query listener inert for the remainder of this test process.
            $revoked = true;
        }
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

    public function test_export_stops_and_removes_partial_file_when_module_entitlement_is_revoked_mid_stream(): void
    {
        Storage::fake('local');
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Mid-stream export module entitlement revocation');
        $workspaceId = (int) $workspace->getKey();
        $now = now();
        $parties = [];

        for ($row = 1; $row <= 501; $row++) {
            $parties[] = [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspaceId,
                'code' => null,
                'name' => sprintf('Export entitlement customer %03d', $row),
                'type' => 'customer',
                'phone' => null,
                'email' => null,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($parties, 250) as $batch) {
            DB::table('operations_parties')->insert($batch);
        }

        $exports = app(DataExportService::class);
        $exportId = $exports->create(
            $workspaceId,
            $owner,
            'parties',
            'csv',
            [],
            [],
            'mid-stream-export-module-entitlement-0001',
        );

        $financeOnlyPlan = Plan::query()->create([
            'code' => 'test-mid-stream-export-finance-only',
            'name' => 'Mid-stream Export Finance Only',
            'tagline' => 'Test-only module entitlement fixture',
            'description' => null,
            'level' => ((int) Plan::query()->max('level')) + 1,
            'is_active' => true,
            'sort_order' => 104,
        ]);
        $financeOnlyPlan->entitlements()->createMany([
            [
                'feature_key' => 'business_workspaces',
                'value' => ['mode' => 'multi'],
            ],
            [
                'feature_key' => 'workspace_modules',
                'value' => ['modules' => ['finance']],
            ],
        ]);

        $revoked = false;
        DB::listen(function ($query) use ($tenant, $financeOnlyPlan, &$revoked): void {
            $sql = strtolower(ltrim((string) $query->sql));

            if (! $revoked
                && str_starts_with($sql, 'select')
                && str_contains($sql, 'operations_parties')) {
                $tenant->subscription()->firstOrFail()->update([
                    'plan_id' => $financeOnlyPlan->getKey(),
                ]);
                $revoked = true;
            }
        });

        try {
            $exports->build($exportId);
        } finally {
            // Keep the query listener inert for later assertions and tests.
            $revoked = true;
        }

        $this->assertDatabaseHas('data_exports', [
            'id' => $exportId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'resource_key' => 'parties',
            'status' => 'failed',
            'file_path' => null,
        ]);
        $this->assertSame(
            501,
            DB::table('operations_parties')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->count(),
        );
        Storage::disk('local')->assertDirectoryEmpty(
            'data-exchange/'.$tenant->getKey().'/'.$workspaceId.'/exports',
        );
    }

    public function test_export_rechecks_entitlement_before_completing_after_last_heartbeat(): void
    {
        Storage::fake('local');
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Export finalization module entitlement revocation');
        $workspaceId = (int) $workspace->getKey();
        $now = now();
        $parties = [];

        for ($row = 1; $row <= 501; $row++) {
            $parties[] = [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspaceId,
                'code' => null,
                'name' => sprintf('Export finalization customer %03d', $row),
                'type' => 'customer',
                'phone' => null,
                'email' => null,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($parties, 250) as $batch) {
            DB::table('operations_parties')->insert($batch);
        }

        $exports = app(DataExportService::class);
        $exportId = $exports->create(
            $workspaceId,
            $owner,
            'parties',
            'csv',
            [],
            [],
            'finalization-export-module-entitlement-0001',
        );

        $financeOnlyPlan = Plan::query()->create([
            'code' => 'test-finalization-export-finance-only',
            'name' => 'Finalization Export Finance Only',
            'tagline' => 'Test-only module entitlement fixture',
            'description' => null,
            'level' => ((int) Plan::query()->max('level')) + 1,
            'is_active' => true,
            'sort_order' => 105,
        ]);
        $financeOnlyPlan->entitlements()->createMany([
            [
                'feature_key' => 'business_workspaces',
                'value' => ['mode' => 'multi'],
            ],
            [
                'feature_key' => 'workspace_modules',
                'value' => ['modules' => ['finance']],
            ],
        ]);

        $revoked = false;
        DB::listen(function ($query) use ($tenant, $financeOnlyPlan, &$revoked): void {
            $sql = strtolower(ltrim((string) $query->sql));
            $where = strstr($sql, ' where ');

            if (! $revoked
                && str_starts_with($sql, 'update')
                && is_string($where)
                && str_contains($where, 'processing_token')) {
                // The resource was authorized at the heartbeat. Revoke it after
                // the heartbeat, while the last 501st row is still being written.
                $tenant->subscription()->firstOrFail()->update([
                    'plan_id' => $financeOnlyPlan->getKey(),
                ]);
                $revoked = true;
            }
        });

        try {
            $exports->build($exportId);
        } finally {
            $revoked = true;
        }

        $this->assertDatabaseHas('data_exports', [
            'id' => $exportId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'resource_key' => 'parties',
            'status' => 'failed',
            'file_path' => null,
        ]);
        Storage::disk('local')->assertDirectoryEmpty(
            'data-exchange/'.$tenant->getKey().'/'.$workspaceId.'/exports',
        );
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
            'status' => 'active',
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

    public function test_branch_scoped_inventory_balance_movement_and_event_exports_preserve_privacy(): void
    {
        Storage::fake('local');
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Inventory traceability export');
        $workspaceId = (int) $workspace->getKey();
        $branchService = app(CreateBranch::class);
        $allowedBranch = $branchService->execute($workspace, $owner, [
            'name' => 'شعبه رهگیری مجاز',
            'code' => 'TRACE-EXPORT-A',
        ]);
        $otherBranch = $branchService->execute($workspace, $owner, [
            'name' => 'شعبه رهگیری دیگر',
            'code' => 'TRACE-EXPORT-B',
        ]);

        $staff = User::factory()->create();
        $tenant->users()->attach($staff->getKey(), ['role' => 'member']);
        $workspace->users()->attach($staff->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        app(ManageBranchMembers::class)->add(
            $allowedBranch,
            $owner,
            (int) $staff->getKey(),
            'employee',
        );

        app(CurrentTenant::class)->set($tenant);
        $operations = app(SharedOperationsService::class);
        $allowedWarehouseId = $operations->storeWarehouse($workspaceId, $owner, [
            'code' => 'TRACE-WH-A',
            'name' => 'انبار رهگیری مجاز',
            'branch_id' => $allowedBranch->getKey(),
        ]);
        $otherWarehouseId = $operations->storeWarehouse($workspaceId, $owner, [
            'code' => 'TRACE-WH-B',
            'name' => 'انبار رهگیری دیگر',
            'branch_id' => $otherBranch->getKey(),
        ]);

        // The current development schema uses movement-linked traceability identities;
        // the legacy warehouse-owned traceability export tables are intentionally absent.
        // Validate the supported branch-scoped inventory export on that schema while
        // retaining the full legacy lot/event export assertions below for older schemas.
        if (! \Illuminate\Support\Facades\Schema::hasColumn('operations_inventory_traceability_units', 'warehouse_id')) {
            $allowedProductId = $operations->storeProduct($workspaceId, $owner, [
                'idempotency_key' => 'traceability-export-modern-product-a-0001',
                'name' => 'کالای موجودی شعبه مجاز',
                'type' => 'product',
                'unit' => 'عدد',
                'track_inventory' => true,
            ]);
            $otherProductId = $operations->storeProduct($workspaceId, $owner, [
                'idempotency_key' => 'traceability-export-modern-product-b-0001',
                'name' => 'کالای موجودی شعبه دیگر',
                'type' => 'product',
                'unit' => 'عدد',
                'track_inventory' => true,
            ]);
            $allowedProductSku = (string) DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('id', $allowedProductId)
                ->value('sku');
            $otherProductSku = (string) DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('id', $otherProductId)
                ->value('sku');

            $operations->adjustInventory($workspaceId, $owner, [
                'product_id' => $allowedProductId,
                'warehouse_id' => $allowedWarehouseId,
                'direction' => 'in',
                'quantity' => '9.0000',
                'reason' => 'PRIVATE-ALLOWED-BRANCH-REASON',
                'idempotency_key' => 'traceability-export-modern-movement-a-0001',
            ]);
            $operations->adjustInventory($workspaceId, $owner, [
                'product_id' => $otherProductId,
                'warehouse_id' => $otherWarehouseId,
                'direction' => 'in',
                'quantity' => '6.0000',
                'reason' => 'PRIVATE-OTHER-BRANCH-REASON',
                'idempotency_key' => 'traceability-export-modern-movement-b-0001',
            ]);

            $exports = app(DataExportService::class);
            $catalog = $exports->resourceCatalog();
            $this->assertSame('operations.view', $catalog['inventory']['permission']);
            $exportId = $exports->create(
                $workspaceId,
                $staff,
                'inventory',
                'csv',
                ['branch_id' => (int) $allowedBranch->getKey()],
                [],
                'traceability-export-modern-branch-scope-0001',
            );
            $exports->build($exportId);

            $export = DB::table('data_exports')->where('id', $exportId)->firstOrFail();
            $this->assertSame('completed', $export->status);
            $this->assertSame(1, (int) $export->rows_exported);
            $this->assertSame(
                [(int) $allowedBranch->getKey()],
                json_decode((string) $export->branch_scope_snapshot, true),
            );
            $csv = Storage::disk('local')->get($export->file_path);
            $csvRows = array_map(
                'str_getcsv',
                preg_split('/\\r\\n|\\r|\\n/', trim($csv)) ?: [],
            );
            $this->assertCount(2, $csvRows, 'The branch-scoped inventory export must contain only its header and allowed branch row.');
            $this->assertSame($allowedProductSku, $csvRows[1][0]);
            $this->assertSame('9', $csvRows[1][5]);
            $this->assertSame('0', $csvRows[1][6]);
            $this->assertSame('9', $csvRows[1][7]);
            $this->assertStringNotContainsString($otherProductSku, $csv);
            $this->assertStringNotContainsString('PRIVATE-ALLOWED-BRANCH-REASON', $csv);
            $this->assertStringNotContainsString('PRIVATE-ALLOWED-BRANCH-REASON', $csv);
            $this->assertStringNotContainsString('PRIVATE-OTHER-BRANCH-REASON', $csv);

            return;
        }

        $lotProductId = $operations->storeProduct($workspaceId, $owner, [
            'idempotency_key' => 'traceability-export-lot-product-0001',
            'sku' => 'TRACE-LOT-A',
            'name' => 'کالای بچ‌محور',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
            'tracking_mode' => 'lot',
        ]);
        $serialProductId = $operations->storeProduct($workspaceId, $owner, [
            'idempotency_key' => 'traceability-export-serial-product-0001',
            'sku' => 'TRACE-SERIAL-A',
            'name' => 'کالای سریالی',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
            'tracking_mode' => 'serial',
        ]);
        $foreignProductId = $operations->storeProduct($workspaceId, $owner, [
            'idempotency_key' => 'traceability-export-foreign-product-0001',
            'sku' => 'TRACE-LOT-B',
            'name' => 'کالای شعبه دیگر',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
            'tracking_mode' => 'lot',
        ]);
        // Product SKUs are intentionally generated server-side; compare the
        // export against the persisted identifiers rather than ignored input.
        $allowedProductSku = (string) DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('id', $lotProductId)
            ->value('sku');
        $otherProductSku = (string) DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('id', $foreignProductId)
            ->value('sku');
        $this->assertNotSame('', $allowedProductSku);
        $this->assertNotSame('', $otherProductSku);
        $this->assertNotSame($allowedProductSku, $otherProductSku);

        $insertTraceUnit = function (
            int $productId,
            int $warehouseId,
            string $mode,
            ?string $lot,
            ?string $serial,
            string $received,
            string $remaining,
        ) use ($tenant, $workspace, $owner): int {
            return (int) DB::table('operations_inventory_traceability_units')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'tracking_mode' => $mode,
                'lot_number' => $lot,
                'serial_number' => $serial,
                'expires_on' => $mode === 'lot' ? '2027-12-31' : null,
                'received_quantity' => $received,
                'remaining_quantity' => $remaining,
                'origin_unit_id' => null,
                'source_type' => 'purchase_receipt',
                'source_id' => null,
                'source_item_id' => null,
                'created_by' => $owner->getKey(),
                'received_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        };

        $lotUnitId = $insertTraceUnit(
            $lotProductId,
            $allowedWarehouseId,
            'lot',
            'LOT-EXPORT-A-001',
            null,
            '12.0000',
            '9.0000',
        );
        $serialUnitId = $insertTraceUnit(
            $serialProductId,
            $allowedWarehouseId,
            'serial',
            null,
            'SERIAL-EXPORT-A-001',
            '1.0000',
            '1.0000',
        );
        $insertTraceUnit(
            $foreignProductId,
            $otherWarehouseId,
            'lot',
            'LOT-EXPORT-OTHER-BRANCH',
            null,
            '6.0000',
            '6.0000',
        );

        $reservationId = (int) DB::table('operations_stock_reservations')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'warehouse_id' => $allowedWarehouseId,
            'product_id' => $lotProductId,
            'sale_order_id' => null,
            'reference' => 'TRACE-EXPORT-HOLD-001',
            'reason' => 'Reserved for export verification',
            'quantity' => '2.0000',
            'status' => 'reserved',
            'request_key' => 'traceability-export-reservation-request-0001',
            'request_payload_hash' => hash('sha256', 'traceability-export-request'),
            'idempotency_key' => 'traceability-export-reservation-0001',
            'payload_hash' => hash('sha256', 'traceability-export-reservation-payload'),
            'created_by' => $owner->getKey(),
            'released_at' => null,
            'consumed_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('operations_stock_reservation_traceability_allocations')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'reservation_id' => $reservationId,
            'traceability_unit_id' => $lotUnitId,
            'quantity' => '2.0000',
            'created_by' => $owner->getKey(),
            'created_at' => now(),
        ]);

        DB::table('operations_inventory_movements')->insert([
            [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspaceId,
                'warehouse_id' => $allowedWarehouseId,
                'product_id' => $lotProductId,
                'type' => 'sale',
                'reason' => 'PRIVATE-MOVEMENT-REASON-SHOULD-NOT-EXPORT',
                'quantity' => '-1.0000',
                'reference_type' => 'sale_order',
                'reference_id' => 10,
                'unit_cost' => '999999.0000',
                'total_cost' => '999999.0000',
                'valuation_currency' => 'IRR',
                'idempotency_key' => 'traceability-export-movement-a-0001',
                'created_by' => $owner->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspaceId,
                'warehouse_id' => $otherWarehouseId,
                'product_id' => $foreignProductId,
                'type' => 'purchase_receipt',
                'reason' => 'PRIVATE-OTHER-BRANCH-MOVEMENT',
                'quantity' => '6.0000',
                'reference_type' => 'purchase_receipt',
                'reference_id' => 11,
                'unit_cost' => '777777.0000',
                'total_cost' => '777777.0000',
                'valuation_currency' => 'IRR',
                'idempotency_key' => 'traceability-export-movement-b-0001',
                'created_by' => $owner->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $exports = app(DataExportService::class);
        $catalog = $exports->resourceCatalog();
        $this->assertSame('operations.view', $catalog['inventory_traceability']['permission']);
        $exportId = $exports->create(
            $workspaceId,
            $staff,
            'inventory_traceability',
            'csv',
            ['branch_id' => (int) $allowedBranch->getKey()],
            [],
            'traceability-export-branch-scope-0001',
        );
        $exports->build($exportId);

        $export = DB::table('data_exports')->where('id', $exportId)->firstOrFail();
        $this->assertSame('completed', $export->status);
        $this->assertSame(2, (int) $export->rows_exported);
        $this->assertSame(
            [(int) $allowedBranch->getKey()],
            json_decode((string) $export->branch_scope_snapshot, true),
        );

        $csv = Storage::disk('local')->get($export->file_path);
        $this->assertStringContainsString('LOT-EXPORT-A-001', $csv);
        $this->assertStringContainsString('SERIAL-EXPORT-A-001', $csv);
        $this->assertStringNotContainsString('LOT-EXPORT-OTHER-BRANCH', $csv);
        $this->assertStringContainsString('2.0000', $csv);
        $this->assertStringContainsString('7.0000', $csv);
        $this->assertDatabaseHas('operations_inventory_traceability_units', [
            'id' => $serialUnitId,
            'serial_number' => 'SERIAL-EXPORT-A-001',
        ]);

        $this->assertSame('operations.view', $catalog['inventory_movements']['permission']);
        app(CurrentTenant::class)->set($tenant);
        $movementExportId = $exports->create(
            $workspaceId,
            $staff,
            'inventory_movements',
            'csv',
            ['branch_id' => (int) $allowedBranch->getKey()],
            [],
            'inventory-movements-export-branch-scope-0001',
        );
        $exports->build($movementExportId);

        $movementExport = DB::table('data_exports')->where('id', $movementExportId)->firstOrFail();
        $this->assertSame('completed', $movementExport->status);
        $this->assertSame(1, (int) $movementExport->rows_exported);
        $movementCsv = Storage::disk('local')->get($movementExport->file_path);
        $this->assertStringContainsString($allowedProductSku, $movementCsv);
        $this->assertStringContainsString('-1.0000', $movementCsv);
        $this->assertStringContainsString('sale_order', $movementCsv);
        $this->assertStringNotContainsString($otherProductSku, $movementCsv);
        $this->assertStringNotContainsString('PRIVATE-MOVEMENT-REASON', $movementCsv);
        $this->assertStringNotContainsString('999999.0000', $movementCsv);
        $this->assertStringNotContainsString('IRR', $movementCsv);

        $allowedMovementId = (int) DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('idempotency_key', 'traceability-export-movement-a-0001')
            ->value('id');
        $otherMovementId = (int) DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('idempotency_key', 'traceability-export-movement-b-0001')
            ->value('id');
        $foreignTraceUnitId = (int) DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('lot_number', 'LOT-EXPORT-OTHER-BRANCH')
            ->value('id');
        $crossBranchMovementId = (int) DB::table('operations_inventory_movements')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'warehouse_id' => $allowedWarehouseId,
            'product_id' => $lotProductId,
            'type' => 'transfer_out',
            'reason' => 'PRIVATE-CROSS-BRANCH-TRANSFER',
            'quantity' => '-1.0000',
            'reference_type' => 'branch_transfer',
            'reference_id' => 12,
            'unit_cost' => '400000.0000',
            'total_cost' => '400000.0000',
            'valuation_currency' => 'IRR',
            'idempotency_key' => 'traceability-export-cross-branch-movement-0001',
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('operations_inventory_traceability_events')->insert([
            [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspaceId,
                'traceability_unit_id' => $lotUnitId,
                'inventory_movement_id' => $allowedMovementId,
                'event_type' => 'sale_out',
                'quantity' => '1.0000',
                'from_warehouse_id' => $allowedWarehouseId,
                'to_warehouse_id' => null,
                'source_type' => 'sale_order',
                'source_id' => 10,
                'source_item_id' => 100,
                'reverses_event_id' => null,
                'idempotency_key' => 'traceability-export-event-a-0001',
                'created_by' => $owner->getKey(),
                'occurred_at' => now(),
                'created_at' => now(),
            ],
            [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspaceId,
                'traceability_unit_id' => $foreignTraceUnitId,
                'inventory_movement_id' => $otherMovementId,
                'event_type' => 'purchase_receipt_in',
                'quantity' => '6.0000',
                'from_warehouse_id' => null,
                'to_warehouse_id' => $otherWarehouseId,
                'source_type' => 'purchase_receipt',
                'source_id' => 11,
                'source_item_id' => 110,
                'reverses_event_id' => null,
                'idempotency_key' => 'traceability-export-event-b-0001',
                'created_by' => $owner->getKey(),
                'occurred_at' => now(),
                'created_at' => now(),
            ],
            [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspaceId,
                'traceability_unit_id' => $lotUnitId,
                'inventory_movement_id' => $crossBranchMovementId,
                'event_type' => 'transfer_out',
                'quantity' => '1.0000',
                'from_warehouse_id' => $allowedWarehouseId,
                'to_warehouse_id' => $otherWarehouseId,
                'source_type' => 'branch_transfer',
                'source_id' => 12,
                'source_item_id' => 120,
                'reverses_event_id' => null,
                'idempotency_key' => 'traceability-export-event-cross-branch-0001',
                'created_by' => $owner->getKey(),
                'occurred_at' => now(),
                'created_at' => now(),
            ],
        ]);

        $this->assertSame('operations.view', $catalog['inventory_traceability_events']['permission']);
        // Building an export executes a worker-style tenant context boundary.
        app(CurrentTenant::class)->set($tenant);
        $eventExportId = $exports->create(
            $workspaceId,
            $staff,
            'inventory_traceability_events',
            'csv',
            ['branch_id' => (int) $allowedBranch->getKey()],
            [],
            'traceability-events-export-branch-scope-0001',
        );
        $exports->build($eventExportId);

        $eventExport = DB::table('data_exports')->where('id', $eventExportId)->firstOrFail();
        $this->assertSame('completed', $eventExport->status);
        $this->assertSame(1, (int) $eventExport->rows_exported);
        $eventCsv = Storage::disk('local')->get($eventExport->file_path);
        $this->assertStringContainsString('LOT-EXPORT-A-001', $eventCsv);
        $this->assertStringContainsString('sale_out', $eventCsv);
        $this->assertStringContainsString('انبار رهگیری مجاز', $eventCsv);
        $this->assertStringNotContainsString('LOT-EXPORT-OTHER-BRANCH', $eventCsv);
        $this->assertStringNotContainsString('انبار رهگیری دیگر', $eventCsv);
        $this->assertStringNotContainsString('branch_transfer', $eventCsv);
        $this->assertStringNotContainsString('PRIVATE-CROSS-BRANCH-TRANSFER', $eventCsv);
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
        app(CurrentTenant::class)->set($tenant);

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
}
