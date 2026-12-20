<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Jobs\CreateDataExportJob;
use App\Models\Plan;
use App\Models\User;
use App\Services\DataExchange\DataExportService;
use App\Services\DataExchange\DataImportService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class DataExchangeStatusReadToolTest extends TestCase
{
    use RefreshDatabase;

    private CurrentWorkspace $workspaceContext;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(CurrentTenant::class, new CurrentTenant);
        $this->workspaceContext = new CurrentWorkspace;
        app()->instance(CurrentWorkspace::class, $this->workspaceContext);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_read_returns_limited_import_export_status_without_file_or_payload_metadata(): void
    {
        Storage::fake('local');
        Bus::fake();

        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        $workspaceId = (int) $workspace->getKey();

        $importId = app(DataImportService::class)->upload(
            $workspaceId,
            $owner,
            UploadedFile::fake()->createWithContent('private-party-file.csv', "name,type\nTest Customer,customer\n"),
            'parties',
            'data-exchange-status-import-0001',
        );
        $exportId = app(DataExportService::class)->create(
            $workspaceId,
            $owner,
            'parties',
            'csv',
            [],
            [],
            'data-exchange-status-export-0001',
        );

        $this->assertDatabaseHas('data_imports', [
            'id' => $importId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'status' => 'uploaded',
        ]);
        Bus::assertDispatched(CreateDataExportJob::class, fn ($job): bool => $job->exportId === $exportId);

        $keys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertContains('data.exchange.status.read', $keys);

        $result = app(ToolRegistry::class)->preview('data.exchange.status.read', ['limit' => 10], $context);
        $this->assertSame($workspace->name, $result['workspace_name']);
        $this->assertSame(1, $result['imports_total']);
        $this->assertSame(1, $result['exports_total']);
        $this->assertSame(1, $result['imports_returned']);
        $this->assertSame(1, $result['exports_returned']);
        $this->assertNotSame('', $result['imports'][0]['status']);
        $this->assertNotSame('', $result['exports'][0]['status']);
        $this->assertSame('parties', $result['imports'][0]['resource']);
        $this->assertSame('csv', $result['exports'][0]['format']);

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            'private-party-file.csv',
            'file_path',
            'error_message',
            'idempotency_key',
            'tenant_id',
            'workspace_id',
            'column_mapping',
            'source_data',
            'download_url',
            'storage_disk',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encoded);
        }
        foreach (['id', 'original_name', 'file_path', 'error_message'] as $forbidden) {
            $this->assertArrayNotHasKey($forbidden, $result['imports'][0]);
        }
        foreach (['id', 'file_path', 'error_message', 'download_expires_at'] as $forbidden) {
            $this->assertArrayNotHasKey($forbidden, $result['exports'][0]);
        }
    }

    public function test_data_exchange_status_read_denies_users_without_tenant_membership(): void
    {
        [, $tenant, $workspace, $context] = $this->createBusinessContext();
        $outsider = User::factory()->create();

        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview(
            'data.exchange.status.read',
            [],
            [...$context, 'user' => $outsider],
        );
    }

    public function test_workspace_members_without_workspace_wide_role_do_not_receive_data_exchange_status_tool(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $keys = array_column(app(ToolRegistry::class)->availableTo([
            ...$context,
            'user' => $member,
        ]), 'key');

        $this->assertNotContains('data.exchange.status.read', $keys);
    }

    private function createBusinessContext(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => Plan::query()->where('code', 'growth')->value('id'),
        ]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای وضعیت تبادل داده'],
            ['name' => 'سازمان تبادل داده', 'business_type' => 'retail'],
        );
        $this->workspaceContext->set($workspace);

        return [
            $owner,
            $tenant,
            $workspace,
            [
                'request_id' => (string) Str::uuid(),
                'user' => $owner,
                'tenant' => $tenant,
                'workspace' => $workspace,
                'tenant_id' => (int) $tenant->getKey(),
                'workspace_id' => (int) $workspace->getKey(),
                'conversation_scope' => 'workspace',
            ],
        ];
    }
}
