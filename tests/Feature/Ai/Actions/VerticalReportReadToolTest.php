<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class VerticalReportReadToolTest extends TestCase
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

    public function test_store_report_tool_reads_real_inventory_and_only_returns_the_safe_report_dto(): void
    {
        [$owner, , $workspace, $context] = $this->createBusinessContext();
        $operations = app(SharedOperationsService::class);

        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'ai-vertical-product-0001',
            'sku' => 'AI-REPORT-001',
            'name' => 'کالای واقعی گزارش',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'AI-REPORT-WH',
            'name' => 'انبار گزارش AI',
        ]);
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '3.0000',
            'reason' => 'موجودی اولیه برای گزارش AI',
            'idempotency_key' => 'ai-vertical-stock-0001',
        ]);

        $result = app(ToolRegistry::class)->preview(
            'vertical.report.read',
            ['vertical' => 'store'],
            $context,
        );

        $this->assertSame('store', $result['vertical']);
        $this->assertSame($workspace->name, $result['workspace_name']);
        $this->assertSame('اقلام دارای موجودی', $result['metrics'][2]['label']);
        $this->assertSame('1', $result['metrics'][2]['value']);
        $this->assertArrayNotHasKey('reportUrl', $result);
        $this->assertSame('فروش ناخالص ثبت‌شده؛ مبالغ برگشت از این شاخص کسر نشده‌اند.', $result['financial_note']);
        $this->assertSame('کالاهای پرفروش بر اساس تعداد', $result['breakdown_title']);
        $this->assertSame([], $result['breakdown']);
        $this->assertSame('', $result['details_title']);
        $this->assertSame([], $result['details']);
        $this->assertArrayNotHasKey('product_id', $result);
        $this->assertArrayNotHasKey('customer_name', $result);
    }

    public function test_branch_required_vertical_report_rejects_missing_branch_id(): void
    {
        [, , , $context] = $this->createBusinessContext();

        $this->expectException(ValidationException::class);
        app(ToolRegistry::class)->preview(
            'vertical.report.read',
            ['vertical' => 'restaurant'],
            $context,
        );
    }

    public function test_vertical_report_accepts_the_maximum_ninety_three_calendar_days(): void
    {
        [, , , $context] = $this->createBusinessContext();

        $result = app(ToolRegistry::class)->preview(
            'vertical.report.read',
            [
                'vertical' => 'store',
                'from' => '2026-01-01',
                'to' => '2026-04-03',
            ],
            $context,
        );

        $this->assertSame('2026-01-01', $result['from']);
        $this->assertSame('2026-04-03', $result['to']);
    }

    public function test_vertical_report_rejects_ranges_longer_than_ninety_three_days(): void
    {
        [, , , $context] = $this->createBusinessContext();

        $this->expectException(ValidationException::class);
        app(ToolRegistry::class)->preview(
            'vertical.report.read',
            [
                'vertical' => 'store',
                'from' => '2026-01-01',
                'to' => '2026-04-04',
            ],
            $context,
        );
    }

    /** @return array{0: User, 1: Tenant, 2: Workspace, 3: array<string, mixed>} */
    private function createBusinessContext(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای گزارش عمودی AI'],
            [
                'name' => 'سازمان گزارش عمودی AI',
                'business_type' => 'retail',
            ],
        );
        $this->workspaceContext->set($workspace);

        return [
            $owner,
            $tenant,
            $workspace,
            [
                'user' => $owner,
                'tenant' => $tenant,
                'workspace' => $workspace,
                'request_id' => 'vertical-report-owner-request',
            ],
        ];
    }
}

