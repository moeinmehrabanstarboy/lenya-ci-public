<?php

namespace Tests\Feature\DataExchange;

use App\Models\Plan;
use App\Models\User;
use App\Services\DataExchange\DataExportService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class FinancialDocumentExportAdapterTest extends TestCase
{
    use RefreshDatabase;

    public function test_financial_payables_and_receivables_are_registered_as_finance_only_exports(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Financial export catalog'],
            ['name' => 'Financial export organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        $catalog = app(DataExportService::class)->resourceCatalog();

        $this->assertArrayHasKey('financial_payables', $catalog);
        $this->assertArrayHasKey('financial_receivables', $catalog);
        $this->assertSame('finance.view', $catalog['financial_payables']['permission']);
        $this->assertSame('finance.view', $catalog['financial_receivables']['permission']);
        $this->assertArrayHasKey('remaining_amount', $catalog['financial_payables']['columns']);
        $this->assertArrayHasKey('due_date', $catalog['financial_receivables']['columns']);
    }
}
