<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\User;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class WorkspaceFinancialDocumentsReadToolTest extends TestCase
{
    use RefreshDatabase;

    private CurrentWorkspace $workspaceContext;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(CurrentTenant::class, new CurrentTenant);
        $this->workspaceContext = new CurrentWorkspace;
        $this->workspaceContext = new CurrentWorkspace;
        app()->instance(CurrentWorkspace::class, $this->workspaceContext);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_payables_and_receivables_reads_return_only_minimized_document_summaries(): void
    {
        [$owner, $tenant, $workspace, $purchaseId, $saleId] = $this->createDocuments();
        $context = $this->trustedContext($owner, $tenant, $workspace);

        $payables = app(ToolRegistry::class)->preview('finance.payables.read', [
            'search' => 'AP-',
            'limit' => 10,
        ], $context);
        $receivables = app(ToolRegistry::class)->preview('finance.receivables.read', [
            'search' => 'AR-',
            'limit' => 10,
        ], $context);

        $this->assertSame('payables', $payables['kind']);
        $this->assertSame(1, $payables['total']);
        $this->assertSame('AP-'.(string) DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseId)
            ->value('purchase_receipt_id'), $payables['documents'][0]['number']);
        $this->assertSame('draft', $payables['documents'][0]['status']);
        $this->assertSame('8000.0000', $payables['documents'][0]['total_amount']);
        $this->assertSame('0.0000', $payables['documents'][0]['settled_amount']);
        $this->assertSame('8000.0000', $payables['documents'][0]['remaining_amount']);

        $this->assertSame('receivables', $receivables['kind']);
        $this->assertSame(1, $receivables['total']);
        $this->assertSame('AR-'.$saleId, $receivables['documents'][0]['number']);
        $this->assertSame('open', $receivables['documents'][0]['status']);
        $this->assertSame('4000.0000', $receivables['documents'][0]['total_amount']);
        $this->assertSame('0.0000', $receivables['documents'][0]['settled_amount']);
        $this->assertSame('4000.0000', $receivables['documents'][0]['remaining_amount']);

        foreach ([$payables, $receivables] as $result) {
            $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            foreach ([
                'tenant_id',
                'workspace_id',
                'supplier_party_id',
                'customer_party_id',
                'journal_entry_id',
                'financial_account_id',
                'created_by',
                'payments',
                'note',
                'phone',
                'email',
            ] as $forbidden) {
                $this->assertStringNotContainsString($forbidden, $encoded);
            }
            $this->assertArrayNotHasKey('id', $result['documents'][0]);
        }
    }

    public function test_financial_documents_read_denies_users_without_tenant_membership(): void
    {
        [$owner, $tenant, $workspace] = $this->createDocuments();
        $outsider = User::factory()->create();
        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview(
            'finance.payables.read',
            [],
            $this->trustedContext($outsider, $tenant, $workspace),
        );
    }


    public function test_financial_documents_tool_rejects_stale_disabled_account_context(): void
    {
        [$owner, $tenant, $workspace] = $this->createDocuments();
        $staleOwner = User::query()->findOrFail($owner->getKey());
        $context = $this->trustedContext($staleOwner, $tenant, $workspace);

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview('finance.payables.read', [], $context);
    }


    private function createDocuments(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => Plan::query()->where('code', 'growth')->value('id'),
        ]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای اسناد مالی'],
            ['name' => 'سازمان اسناد مالی', 'business_type' => 'retail'],
        );
        $this->workspaceContext->set($workspace);

        $operations = app(SharedOperationsService::class);
        $workspaceId = (int) $workspace->getKey();
        $warehouseId = $operations->storeWarehouse($workspaceId, $owner, [
            'name' => 'انبار اسناد مالی',
        ]);
        $productId = $operations->storeProduct($workspaceId, $owner, [
            'name' => 'خدمت آزمون اسناد مالی',
            'type' => 'service',
            'unit' => 'عدد',
            'track_inventory' => false,
            'idempotency_key' => 'financial-documents-product-0001',
        ]);
        $supplierId = $operations->storeParty($workspaceId, $owner, [
            'name' => 'تأمین‌کننده آزمایش',
            'type' => 'supplier',
        ]);
        $purchaseId = $operations->createPurchase($workspaceId, $owner, [
            'warehouse_id' => $warehouseId,
            'party_id' => $supplierId,
            'currency' => 'IRR',
            'idempotency_key' => 'financial-documents-purchase-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => 2,
                'unit_price' => 4000,
            ]],
        ]);
        $purchaseItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('purchase_order_id', $purchaseId)
            ->value('id');
        $operations->receivePurchase($workspaceId, $purchaseId, $owner, [
            'idempotency_key' => 'financial-documents-receipt-0001',
            'items' => [['order_item_id' => $purchaseItemId, 'quantity' => 2]],
        ]);

        $saleId = $operations->createSale($workspaceId, $owner, [
            'warehouse_id' => $warehouseId,
            'currency' => 'IRR',
            'idempotency_key' => 'financial-documents-sale-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => 1,
                'unit_price' => 4000,
            ]],
        ]);
        $operations->postSale($workspaceId, $saleId, $owner, []);

        return [$owner, $tenant, $workspace, $purchaseId, $saleId];
    }

    private function trustedContext(User $user, $tenant, $workspace): array
    {
        return [
            'request_id' => (string) Str::uuid(),
            'user' => $user,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_scope' => 'workspace',
        ];
    }
}
