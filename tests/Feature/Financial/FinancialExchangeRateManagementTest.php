<?php

namespace Tests\Feature\Financial;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\ManageWorkspaceExchangeRates;
use App\Services\Financial\ResolveFinancialExchangeRate;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FinancialExchangeRateManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_admin_can_record_immutable_effective_dated_rate_revisions(): void
    {
        [$owner, $tenant, $workspace] = $this->createFinancialWorkspace();
        $service = app(ManageWorkspaceExchangeRates::class);

        $first = $service->record($workspace, $owner, [
            'quote_currency' => 'EUR',
            'rate' => '1.0800',
            'effective_on' => '2026-01-01',
            'source' => 'manual',
            'source_reference' => '',
        ]);
        $second = $service->record($workspace, $owner, [
            'quote_currency' => 'EUR',
            'rate' => '1.0950',
            'effective_on' => '2026-01-01',
            'source' => 'contractual_reference',
            'source_reference' => 'contract-rate-schedule-2026',
        ]);

        $this->assertNotSame($first, $second);
        $this->assertDatabaseHas('financial_exchange_rates', [
            'id' => $first,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'base_currency' => 'USD',
            'quote_currency' => 'EUR',
            'rate' => '1.0800',
            'revision' => 1,
        ]);
        $this->assertDatabaseHas('financial_exchange_rates', [
            'id' => $second,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'rate' => '1.0950',
            'revision' => 2,
        ]);
        $this->assertSame(2, DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'financial.exchange_rate.recorded')
            ->count());
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'financial.exchange_rate.recorded',
            'subject_type' => 'financial_exchange_rate',
            'subject_id' => $second,
        ]);

        try {
            DB::table('financial_exchange_rates')->where('id', $first)->update(['rate' => '9.9999']);
            $this->fail('Exchange-rate history must reject updates.');
        } catch (QueryException) {
            $this->assertDatabaseHas('financial_exchange_rates', ['id' => $first, 'rate' => '1.0800']);
        }

        try {
            DB::table('financial_exchange_rates')->where('id', $first)->delete();
            $this->fail('Exchange-rate history must reject deletes.');
        } catch (QueryException) {
            $this->assertDatabaseHas('financial_exchange_rates', ['id' => $first]);
        }

        try {
            (require database_path('migrations/2026_12_21_133000_create_financial_exchange_rates.php'))->down();
            $this->fail('Exchange-rate migration rollback must retain immutable rate history.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('immutable financial evidence', $exception->getMessage());
        }

        $this->assertDatabaseHas('financial_exchange_rates', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $first,
            'rate' => '1.0800',
        ]);
    }

    public function test_rate_resolver_uses_latest_revision_on_or_before_the_document_date(): void
    {
        [$owner, , $workspace] = $this->createFinancialWorkspace();
        $service = app(ManageWorkspaceExchangeRates::class);
        $service->record($workspace, $owner, [
            'quote_currency' => 'EUR',
            'rate' => '1.0500',
            'effective_on' => '2026-01-01',
            'source' => 'manual',
        ]);
        $service->record($workspace, $owner, [
            'quote_currency' => 'EUR',
            'rate' => '1.0700',
            'effective_on' => '2026-02-01',
            'source' => 'manual',
        ]);
        $service->record($workspace, $owner, [
            'quote_currency' => 'EUR',
            'rate' => '1.0750',
            'effective_on' => '2026-02-01',
            'source' => 'manual',
        ]);

        $resolver = app(ResolveFinancialExchangeRate::class);
        $this->assertSame(
            '1.0500',
            $resolver->execute((int) $workspace->tenant_id, (int) $workspace->getKey(), 'USD', 'EUR', '2026-01-31'),
        );
        $this->assertSame(
            '1.0750',
            $resolver->execute((int) $workspace->tenant_id, (int) $workspace->getKey(), 'USD', 'EUR', '2026-02-15'),
        );

        $this->expectException(ValidationException::class);
        $resolver->execute((int) $workspace->tenant_id, (int) $workspace->getKey(), 'USD', 'EUR', '2025-12-31');
    }

    public function test_expired_rate_is_not_used_after_its_expiry_date(): void
    {
        [$owner, $tenant, $workspace] = $this->createFinancialWorkspace();
        $service = app(ManageWorkspaceExchangeRates::class);
        $service->record($workspace, $owner, [
            'quote_currency' => 'EUR',
            'rate' => '1.0500',
            'effective_on' => '2026-01-01',
            'expires_on' => '2026-01-31',
            'source' => 'manual',
        ]);

        $this->expectException(ValidationException::class);
        app(ResolveFinancialExchangeRate::class)->execute(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            'USD',
            'EUR',
            '2026-02-01',
        );
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function createFinancialWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->id,
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری نرخ ارز'],
            [
                'name' => 'سازمان نرخ ارز',
                'business_type' => 'retail',
            ],
        );

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD']);

        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }
}
