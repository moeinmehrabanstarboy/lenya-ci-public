<?php

namespace Tests\Feature\DataExchange;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\DataExchange\DataExportService;
use App\Services\DataExchange\ExportAdapter;
use App\Services\DataExchange\ExportAdapterRegistry;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class DataExportPermanentFailureTest extends TestCase
{
    use RefreshDatabase;

    public function test_permanent_snapshot_validation_failure_marks_export_failed_and_removes_partial_file(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        Storage::fake('local');

        $adapter = new class implements ExportAdapter {
            public function key(): string
            {
                return 'test_invalid_snapshot';
            }

            public function label(): string
            {
                return 'Invalid snapshot test';
            }

            public function permission(): string
            {
                return 'finance.view';
            }

            public function columns(): array
            {
                return ['value' => 'Value'];
            }

            public function rows(
                int $tenantId,
                int $workspaceId,
                array $filters,
                ?array $allowedBranchIds,
            ): iterable {
                yield ['partial-row'];
                throw ValidationException::withMessages([
                    'resource_key' => 'The immutable snapshot is invalid.',
                ]);
            }
        };

        app()->instance(
            ExportAdapterRegistry::class,
            new ExportAdapterRegistry([$adapter]),
        );

        $exportId = (int) DB::table('data_exports')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'resource_key' => $adapter->key(),
            'format' => 'csv',
            'filters' => json_encode([], JSON_THROW_ON_ERROR),
            'columns' => json_encode(['value'], JSON_THROW_ON_ERROR),
            'disk' => 'local',
            'file_path' => null,
            'status' => 'queued',
            'rows_exported' => 0,
            'created_by' => $owner->getKey(),
            'completed_at' => null,
            'error_message' => null,
            'download_expires_at' => null,
            'idempotency_key' => 'permanent-export-validation-0001',
            'processing_at' => null,
            'processing_token' => null,
            'branch_scope_snapshot' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(DataExportService::class)->build($exportId);

        $export = DB::table('data_exports')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $exportId)
            ->first();

        $this->assertNotNull($export);
        $this->assertSame('failed', $export->status);
        $this->assertNull($export->processing_at);
        $this->assertNull($export->processing_token);
        $this->assertNull($export->file_path);
        $this->assertSame('ساخت خروجی پس از تلاش‌های مجاز ناموفق بود.', $export->error_message);
        $this->assertSame([], Storage::disk('local')->allFiles(
            'data-exchange/'.$tenant->getKey().'/'.$workspace->getKey().'/exports',
        ));
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'data.export.failed',
            'subject_type' => 'data_export',
            'subject_id' => $exportId,
        ]);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function business(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Data export failure workspace'],
            ['name' => 'Data export failure organization', 'business_type' => 'retail'],
        );

        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }
}
