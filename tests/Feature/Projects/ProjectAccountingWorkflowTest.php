<?php

namespace Tests\Feature\Projects;

use App\Models\Plan;
use App\Models\User;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Operations\SharedOperationsService;
use App\Services\Projects\ProjectAccountingService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class ProjectAccountingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function business(string $name): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name],
            ['name' => $name.' سازمان', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    public function test_unused_advance_allowance_carries_forward_to_the_next_approved_contract_revision(): void
    {
        [$owner, $tenant, $workspace] = $this->business('انتقال مانده پیش‌پرداخت');
        $operations = app(SharedOperationsService::class);
        $projects = app(ProjectAccountingService::class);
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));

        $clientId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'کارفرمای اصلاحیه',
            'type' => 'customer',
        ]);
        $projectId = $projects->createProject($workspace->getKey(), $owner, [
            'code' => 'PRJ-ADVANCE-CARRY',
            'title' => 'آزمون انتقال مانده پیش‌پرداخت',
            'client_party_id' => $clientId,
            'budget_amount' => '5000.0000',
            'currency' => $currency,
            'idempotency_key' => 'project-advance-carry-project-01',
        ]);
        $contractId = $projects->createContract($workspace->getKey(), $projectId, $owner, [
            'contract_number' => 'ADVANCE-CARRY-001',
            'contract_type' => 'main',
            'counterparty_party_id' => $clientId,
            'idempotency_key' => 'project-advance-carry-contract-01',
        ]);

        $firstRevisionId = $projects->createContractRevision($workspace->getKey(), $contractId, $owner, [
            'contract_amount' => '1000.0000',
            'currency' => $currency,
            'advance_percent' => '10.0000',
            'retention_percent' => '0.0000',
            'guarantee_amount' => '0.0000',
            'idempotency_key' => 'project-advance-carry-revision-01',
        ]);
        $projects->approveContractRevision($workspace->getKey(), $firstRevisionId, $owner);

        $firstValuationId = $projects->createValuation($workspace->getKey(), $projectId, $contractId, $owner, [
            'contract_revision_id' => $firstRevisionId,
            'valuation_type' => 'interim',
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
            'items' => [[
                'description' => 'استفاده بخشی از پیش‌پرداخت نسخه اول',
                'quantity' => '1.0000',
                'unit_rate' => '100.0000',
            ]],
            'advance_recovery' => '30.0000',
            'idempotency_key' => 'project-advance-carry-valuation-01',
        ]);
        $this->assertDatabaseHas('project_accounting_valuations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $firstValuationId,
            'advance_recovery' => '30.0000',
            'status' => 'draft',
        ]);

        $secondRevisionId = $projects->createContractRevision($workspace->getKey(), $contractId, $owner, [
            'contract_amount' => '1500.0000',
            'currency' => $currency,
            'advance_percent' => '10.0000',
            'retention_percent' => '0.0000',
            'guarantee_amount' => '0.0000',
            'change_summary' => 'افزایش مبلغ قرارداد و انتقال مانده پیش‌پرداخت نسخه قبل',
            'idempotency_key' => 'project-advance-carry-revision-02',
        ]);
        $projects->approveContractRevision($workspace->getKey(), $secondRevisionId, $owner);

        $retriedFirstValuationId = $projects->createValuation($workspace->getKey(), $projectId, $contractId, $owner, [
            'contract_revision_id' => $firstRevisionId,
            'valuation_type' => 'interim',
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
            'items' => [[
                'description' => 'استفاده بخشی از پیش‌پرداخت نسخه اول',
                'quantity' => '1.0000',
                'unit_rate' => '100.0000',
            ]],
            'advance_recovery' => '30.0000',
            'idempotency_key' => 'project-advance-carry-valuation-01',
        ]);
        $this->assertSame(
            $firstValuationId,
            $retriedFirstValuationId,
            'An idempotent retry of an existing historical valuation must still succeed after a contract amendment.',
        );

        try {
            $projects->createValuation($workspace->getKey(), $projectId, $contractId, $owner, [
                'contract_revision_id' => $firstRevisionId,
                'valuation_type' => 'interim',
                'period_start' => '2026-11-01',
                'period_end' => '2026-11-30',
                'items' => [[
                    'description' => 'ثبت جدید نباید به نسخه superseded متصل شود',
                    'quantity' => '1.0000',
                    'unit_rate' => '1.0000',
                ]],
                'idempotency_key' => 'project-advance-carry-stale-revision-01',
            ]);
            $this->fail('A new valuation must use the latest approved contract revision.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('contract_revision_id', $exception->errors());
        }

        $secondValuationId = $projects->createValuation($workspace->getKey(), $projectId, $contractId, $owner, [
            'contract_revision_id' => $secondRevisionId,
            'valuation_type' => 'interim',
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'items' => [[
                'description' => 'استهلاک مانده منتقل‌شده و سقف نسخه جدید',
                'quantity' => '1.0000',
                'unit_rate' => '300.0000',
            ]],
            // The revised contract's total advance cap is 150; the earlier 30 reserved leaves 120.
            'advance_recovery' => '120.0000',
            'idempotency_key' => 'project-advance-carry-valuation-02',
        ]);

        $this->assertDatabaseHas('project_accounting_contract_revisions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $firstRevisionId,
            'status' => 'superseded',
        ]);
        $this->assertDatabaseHas('project_accounting_valuations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $secondValuationId,
            'advance_recovery' => '120.0000',
            'status' => 'draft',
        ]);

        try {
            $projects->createValuation($workspace->getKey(), $projectId, $contractId, $owner, [
                'contract_revision_id' => $secondRevisionId,
                'valuation_type' => 'interim',
                'period_start' => '2026-12-01',
                'period_end' => '2026-12-31',
                'items' => [[
                    'description' => 'نباید از مانده پیش‌پرداخت فراتر رود',
                    'quantity' => '1.0000',
                    'unit_rate' => '1.0000',
                ]],
                'advance_recovery' => '0.0001',
                'idempotency_key' => 'project-advance-carry-overrun-01',
            ]);
            $this->fail('The cumulative carried-forward advance cap must reject recovery beyond its remaining balance.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('advance_recovery', $exception->errors());
        }
    }

    public function test_contract_revision_and_valuation_caps_preserve_advance_retention_and_full_contract_totals(): void
    {
        [$owner, $tenant, $workspace] = $this->business('کنترل سقف‌های مالی قرارداد');
        $operations = app(SharedOperationsService::class);
        $projects = app(ProjectAccountingService::class);
        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey());
        $currency = strtoupper((string) $organization->value('currency'));
        $organization->update(['currency_precision' => 2, 'rounding_mode' => 'half_up']);

        $clientId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'کارفرمای سقف‌های مالی',
            'type' => 'customer',
        ]);
        $projectId = $projects->createProject($workspace->getKey(), $owner, [
            'code' => 'PRJ-CONTRACT-CAPS',
            'title' => 'کنترل سقف تجمعی قرارداد',
            'client_party_id' => $clientId,
            'budget_amount' => '2000.0000',
            'currency' => $currency,
            'idempotency_key' => 'project-contract-caps-project',
        ]);
        $contractId = $projects->createContract($workspace->getKey(), $projectId, $owner, [
            'contract_number' => 'CONTRACT-CAPS-001',
            'contract_type' => 'main',
            'counterparty_party_id' => $clientId,
            'idempotency_key' => 'project-contract-caps-contract',
        ]);
        $revisionId = $projects->createContractRevision($workspace->getKey(), $contractId, $owner, [
            'contract_amount' => '1000.0000',
            'currency' => $currency,
            'advance_percent' => '10.0000',
            'retention_percent' => '10.0000',
            'guarantee_amount' => '0.0000',
            'idempotency_key' => 'project-contract-caps-revision-01',
        ]);
        $projects->approveContractRevision($workspace->getKey(), $revisionId, $owner);

        $projects->createValuation($workspace->getKey(), $projectId, $contractId, $owner, [
            'contract_revision_id' => $revisionId,
            'valuation_type' => 'interim',
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
            'items' => [[
                'description' => 'صورت‌وضعیت پایه برای رزرو سقف‌ها',
                'quantity' => '1.0000',
                'unit_rate' => '100.0000',
            ]],
            'advance_recovery' => '30.0000',
            'retention_amount' => '10.0000',
            'idempotency_key' => 'project-contract-caps-valuation-01',
        ]);

        $lowerAdvanceRevision = $projects->createContractRevision($workspace->getKey(), $contractId, $owner, [
            'contract_amount' => '900.0000',
            'currency' => $currency,
            'advance_percent' => '3.0000',
            'retention_percent' => '5.0000',
            'guarantee_amount' => '0.0000',
            'change_summary' => 'کاهش سقف پیش‌پرداخت کمتر از استهلاک قبلی',
            'idempotency_key' => 'project-contract-caps-revision-advance',
        ]);
        try {
            $projects->approveContractRevision($workspace->getKey(), $lowerAdvanceRevision, $owner);
            $this->fail('A revision must not reduce the advance cap below prior recoveries.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('advance_percent', $exception->errors());
        }
        $projects->cancelContractRevision($workspace->getKey(), $lowerAdvanceRevision, $owner);

        $lowerRetentionRevision = $projects->createContractRevision($workspace->getKey(), $contractId, $owner, [
            'contract_amount' => '900.0000',
            'currency' => $currency,
            'advance_percent' => '10.0000',
            'retention_percent' => '0.5000',
            'guarantee_amount' => '0.0000',
            'change_summary' => 'کاهش سقف سپرده کمتر از سپرده نگهداری‌شده',
            'idempotency_key' => 'project-contract-caps-revision-retention',
        ]);
        try {
            $projects->approveContractRevision($workspace->getKey(), $lowerRetentionRevision, $owner);
            $this->fail('A revision must not reduce the retention cap below held retention.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('retention_percent', $exception->errors());
        }
        $projects->cancelContractRevision($workspace->getKey(), $lowerRetentionRevision, $owner);

        $lowerTotalRevision = $projects->createContractRevision($workspace->getKey(), $contractId, $owner, [
            'contract_amount' => '80.0000',
            'currency' => $currency,
            'advance_percent' => '50.0000',
            'retention_percent' => '20.0000',
            'guarantee_amount' => '0.0000',
            'change_summary' => 'کاهش مبلغ کل کمتر از صورت‌وضعیت‌های ثبت‌شده',
            'idempotency_key' => 'project-contract-caps-revision-total',
        ]);
        try {
            $projects->approveContractRevision($workspace->getKey(), $lowerTotalRevision, $owner);
            $this->fail('A revision must not reduce the full contract amount below committed valuations.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('contract_amount', $exception->errors());
        }
        $projects->cancelContractRevision($workspace->getKey(), $lowerTotalRevision, $owner);

        $valuationAttempt = static function (array $items, string $key, string $advance, string $retention) use (
            $projects,
            $workspace,
            $projectId,
            $contractId,
            $owner,
            $revisionId,
        ): void {
            $projects->createValuation($workspace->getKey(), $projectId, $contractId, $owner, [
                'contract_revision_id' => $revisionId,
                'valuation_type' => 'interim',
                'period_start' => '2026-11-01',
                'period_end' => '2026-11-30',
                'items' => $items,
                'advance_recovery' => $advance,
                'retention_amount' => $retention,
                'idempotency_key' => $key,
            ]);
        };

        try {
            $valuationAttempt([[
                'description' => 'تجاوز مبلغ کامل قرارداد',
                'quantity' => '1.0000',
                'unit_rate' => '901.0000',
            ]], 'project-contract-caps-total-overrun', '0.0000', '0.0000');
            $this->fail('Valuations must not exceed the current full contract amount.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }

        try {
            $valuationAttempt([[
                'description' => 'تجاوز سقف پیش‌پرداخت',
                'quantity' => '1.0000',
                'unit_rate' => '800.0000',
            ]], 'project-contract-caps-advance-overrun', '71.0000', '0.0000');
            $this->fail('Valuations must not exceed the remaining cumulative advance cap.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('advance_recovery', $exception->errors());
        }

        try {
            $valuationAttempt([[
                'description' => 'تجاوز سقف سپرده',
                'quantity' => '1.0000',
                'unit_rate' => '800.0000',
            ]], 'project-contract-caps-retention-overrun', '0.0000', '91.0000');
            $this->fail('Valuations must not exceed the remaining cumulative retention cap.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('retention_amount', $exception->errors());
        }
    }

    public function test_default_retention_recovery_is_clamped_to_remaining_revised_contract_allowance(): void
    {
        [$owner, $tenant, $workspace] = $this->business('مانده سپرده پس از اصلاحیه');
        $operations = app(SharedOperationsService::class);
        $projects = app(ProjectAccountingService::class);
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));

        $clientId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'کارفرمای سقف سپرده',
            'type' => 'customer',
        ]);
        $projectId = $projects->createProject($workspace->getKey(), $owner, [
            'code' => 'PRJ-RETENTION-CLAMP',
            'title' => 'کنترل پیشنهاد سپرده در اصلاحیه',
            'client_party_id' => $clientId,
            'budget_amount' => '1500.0000',
            'currency' => $currency,
            'idempotency_key' => 'project-retention-clamp-project',
        ]);
        $contractId = $projects->createContract($workspace->getKey(), $projectId, $owner, [
            'contract_number' => 'RETENTION-CLAMP-001',
            'contract_type' => 'main',
            'counterparty_party_id' => $clientId,
            'idempotency_key' => 'project-retention-clamp-contract',
        ]);

        $firstRevisionId = $projects->createContractRevision($workspace->getKey(), $contractId, $owner, [
            'contract_amount' => '1000.0000',
            'currency' => $currency,
            'advance_percent' => '0.0000',
            'retention_percent' => '20.0000',
            'guarantee_amount' => '0.0000',
            'idempotency_key' => 'project-retention-clamp-revision-01',
        ]);
        $projects->approveContractRevision($workspace->getKey(), $firstRevisionId, $owner);

        $projects->createValuation($workspace->getKey(), $projectId, $contractId, $owner, [
            'contract_revision_id' => $firstRevisionId,
            'valuation_type' => 'interim',
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'items' => [[
                'description' => 'رزرو سپرده با نرخ اولیه بیست درصد',
                'quantity' => '1.0000',
                'unit_rate' => '100.0000',
            ]],
            'advance_recovery' => '0.0000',
            'retention_amount' => '20.0000',
            'idempotency_key' => 'project-retention-clamp-valuation-01',
        ]);

        $secondRevisionId = $projects->createContractRevision($workspace->getKey(), $contractId, $owner, [
            'contract_amount' => '1200.0000',
            'currency' => $currency,
            'advance_percent' => '0.0000',
            'retention_percent' => '5.0000',
            'guarantee_amount' => '0.0000',
            'change_summary' => 'افزایش مبلغ کل و کاهش نرخ سپرده',
            'idempotency_key' => 'project-retention-clamp-revision-02',
        ]);
        $projects->approveContractRevision($workspace->getKey(), $secondRevisionId, $owner);

        $nextValuationId = $projects->createValuation($workspace->getKey(), $projectId, $contractId, $owner, [
            'contract_revision_id' => $secondRevisionId,
            'valuation_type' => 'interim',
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
            'items' => [[
                'description' => 'سپرده پیشنهادی باید به مانده سقف محدود شود',
                'quantity' => '1.0000',
                'unit_rate' => '1100.0000',
            ]],
            'idempotency_key' => 'project-retention-clamp-valuation-02',
        ]);

        $this->assertDatabaseHas('project_accounting_valuations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $nextValuationId,
            'gross_amount' => '1100.0000',
            'retention_amount' => '40.0000',
            'status' => 'draft',
        ]);
    }

    public function test_default_advance_recovery_is_clamped_to_remaining_revised_contract_allowance(): void
    {
        [$owner, $tenant, $workspace] = $this->business('مانده پیش‌پرداخت پس از اصلاحیه');
        $operations = app(SharedOperationsService::class);
        $projects = app(ProjectAccountingService::class);
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));

        $clientId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'کارفرمای سقف پیش‌پرداخت',
            'type' => 'customer',
        ]);
        $projectId = $projects->createProject($workspace->getKey(), $owner, [
            'code' => 'PRJ-ADVANCE-CLAMP',
            'title' => 'کنترل پیشنهاد پیش‌پرداخت پس از اصلاحیه',
            'client_party_id' => $clientId,
            'budget_amount' => '2000.0000',
            'currency' => $currency,
            'idempotency_key' => 'project-advance-clamp-project',
        ]);
        $contractId = $projects->createContract($workspace->getKey(), $projectId, $owner, [
            'contract_number' => 'ADVANCE-CLAMP-001',
            'contract_type' => 'main',
            'counterparty_party_id' => $clientId,
            'idempotency_key' => 'project-advance-clamp-contract',
        ]);

        $firstRevisionId = $projects->createContractRevision($workspace->getKey(), $contractId, $owner, [
            'contract_amount' => '1000.0000',
            'currency' => $currency,
            'advance_percent' => '10.0000',
            'retention_percent' => '0.0000',
            'guarantee_amount' => '0.0000',
            'idempotency_key' => 'project-advance-clamp-revision-01',
        ]);
        $projects->approveContractRevision($workspace->getKey(), $firstRevisionId, $owner);

        $projects->createValuation($workspace->getKey(), $projectId, $contractId, $owner, [
            'contract_revision_id' => $firstRevisionId,
            'valuation_type' => 'interim',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'items' => [[
                'description' => 'رزرو بخش عمده سقف پیش‌پرداخت اولیه',
                'quantity' => '1.0000',
                'unit_rate' => '100.0000',
            ]],
            'advance_recovery' => '90.0000',
            'idempotency_key' => 'project-advance-clamp-valuation-01',
        ]);

        $secondRevisionId = $projects->createContractRevision($workspace->getKey(), $contractId, $owner, [
            'contract_amount' => '1500.0000',
            'currency' => $currency,
            'advance_percent' => '7.0000',
            'retention_percent' => '0.0000',
            'guarantee_amount' => '0.0000',
            'change_summary' => 'افزایش سقف کل و اصلاح درصد پیش‌پرداخت',
            'idempotency_key' => 'project-advance-clamp-revision-02',
        ]);
        $projects->approveContractRevision($workspace->getKey(), $secondRevisionId, $owner);

        $nextValuationId = $projects->createValuation($workspace->getKey(), $projectId, $contractId, $owner, [
            'contract_revision_id' => $secondRevisionId,
            'valuation_type' => 'interim',
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'items' => [[
                'description' => 'پیشنهاد خودکار باید فقط مانده پانزده واحدی را مصرف کند',
                'quantity' => '1.0000',
                'unit_rate' => '500.0000',
            ]],
            'idempotency_key' => 'project-advance-clamp-valuation-02',
        ]);

        $this->assertDatabaseHas('project_accounting_valuations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $nextValuationId,
            'gross_amount' => '500.0000',
            'advance_recovery' => '15.0000',
            'status' => 'draft',
        ]);
    }

    public function test_project_contract_and_weighted_progress_workflow_uses_approved_leaf_weights(): void
    {
        [$owner, $tenant, $workspace] = $this->business('پروژه آزمون');
        $operations = app(SharedOperationsService::class);
        $projects = app(ProjectAccountingService::class);
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));

        $clientId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'کارفرمای آزمون',
            'type' => 'customer',
        ]);
        $contractorId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'پیمانکار آزمون',
            'type' => 'supplier',
        ]);

        $projectId = $projects->createProject($workspace->getKey(), $owner, [
            'code' => 'PRJ-TEST-01',
            'title' => 'ساخت سالن تولید',
            'client_party_id' => $clientId,
            'contractor_party_id' => $contractorId,
            'location' => 'تهران',
            'starts_on' => '2026-01-01',
            'ends_on' => '2027-01-01',
            'budget_amount' => '100000.0000',
            'currency' => $currency,
            'idempotency_key' => 'project-create-test-0001',
        ]);

        $contractId = $projects->createContract($workspace->getKey(), $projectId, $owner, [
            'contract_number' => 'MAIN-TEST-001',
            'contract_type' => 'main',
            'counterparty_party_id' => $clientId,
            'idempotency_key' => 'project-contract-test-01',
        ]);

        $revisionId = $projects->createContractRevision($workspace->getKey(), $contractId, $owner, [
            'contract_amount' => '90000.0000',
            'currency' => $currency,
            'advance_percent' => '10.0000',
            'retention_percent' => '5.0000',
            'guarantee_amount' => '5000.0000',
            'starts_on' => '2026-01-01',
            'ends_on' => '2027-01-01',
            'change_summary' => 'نسخه اولیه قرارداد',
            'milestones' => [
                ['title' => 'پیش‌پرداخت', 'amount' => '10.0000', 'planned_on' => '2026-01-15'],
                ['title' => 'تحویل سازه', 'amount' => '50000.0000', 'planned_on' => '2026-07-01'],
            ],
            'idempotency_key' => 'project-revision-test-01',
        ]);

        $projects->approveContractRevision($workspace->getKey(), $revisionId, $owner);
        $projects->approveContractRevision($workspace->getKey(), $revisionId, $owner);
        $this->assertDatabaseHas('project_accounting_contract_milestones', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'contract_revision_id' => $revisionId,
            'title' => 'پیش‌پرداخت',
            'amount' => '10.0000',
        ]);
        $this->assertDatabaseHas('project_accounting_contract_milestones', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'contract_revision_id' => $revisionId,
            'title' => 'تحویل سازه',
            'amount' => '50000.0000',
        ]);
        $this->assertDatabaseHas('project_accounting_contract_revisions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $revisionId,
            'status' => 'approved',
        ]);
        $this->assertDatabaseHas('project_accounting_contracts', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $contractId,
            'status' => 'active',
        ]);

        $parentStage = $projects->createStage($workspace->getKey(), $projectId, $owner, [
            'code' => 'WBS-ROOT',
            'title' => 'اجرای کل پروژه',
            'weight_percent' => '0.0000',
            'budget_amount' => '100000.0000',
            'planned_start_on' => '2026-01-01',
            'planned_finish_on' => '2026-12-31',
            'idempotency_key' => 'project-stage-root-01',
        ]);
        $stageA = $projects->createStage($workspace->getKey(), $projectId, $owner, [
            'parent_stage_id' => $parentStage,
            'code' => 'WBS-01',
            'title' => 'زیرسازی',
            'weight_percent' => '60.0000',
            'budget_amount' => '60000.0000',
            'planned_start_on' => '2026-01-01',
            'planned_finish_on' => '2026-06-30',
            'idempotency_key' => 'project-stage-test-001',
        ]);
        $stageB = $projects->createStage($workspace->getKey(), $projectId, $owner, [
            'parent_stage_id' => $parentStage,
            'code' => 'WBS-02',
            'title' => 'اجرای سازه',
            'weight_percent' => '40.0000',
            'budget_amount' => '40000.0000',
            'planned_start_on' => '2026-07-01',
            'planned_finish_on' => '2026-12-31',
            'idempotency_key' => 'project-stage-test-002',
        ]);

        $projects->approveStageWeights($workspace->getKey(), $projectId, $owner);
        $projects->approveStageWeights($workspace->getKey(), $projectId, $owner);
        $this->assertSame(3, DB::table('project_accounting_stages')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('project_id', $projectId)
            ->where('status', 'approved')
            ->count());

        $reportId = $projects->submitProgressReport($workspace->getKey(), $projectId, $owner, [
            'period_start' => '2026-06-01',
            'period_end' => '2026-06-30',
            'summary' => 'پیشرفت دوره‌ای کارگاه',
            'items' => [
                ['stage_id' => $stageA, 'physical_progress_percent' => '50.0000', 'financial_progress_percent' => '40.0000'],
                ['stage_id' => $stageB, 'physical_progress_percent' => '100.0000', 'financial_progress_percent' => '50.0000'],
            ],
            'idempotency_key' => 'project-progress-test-001',
        ]);

        $approved = $projects->approveProgressReport($workspace->getKey(), $reportId, $owner);
        $approvedRetry = $projects->approveProgressReport($workspace->getKey(), $reportId, $owner);
        $this->assertSame($approved, $approvedRetry);
        $this->assertSame(0, Decimal::compare((string) $approved['physical_progress'], '70.0000'));
        $this->assertSame(0, Decimal::compare((string) $approved['financial_progress'], '44.0000'));
        $this->assertDatabaseHas('project_accounting_progress_reports', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $reportId,
            'status' => 'approved',
            'weighted_physical_progress' => '70.0000',
            'weighted_financial_progress' => '44.0000',
        ]);

        $historicalReportId = $projects->submitProgressReport($workspace->getKey(), $projectId, $owner, [
            'period_start' => '2026-07-01',
            'period_end' => '2026-07-31',
            'summary' => 'گزارش منتظر تصویب بر مبنای نسخه اول',
            'items' => [
                ['stage_id' => $stageA, 'physical_progress_percent' => '80.0000', 'financial_progress_percent' => '70.0000'],
                ['stage_id' => $stageB, 'physical_progress_percent' => '50.0000', 'financial_progress_percent' => '80.0000'],
            ],
            'idempotency_key' => 'project-progress-historical-01',
        ]);

        $initialRevisionId = (int) DB::table('project_accounting_stages')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('project_id', $projectId)
            ->where('id', $stageA)
            ->value('wbs_revision_id');

        $wbsRevisionId = $projects->createWbsRevision($workspace->getKey(), $projectId, $owner, [
            'reason' => 'افزودن عملیات تکمیلی و بازتنظیم وزن زیرسازی',
            'idempotency_key' => 'project-wbs-revision-test-01',
        ]);
        $this->assertSame(
            $wbsRevisionId,
            $projects->createWbsRevision($workspace->getKey(), $projectId, $owner, [
                'reason' => 'افزودن عملیات تکمیلی و بازتنظیم وزن زیرسازی',
                'idempotency_key' => 'project-wbs-revision-test-01',
            ]),
        );
        $this->assertDatabaseHas('project_accounting_wbs_revisions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $wbsRevisionId,
            'project_id' => $projectId,
            'revision_number' => 2,
            'based_on_revision_id' => $initialRevisionId,
            'status' => 'draft',
        ]);

        $clonedRoot = DB::table('project_accounting_stages')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('project_id', $projectId)
            ->where('wbs_revision_id', $wbsRevisionId)
            ->where('code', 'WBS-ROOT')
            ->firstOrFail();
        $clonedStageA = DB::table('project_accounting_stages')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('project_id', $projectId)
            ->where('wbs_revision_id', $wbsRevisionId)
            ->where('code', 'WBS-01')
            ->firstOrFail();
        $clonedStageB = DB::table('project_accounting_stages')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('project_id', $projectId)
            ->where('wbs_revision_id', $wbsRevisionId)
            ->where('code', 'WBS-02')
            ->firstOrFail();

        $this->assertNotSame($stageA, (int) $clonedStageA->id);
        $this->assertSame((int) $clonedRoot->id, (int) $clonedStageA->parent_stage_id);
        $this->assertSame((int) $clonedRoot->id, (int) $clonedStageB->parent_stage_id);
        $this->assertSame('draft', $clonedStageA->status);

        try {
            DB::table('project_accounting_stages')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $clonedRoot->id)
                ->update(['parent_stage_id' => $stageA]);
            $this->fail('A WBS parent cannot reference a stage from another revision.');
        } catch (QueryException) {
            $this->assertDatabaseHas('project_accounting_stages', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'id' => $clonedRoot->id,
                'parent_stage_id' => null,
            ]);
        }

        try {
            $projects->updateStage($workspace->getKey(), $projectId, $stageA, $owner, [
                'parent_stage_id' => (string) $parentStage,
                'code' => 'WBS-01',
                'title' => 'ویرایش غیرمجاز نسخه مصوب',
                'weight_percent' => '60.0000',
                'budget_amount' => '60000.0000',
                'planned_start_on' => '2026-01-01',
                'planned_finish_on' => '2026-06-30',
                'idempotency_key' => 'project-wbs-immutable-stage-01',
            ]);
            $this->fail('Approved WBS stages must remain immutable.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('stage', $exception->errors());
        }

        $stageAUpdate = [
            'parent_stage_id' => (string) $clonedRoot->id,
            'code' => 'WBS-01',
            'title' => 'زیرسازی بازنگری‌شده',
            'weight_percent' => '50.0000',
            'budget_amount' => '55000.0000',
            'planned_start_on' => '2026-01-01',
            'planned_finish_on' => '2026-06-30',
            'idempotency_key' => 'project-wbs-stage-edit-001',
        ];
        $projects->updateStage($workspace->getKey(), $projectId, (int) $clonedStageA->id, $owner, $stageAUpdate);
        $projects->updateStage($workspace->getKey(), $projectId, (int) $clonedStageA->id, $owner, $stageAUpdate);
        $this->assertDatabaseHas('project_accounting_wbs_stage_changes', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'wbs_revision_id' => $wbsRevisionId,
            'stage_id' => $clonedStageA->id,
            'idempotency_key' => 'project-wbs-stage-edit-001',
        ]);

        try {
            DB::table('project_accounting_wbs_stage_changes')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'project_id' => $projectId,
                'wbs_revision_id' => $wbsRevisionId,
                'stage_id' => $stageA,
                'changed_by' => $owner->getKey(),
                'previous_values' => json_encode(['title' => 'مرحله نسخه اول'], JSON_THROW_ON_ERROR),
                'new_values' => json_encode(['title' => 'تغییر نامعتبر بین نسخه‌ها'], JSON_THROW_ON_ERROR),
                'idempotency_key' => 'project-wbs-cross-revision-change',
                'payload_hash' => hash('sha256', 'invalid-cross-revision-stage-change'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('A WBS change record must not link a stage from another revision.');
        } catch (QueryException) {
            $this->assertDatabaseMissing('project_accounting_wbs_stage_changes', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'idempotency_key' => 'project-wbs-cross-revision-change',
            ]);
        }

        try {
            $projects->updateStage($workspace->getKey(), $projectId, (int) $clonedRoot->id, $owner, [
                'parent_stage_id' => (string) $clonedStageA->id,
                'code' => 'WBS-ROOT',
                'title' => 'اجرای کل پروژه',
                'weight_percent' => '0.0000',
                'budget_amount' => '100000.0000',
                'planned_start_on' => '2026-01-01',
                'planned_finish_on' => '2026-12-31',
                'idempotency_key' => 'project-wbs-cycle-attempt-01',
            ]);
            $this->fail('A WBS parent cannot be moved under its own descendant.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('parent_stage_id', $exception->errors());
        }

        $stageC = $projects->createStage($workspace->getKey(), $projectId, $owner, [
            'parent_stage_id' => (int) $clonedRoot->id,
            'code' => 'WBS-03',
            'title' => 'نصب تجهیزات',
            'weight_percent' => '10.0000',
            'budget_amount' => '10000.0000',
            'planned_start_on' => '2026-08-01',
            'planned_finish_on' => '2026-12-31',
            'idempotency_key' => 'project-stage-revision-003',
        ]);

        $projects->approveStageWeights($workspace->getKey(), $projectId, $owner, $wbsRevisionId);
        // A retry against the superseded baseline must not make it current again.
        $projects->approveStageWeights($workspace->getKey(), $projectId, $owner, $initialRevisionId);
        $this->assertDatabaseHas('project_accounting_wbs_revisions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $initialRevisionId,
            'status' => 'superseded',
        ]);
        $this->assertDatabaseHas('project_accounting_wbs_revisions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $wbsRevisionId,
            'status' => 'approved',
        ]);
        $this->assertDatabaseHas('project_accounting_stages', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $stageA,
            'status' => 'superseded',
        ]);

        // A report submitted on revision 1 remains approvable after revision 2 is approved.
        $historicalApproval = $projects->approveProgressReport($workspace->getKey(), $historicalReportId, $owner);
        $this->assertSame(0, Decimal::compare((string) $historicalApproval['physical_progress'], '68.0000'));
        $this->assertSame(0, Decimal::compare((string) $historicalApproval['financial_progress'], '74.0000'));

        $newReportId = $projects->submitProgressReport($workspace->getKey(), $projectId, $owner, [
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'summary' => 'گزارش دوره‌ای بر مبنای نسخه دوم',
            'items' => [
                ['stage_id' => (int) $clonedStageA->id, 'physical_progress_percent' => '80.0000', 'financial_progress_percent' => '80.0000'],
                ['stage_id' => (int) $clonedStageB->id, 'physical_progress_percent' => '50.0000', 'financial_progress_percent' => '60.0000'],
                ['stage_id' => $stageC, 'physical_progress_percent' => '0.0000', 'financial_progress_percent' => '0.0000'],
            ],
            'idempotency_key' => 'project-progress-revision-002',
        ]);

        $this->assertDatabaseHas('project_accounting_progress_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'progress_report_id' => $newReportId,
            'project_id' => $projectId,
            'wbs_revision_id' => $wbsRevisionId,
            'stage_id' => $clonedStageA->id,
        ]);

        try {
            DB::table('project_accounting_progress_items')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'progress_report_id' => $newReportId,
                'project_id' => $projectId,
                'wbs_revision_id' => $wbsRevisionId,
                'stage_id' => $stageA,
                'physical_progress_percent' => '1.0000',
                'financial_progress_percent' => '1.0000',
                'notes' => 'مرحله نسخه قبلی نباید به گزارش نسخه جدید متصل شود',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('A progress item cannot reference a stage from another WBS revision.');
        } catch (QueryException) {
            $this->assertDatabaseMissing('project_accounting_progress_items', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'progress_report_id' => $newReportId,
                'stage_id' => $stageA,
            ]);
        }
        $newApproval = $projects->approveProgressReport($workspace->getKey(), $newReportId, $owner);
        $this->assertSame(0, Decimal::compare((string) $newApproval['physical_progress'], '60.0000'));
        $this->assertSame(0, Decimal::compare((string) $newApproval['financial_progress'], '64.0000'));

        $dashboard = $projects->dashboard($workspace->getKey(), $projectId, $owner);
        $this->assertSame('60.0000', $dashboard['progress']['physical']);
        $this->assertSame('64.0000', $dashboard['progress']['financial']);
        $this->assertCount(3, $dashboard['progressTrend']);
        $this->assertSame('70.0000', (string) $dashboard['progressTrend'][0]->weighted_physical_progress);
        $this->assertSame('44.0000', (string) $dashboard['progressTrend'][0]->weighted_financial_progress);
        $this->assertSame('60.0000', (string) $dashboard['progressTrend'][0]->planned_physical_progress);
        $this->assertSame('10.0000', (string) $dashboard['progressTrend'][0]->physical_schedule_variance);
        $this->assertSame($wbsRevisionId, (int) $dashboard['stages'][0]->wbs_revision_id);
        $this->assertSame($wbsRevisionId, (int) $dashboard['wbsStages'][0]->wbs_revision_id);
        $this->assertSame($newReportId, (int) $dashboard['progressTrend'][2]->id);
        $this->assertSame('60.0000', (string) $dashboard['progressTrend'][2]->weighted_physical_progress);
        $this->assertSame($initialRevisionId, (int) $dashboard['progressTrend'][1]->wbs_revision_id);
        $this->assertSame($wbsRevisionId, (int) $dashboard['progressTrend'][2]->wbs_revision_id);
        $this->assertSame('66.5574', (string) $dashboard['progressTrend'][1]->planned_physical_progress);
        $this->assertSame('1.4426', (string) $dashboard['progressTrend'][1]->physical_schedule_variance);
        $this->assertSame('73.8381', (string) $dashboard['progressTrend'][2]->planned_physical_progress);
        $this->assertSame('-13.8381', (string) $dashboard['progressTrend'][2]->physical_schedule_variance);

    }

    public function test_project_valuation_posts_to_shared_ledger_and_supports_retry_safe_partial_settlement(): void
    {
        [$owner, $tenant, $workspace] = $this->business('حسابداری پیمانکاری');
        $operations = app(SharedOperationsService::class);
        $projects = app(ProjectAccountingService::class);
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));

        $clientId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'کارفرمای صورت‌وضعیت',
            'type' => 'customer',
        ]);

        $projectId = $projects->createProject($workspace->getKey(), $owner, [
            'code' => 'PRJ-VALUATION-01',
            'title' => 'پروژه آزمایش صورت‌وضعیت',
            'client_party_id' => $clientId,
            'budget_amount' => '150.0000',
            'currency' => $currency,
            'idempotency_key' => 'project-valuation-create-01',
        ]);

        $contractId = $projects->createContract($workspace->getKey(), $projectId, $owner, [
            'contract_number' => 'VAL-MAIN-001',
            'contract_type' => 'main',
            'counterparty_party_id' => $clientId,
            'idempotency_key' => 'project-valuation-contract-01',
        ]);

        $revisionId = $projects->createContractRevision($workspace->getKey(), $contractId, $owner, [
            'contract_amount' => '120.0000',
            'currency' => $currency,
            'advance_percent' => '10.0000',
            'retention_percent' => '5.0000',
            'guarantee_amount' => '5.0000',
            'milestones' => [
                [
                    'sequence' => 1,
                    'title' => 'تحویل و نصب مرحله اول',
                    'amount' => '100.0000',
                    'planned_on' => '2027-01-31',
                ],
            ],
            'idempotency_key' => 'project-valuation-revision-01',
        ]);
        $milestoneId = (int) DB::table('project_accounting_contract_milestones')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('contract_revision_id', $revisionId)
            ->value('id');
        $this->assertGreaterThan(0, $milestoneId);
        $projects->approveContractRevision($workspace->getKey(), $revisionId, $owner);

        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق پروژه',
            'type' => 'cash',
            'currency' => $currency,
        ]);
        app(CreateFinancialCategory::class)->execute($workspace, $owner, 'income', 'دریافت صورت‌وضعیت');
        app(CreateFinancialCategory::class)->execute($workspace, $owner, 'expense', 'هزینه پیمانکار');

        $valuationData = [
            'contract_revision_id' => $revisionId,
            'valuation_type' => 'interim',
            'period_start' => '2026-06-01',
            'period_end' => '2026-06-30',
            'items' => [[
                'contract_milestone_id' => $milestoneId,
                'description' => 'اجرای مرحله اول قرارداد',
                'quantity' => '1.0000',
                'unit_rate' => '100.0000',
            ]],
            'idempotency_key' => 'project-valuation-draft-0001',
        ];
        $valuationId = $projects->createValuation(
            $workspace->getKey(),
            $projectId,
            $contractId,
            $owner,
            $valuationData,
        );
        $this->assertSame(
            $valuationId,
            $projects->createValuation(
                $workspace->getKey(),
                $projectId,
                $contractId,
                $owner,
                $valuationData,
            ),
            'Retrying a valuation must return its original draft before rechecking milestone capacity.',
        );

        $this->assertDatabaseHas('project_accounting_valuations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $valuationId,
            'gross_amount' => '100.0000',
            'advance_recovery' => '10.0000',
            'retention_amount' => '5.0000',
            'net_amount' => '85.0000',
            'status' => 'draft',
        ]);

        $journalEntryId = $projects->approveValuation($workspace->getKey(), $valuationId, $owner);
        $this->assertSame(
            $journalEntryId,
            $projects->approveValuation($workspace->getKey(), $valuationId, $owner),
            'Retrying valuation approval must return the original immutable journal entry.',
        );

        $this->assertDatabaseHas('ledger_entries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $journalEntryId,
            'type' => 'journal',
            'amount' => '100.0000',
            'currency' => $currency,
        ]);
        $this->assertSame(
            4,
            DB::table('ledger_lines')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('ledger_entry_id', $journalEntryId)
                ->count(),
        );
        $this->assertDatabaseHas('project_accounting_ledger_allocations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'project_id' => $projectId,
            'ledger_entry_id' => $journalEntryId,
            'allocation_type' => 'income',
            'allocated_amount' => '100.0000',
        ]);

        $firstPayment = [
            'amount' => '20.0000',
            'financial_account_id' => $account->getKey(),
            'received_at' => '2026-07-01 10:00:00',
            'note' => 'پرداخت مرحله اول',
            'idempotency_key' => 'project-valuation-payment-01',
        ];
        $paymentId = $projects->recordValuationSettlement(
            $workspace->getKey(),
            $valuationId,
            $owner,
            $firstPayment,
        );
        $this->assertSame(
            $paymentId,
            $projects->recordValuationSettlement($workspace->getKey(), $valuationId, $owner, $firstPayment),
            'Retrying the same settlement must return its original payment record.',
        );

        try {
            $projects->recordValuationSettlement($workspace->getKey(), $valuationId, $owner, [
                ...$firstPayment,
                'received_at' => '2026-07-02 10:00:00',
            ]);
            $this->fail('A settlement retry with a changed receipt timestamp must not be accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه تسویه نامرتبط',
            'code' => 'VAL-BRANCH-OTHER',
            'is_main' => false,
            'status' => 'active',
        ]);
        $branchAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق شعبه دیگر',
            'type' => 'cash',
            'currency' => $currency,
            'branch_id' => $branch->getKey(),
        ]);

        try {
            $projects->recordValuationSettlement($workspace->getKey(), $valuationId, $owner, [
                'amount' => '5.0000',
                'financial_account_id' => $branchAccount->getKey(),
                'received_at' => '2026-07-03 10:00:00',
                'idempotency_key' => 'project-valuation-wrong-branch-account',
            ]);
            $this->fail('A project settlement must not post to another branch account.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('financial_account_id', $exception->errors());
        }

        $this->assertDatabaseCount('project_accounting_valuation_payments', 1);

        $this->assertDatabaseHas('project_accounting_valuations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $valuationId,
            'received_amount' => '20.0000',
            'status' => 'partially_paid',
        ]);

        $secondPaymentId = $projects->recordValuationSettlement($workspace->getKey(), $valuationId, $owner, [
            'amount' => '65.0000',
            'financial_account_id' => $account->getKey(),
            'received_at' => '2026-07-15 10:00:00',
            'note' => 'تسویه مبلغ خالص قرارداد',
            'idempotency_key' => 'project-valuation-payment-02',
        ]);

        $this->assertNotSame($paymentId, $secondPaymentId);
        $this->assertDatabaseHas('project_accounting_valuations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $valuationId,
            'received_amount' => '85.0000',
            'status' => 'partially_paid',
        ]);
        $projects->releaseValuationRetention(
            $workspace->getKey(),
            $valuationId,
            $owner,
            'آزادسازی سپرده پس از تسویه کامل مبلغ خالص قرارداد',
        );
        $thirdPaymentId = $projects->recordValuationSettlement($workspace->getKey(), $valuationId, $owner, [
            'amount' => '5.0000',
            'financial_account_id' => $account->getKey(),
            'received_at' => '2026-07-16 10:00:00',
            'note' => 'تسویه سپرده آزادشده',
            'idempotency_key' => 'project-valuation-payment-03',
        ]);
        $this->assertNotSame($secondPaymentId, $thirdPaymentId);
        $this->assertDatabaseHas('project_accounting_valuations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $valuationId,
            'received_amount' => '90.0000',
            'status' => 'settled',
        ]);
        $this->assertDatabaseHas('project_accounting_valuation_payments', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $paymentId,
            'amount' => '20.0000',
            'ledger_entry_id' => DB::table('project_accounting_valuation_payments')->where('id', $paymentId)->value('ledger_entry_id'),
        ]);
        $this->assertDatabaseHas('project_accounting_valuation_payments', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $paymentId,
            'received_at' => '2026-07-01 10:00:00',
        ]);
        $this->assertDatabaseHas('project_accounting_valuation_payments', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $thirdPaymentId,
            'amount' => '5.0000',
            'received_at' => '2026-07-16 10:00:00',
        ]);
        $this->assertDatabaseCount('project_accounting_valuation_payments', 3);

        try {
            $projects->recordValuationSettlement($workspace->getKey(), $valuationId, $owner, [
                'amount' => '0.0100',
                'financial_account_id' => $account->getKey(),
                'received_at' => '2026-07-16 10:00:00',
                'idempotency_key' => 'project-valuation-overpayment-01',
            ]);
            $this->fail('A fully settled valuation must reject any additional receipt.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('valuation', $exception->errors());
        }
        $this->assertDatabaseCount('project_accounting_valuation_payments', 3);

        // A no-milestone valuation can be corrected once, with retries returning the same draft.
        $uncorrectedValuationId = $projects->createValuation(
            $workspace->getKey(),
            $projectId,
            $contractId,
            $owner,
            [
                'contract_revision_id' => $revisionId,
                'valuation_type' => 'interim',
                'period_start' => '2026-08-01',
                'period_end' => '2026-08-31',
                'items' => [[
                    'description' => 'هزینه قابل اصلاح',
                    'quantity' => '1.0000',
                    'unit_rate' => '10.0000',
                ]],
                'idempotency_key' => 'project-valuation-correction-original',
            ],
        );
        $uncorrectedEntryId = $projects->approveValuation($workspace->getKey(), $uncorrectedValuationId, $owner);

        $contractRevisionTwoId = $projects->createContractRevision($workspace->getKey(), $contractId, $owner, [
            'contract_amount' => '180.0000',
            'currency' => $currency,
            'advance_percent' => '10.0000',
            'retention_percent' => '5.0000',
            'guarantee_amount' => '5.0000',
            'milestones' => [
                [
                    'sequence' => 1,
                    'title' => 'تحویل بخش توسعه‌یافته',
                    'amount' => '50.0000',
                    'planned_on' => '2026-10-31',
                ],
            ],
            'change_summary' => 'اصلاح سقف قرارداد پس از ثبت صورت‌وضعیت اول',
            'idempotency_key' => 'project-contract-revision-two-01',
        ]);
        $projects->approveContractRevision($workspace->getKey(), $contractRevisionTwoId, $owner);
        $this->assertDatabaseHas('project_accounting_contract_revisions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $revisionId,
            'status' => 'superseded',
        ]);
        $this->assertDatabaseHas('project_accounting_contract_revisions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $contractRevisionTwoId,
            'status' => 'approved',
        ]);

        try {
            $projects->createValuation($workspace->getKey(), $projectId, $contractId, $owner, [
                'contract_revision_id' => $revisionId,
                'valuation_type' => 'interim',
                'period_start' => '2026-09-01',
                'period_end' => '2026-09-30',
                'items' => [[
                    'description' => 'صورت‌وضعیت جدید روی نسخه منسوخ',
                    'quantity' => '1.0000',
                    'unit_rate' => '1.0000',
                ]],
                'idempotency_key' => 'project-valuation-stale-contract-revision',
            ]);
            $this->fail('A new valuation must use the latest approved contract revision.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('contract_revision_id', $exception->errors());
        }

        $correctionData = [
            'contract_revision_id' => $revisionId,
            'valuation_type' => 'interim',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'correction_of_id' => $uncorrectedValuationId,
            'items' => [[
                'description' => 'اصلاح مبلغ هزینه',
                'quantity' => '1.0000',
                'unit_rate' => '8.0000',
            ]],
            'idempotency_key' => 'project-valuation-correction-retry',
        ];
        $correctionId = $projects->createValuation(
            $workspace->getKey(),
            $projectId,
            $contractId,
            $owner,
            $correctionData,
        );
        $this->assertSame(
            $correctionId,
            $projects->createValuation(
                $workspace->getKey(),
                $projectId,
                $contractId,
                $owner,
                $correctionData,
            ),
            'Retrying the same correction draft must return the original correction.',
        );

        $this->assertDatabaseHas('project_accounting_valuations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $correctionId,
            'gross_amount' => '8.0000',
            'advance_recovery' => '1.0000',
            'retention_amount' => '0.0000',
            'deductions_amount' => '0.0000',
            'net_amount' => '7.0000',
        ]);

        try {
            $projects->createValuation(
                $workspace->getKey(),
                $projectId,
                $contractId,
                $owner,
                [
                    ...$correctionData,
                    'idempotency_key' => 'project-valuation-correction-duplicate',
                ],
            );
            $this->fail('A valuation may have only one correction document.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('correction_of_id', $exception->errors());
        }

        $correctionEntryId = $projects->approveValuation($workspace->getKey(), $correctionId, $owner);
        $this->assertGreaterThan(0, $correctionEntryId);
        $this->assertDatabaseHas('ledger_entries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'reversal_of_id' => $uncorrectedEntryId,
        ]);
        $this->assertDatabaseHas('project_accounting_valuations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $correctionId,
            'correction_of_id' => $uncorrectedValuationId,
            'status' => 'approved',
            'gross_amount' => '8.0000',
        ]);

        $dashboard = $projects->dashboard($workspace->getKey(), $projectId, $owner);
        $this->assertSame('108.0000', $dashboard['financial']['income']);
        $this->assertSame('0.0000', $dashboard['financial']['expenses']);

        $milestone = collect($dashboard['contractMilestones'])->firstWhere('id', $milestoneId);
        $this->assertNotNull($milestone);
        $this->assertSame('100.0000', $milestone->invoiced_amount);
        // 10.00 was collected as an advance before this valuation; 90.00 was received in settlement.
        $this->assertSame('100.0000', $milestone->paid_amount);
        $this->assertSame('0.0000', $milestone->remaining_to_invoice);
        $this->assertSame('0.0000', $milestone->remaining_to_receive);
        $this->assertSame('0.0000', $milestone->balance_amount);
        $this->assertSame('paid', $milestone->status);

        // Half-even rounding to a zero-decimal currency must preserve a balanced journal.
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency_precision' => 0, 'rounding_mode' => 'half_even']);

        $noDateValuationId = $projects->createValuation($workspace->getKey(), $projectId, $contractId, $owner, [
            'contract_revision_id' => $contractRevisionTwoId,
            'valuation_type' => 'interim',
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
            'items' => [[
                'description' => 'تسویه با زمان ثبت خودکار',
                'quantity' => '1.0000',
                'unit_rate' => '5.0000',
            ]],
            'idempotency_key' => 'project-valuation-no-date-01',
        ]);
        $noDateEntryId = $projects->approveValuation($workspace->getKey(), $noDateValuationId, $owner);
        $this->assertDatabaseHas('project_accounting_valuations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $noDateValuationId,
            'gross_amount' => '5.0000',
            'advance_recovery' => '0.0000',
            'retention_amount' => '0.0000',
            'net_amount' => '5.0000',
            'status' => 'approved',
        ]);
        $noDateJournalTotals = DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('ledger_entry_id', $noDateEntryId)
            ->selectRaw("SUM(CASE WHEN side = 'debit' THEN amount ELSE 0 END) as debit_total")
            ->selectRaw("SUM(CASE WHEN side = 'credit' THEN amount ELSE 0 END) as credit_total")
            ->first();
        $this->assertSame(
            0,
            Decimal::compare((string) $noDateJournalTotals->debit_total, (string) $noDateJournalTotals->credit_total),
        );
        $noDatePayment = [
            'amount' => '1.0000',
            'financial_account_id' => $account->getKey(),
            'idempotency_key' => 'project-valuation-no-date-payment',
        ];
        $noDatePaymentId = $projects->recordValuationSettlement(
            $workspace->getKey(),
            $noDateValuationId,
            $owner,
            $noDatePayment,
        );
        $this->assertSame(
            $noDatePaymentId,
            $projects->recordValuationSettlement(
                $workspace->getKey(),
                $noDateValuationId,
                $owner,
                $noDatePayment,
            ),
            'Server-assigned receipt timestamps must not break idempotent retries.',
        );
        $this->assertNotNull(DB::table('project_accounting_valuation_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $noDatePaymentId)
            ->value('received_at'));

        $revisionTwoMilestoneId = (int) DB::table('project_accounting_contract_milestones')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('contract_revision_id', $contractRevisionTwoId)
            ->where('sequence', 1)
            ->value('id');
        $this->assertGreaterThan(0, $revisionTwoMilestoneId);

        try {
            $projects->createValuation($workspace->getKey(), $projectId, $contractId, $owner, [
                'contract_revision_id' => $contractRevisionTwoId,
                'valuation_type' => 'interim',
                'period_start' => '2026-10-01',
                'period_end' => '2026-10-31',
                'items' => [[
                    'contract_milestone_id' => $revisionTwoMilestoneId,
                    'description' => 'صورتحساب بیش از سقف مرحله نسخه جاری',
                    'quantity' => '51.0000',
                    'unit_rate' => '1.0000',
                ]],
                'idempotency_key' => 'project-valuation-over-cap-01',
            ]);
            $this->fail('A milestone must not be invoiced beyond its approved contract amount.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }
    }

    public function test_milestone_correction_reconciles_advance_retention_and_partial_receipts_across_multiple_milestones(): void
    {
        [$owner, $tenant, $workspace] = $this->business('تطبیق چندمرحله‌ای صورت‌وضعیت');
        $operations = app(SharedOperationsService::class);
        $projects = app(ProjectAccountingService::class);
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency_precision' => 2, 'rounding_mode' => 'half_up']);

        $clientId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'کارفرمای تطبیق چندمرحله‌ای',
            'type' => 'customer',
        ]);
        $projectId = $projects->createProject($workspace->getKey(), $owner, [
            'code' => 'PRJ-MILESTONE-RECON',
            'title' => 'تطبیق چند مرحله پرداخت',
            'client_party_id' => $clientId,
            'budget_amount' => '100.0000',
            'currency' => $currency,
            'idempotency_key' => 'project-milestone-recon-create',
        ]);
        $contractId = $projects->createContract($workspace->getKey(), $projectId, $owner, [
            'contract_number' => 'MILESTONE-RECON-01',
            'contract_type' => 'main',
            'counterparty_party_id' => $clientId,
            'idempotency_key' => 'project-milestone-recon-contract',
        ]);
        $revisionId = $projects->createContractRevision($workspace->getKey(), $contractId, $owner, [
            'contract_amount' => '100.0000',
            'currency' => $currency,
            'advance_percent' => '10.0000',
            'retention_percent' => '10.0000',
            'guarantee_amount' => '0.0000',
            'milestones' => [
                ['sequence' => 1, 'title' => 'مرحله اول', 'amount' => '60.0000', 'planned_on' => '2027-01-31'],
                ['sequence' => 2, 'title' => 'مرحله دوم', 'amount' => '40.0000', 'planned_on' => '2027-03-31'],
            ],
            'idempotency_key' => 'project-milestone-recon-revision',
        ]);
        $projects->approveContractRevision($workspace->getKey(), $revisionId, $owner);

        $milestones = DB::table('project_accounting_contract_milestones')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('contract_revision_id', $revisionId)
            ->orderBy('sequence')
            ->get();
        $this->assertCount(2, $milestones);
        $firstMilestoneId = (int) $milestones[0]->id;
        $secondMilestoneId = (int) $milestones[1]->id;

        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب دریافت صورت‌وضعیت چندمرحله‌ای',
            'type' => 'cash',
            'currency' => $currency,
        ]);

        $originalId = $projects->createValuation($workspace->getKey(), $projectId, $contractId, $owner, [
            'contract_revision_id' => $revisionId,
            'valuation_type' => 'interim',
            'period_start' => '2026-06-01',
            'period_end' => '2026-06-30',
            'items' => [
                [
                    'contract_milestone_id' => $firstMilestoneId,
                    'description' => 'مبلغ اولیه مرحله اول',
                    'quantity' => '1.0000',
                    'unit_rate' => '60.0000',
                ],
                [
                    'contract_milestone_id' => $secondMilestoneId,
                    'description' => 'مبلغ اولیه مرحله دوم',
                    'quantity' => '1.0000',
                    'unit_rate' => '40.0000',
                ],
            ],
            'idempotency_key' => 'project-milestone-recon-original',
        ]);
        $projects->approveValuation($workspace->getKey(), $originalId, $owner);

        $correctionData = [
            'contract_revision_id' => $revisionId,
            'valuation_type' => 'interim',
            'period_start' => '2026-06-01',
            'period_end' => '2026-06-30',
            'correction_of_id' => $originalId,
            'items' => [
                [
                    'contract_milestone_id' => $firstMilestoneId,
                    'description' => 'اصلاح مبلغ مرحله اول',
                    'quantity' => '1.0000',
                    'unit_rate' => '55.0000',
                ],
                [
                    'contract_milestone_id' => $secondMilestoneId,
                    'description' => 'اصلاح مبلغ مرحله دوم',
                    'quantity' => '1.0000',
                    'unit_rate' => '35.0000',
                ],
            ],
            'idempotency_key' => 'project-milestone-recon-correction',
        ];
        $correctionId = $projects->createValuation(
            $workspace->getKey(),
            $projectId,
            $contractId,
            $owner,
            $correctionData,
        );
        $this->assertSame(
            $correctionId,
            $projects->createValuation(
                $workspace->getKey(),
                $projectId,
                $contractId,
                $owner,
                $correctionData,
            ),
        );
        $this->assertDatabaseHas('project_accounting_valuations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $correctionId,
            'correction_of_id' => $originalId,
            'gross_amount' => '90.0000',
            'advance_recovery' => '9.0000',
            'retention_amount' => '9.0000',
            'net_amount' => '72.0000',
            'status' => 'draft',
        ]);

        $correctionEntryId = $projects->approveValuation($workspace->getKey(), $correctionId, $owner);
        $this->assertDatabaseHas('ledger_entries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'reversal_of_id' => DB::table('project_accounting_valuations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $originalId)
                ->value('journal_entry_id'),
        ]);
        $this->assertGreaterThan(0, $correctionEntryId);

        $firstReceipt = [
            'amount' => '40.5000',
            'financial_account_id' => $account->getKey(),
            'received_at' => '2026-07-01 09:00:00',
            'idempotency_key' => 'project-milestone-recon-payment-1',
        ];
        $firstPaymentId = $projects->recordValuationSettlement(
            $workspace->getKey(),
            $correctionId,
            $owner,
            $firstReceipt,
        );
        $this->assertSame(
            $firstPaymentId,
            $projects->recordValuationSettlement($workspace->getKey(), $correctionId, $owner, $firstReceipt),
        );
        $dashboard = $projects->dashboard($workspace->getKey(), $projectId, $owner);
        $firstMilestone = collect($dashboard['contractMilestones'])->firstWhere('id', $firstMilestoneId);
        $secondMilestone = collect($dashboard['contractMilestones'])->firstWhere('id', $secondMilestoneId);
        $this->assertNotNull($firstMilestone);
        $this->assertNotNull($secondMilestone);
        $this->assertSame('55.0000', $firstMilestone->invoiced_amount);
        $this->assertSame('35.0000', $secondMilestone->invoiced_amount);
        $this->assertSame('30.2500', $firstMilestone->paid_amount);
        $this->assertSame('19.2500', $secondMilestone->paid_amount);
        $this->assertSame('24.7500', $firstMilestone->remaining_to_receive);
        $this->assertSame('15.7500', $secondMilestone->remaining_to_receive);

        $secondPaymentId = $projects->recordValuationSettlement($workspace->getKey(), $correctionId, $owner, [
            'amount' => '31.5000',
            'financial_account_id' => $account->getKey(),
            'received_at' => '2026-07-15 09:00:00',
            'idempotency_key' => 'project-milestone-recon-payment-2',
        ]);
        $this->assertNotSame($firstPaymentId, $secondPaymentId);
        $this->assertDatabaseHas('project_accounting_valuations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $correctionId,
            'received_amount' => '72.0000',
            'status' => 'partially_paid',
        ]);
        $projects->releaseValuationRetention(
            $workspace->getKey(),
            $correctionId,
            $owner,
            'آزادسازی سپرده پس از تسویه کامل مبلغ خالص صورت‌وضعیت',
        );
        $thirdPaymentId = $projects->recordValuationSettlement($workspace->getKey(), $correctionId, $owner, [
            'amount' => '9.0000',
            'financial_account_id' => $account->getKey(),
            'received_at' => '2026-07-16 09:00:00',
            'idempotency_key' => 'project-milestone-recon-payment-3',
        ]);
        $this->assertNotSame($secondPaymentId, $thirdPaymentId);
        $this->assertDatabaseHas('project_accounting_valuations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $correctionId,
            'received_amount' => '81.0000',
            'status' => 'settled',
        ]);

        $dashboard = $projects->dashboard($workspace->getKey(), $projectId, $owner);
        $firstMilestone = collect($dashboard['contractMilestones'])->firstWhere('id', $firstMilestoneId);
        $secondMilestone = collect($dashboard['contractMilestones'])->firstWhere('id', $secondMilestoneId);
        $this->assertSame('55.0000', $firstMilestone->paid_amount);
        $this->assertSame('35.0000', $secondMilestone->paid_amount);
        $this->assertSame('5.0000', $firstMilestone->remaining_to_invoice);
        $this->assertSame('5.0000', $secondMilestone->remaining_to_invoice);
        $this->assertSame('0.0000', $firstMilestone->remaining_to_receive);
        $this->assertSame('0.0000', $secondMilestone->remaining_to_receive);
        $this->assertSame('partially_paid', $firstMilestone->status);
        $this->assertSame('partially_paid', $secondMilestone->status);
    }

    public function test_contract_guarantee_issue_is_capped_idempotent_and_releasable(): void
    {
        [$owner, $tenant, $workspace] = $this->business('ضمانت قرارداد');
        $operations = app(SharedOperationsService::class);
        $projects = app(ProjectAccountingService::class);
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));

        $clientId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'کارفرمای ضمانت',
            'type' => 'customer',
        ]);
        $projectId = $projects->createProject($workspace->getKey(), $owner, [
            'code' => 'GUARANTEE-01',
            'title' => 'پروژه آزمون ضمانت',
            'client_party_id' => $clientId,
            'budget_amount' => '0.0000',
            'currency' => $currency,
            'idempotency_key' => 'project-guarantee-create-01',
        ]);
        $contractId = $projects->createContract($workspace->getKey(), $projectId, $owner, [
            'contract_number' => 'GUARANTEE-MAIN-01',
            'contract_type' => 'main',
            'counterparty_party_id' => $clientId,
            'idempotency_key' => 'project-guarantee-contract-01',
        ]);
        $revisionId = $projects->createContractRevision($workspace->getKey(), $contractId, $owner, [
            'contract_amount' => '1000.0000',
            'currency' => $currency,
            'guarantee_amount' => '500.0000',
            'milestones' => [
                [
                    'sequence' => 1,
                    'title' => 'تحویل فونداسیون',
                    'amount' => '400.0000',
                    'planned_on' => '2026-06-30',
                ],
            ],
            'idempotency_key' => 'project-guarantee-revision-01',
        ]);
        $projects->approveContractRevision($workspace->getKey(), $revisionId, $owner);
        $milestoneId = (int) DB::table('project_accounting_contract_milestones')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('contract_revision_id', $revisionId)
            ->where('sequence', 1)
            ->value('id');
        $this->assertGreaterThan(0, $milestoneId);

        Storage::fake('local');
        $guaranteeDocument = UploadedFile::fake()->create(
            'performance-guarantee.pdf',
            12,
            'application/pdf',
        );
        $documentId = $projects->attachDocument(
            $workspace->getKey(),
            $projectId,
            $owner,
            $guaranteeDocument,
            'project-guarantee-document-01',
        );

        $guaranteeData = [
            'contract_revision_id' => $revisionId,
            'guarantee_type' => 'performance',
            'instrument_type' => 'bank_guarantee',
            'reference_number' => 'BG-TEST-0001',
            'issuer_name' => 'بانک آزمون',
            'amount' => '300.0000',
            'document_id' => $documentId,
            'contract_milestone_id' => $milestoneId,
            'issued_on' => '2026-01-01',
            'expires_on' => '2027-01-31',
            'notes' => 'ضمانت حسن انجام کار',
            'idempotency_key' => 'project-guarantee-issue-01',
        ];
        $otherProjectId = $projects->createProject($workspace->getKey(), $owner, [
            'code' => 'GUARANTEE-OTHER',
            'title' => 'پروژه دیگر برای آزمون پیوست',
            'client_party_id' => $clientId,
            'budget_amount' => '0.0000',
            'currency' => $currency,
            'idempotency_key' => 'project-guarantee-other-01',
        ]);
        $otherDocumentId = $projects->attachDocument(
            $workspace->getKey(),
            $otherProjectId,
            $owner,
            UploadedFile::fake()->create('other-project.pdf', 10, 'application/pdf'),
            'project-guarantee-other-document-01',
        );

        $guaranteeData = [
            'contract_revision_id' => $firstRevisionId,
            'guarantee_type' => 'performance',
            'instrument_type' => 'bank_guarantee',
            'reference_number' => 'BG-CAP-0001',
            'issuer_name' => 'بانک سقف ضمانت',
            'amount' => '300.0050',
            'issued_on' => '2026-01-01',
            'expires_on' => '2027-12-31',
            'idempotency_key' => 'guarantee-cap-issue-0001',
        ];

        try {
            $projects->issueContractGuarantee($workspace->getKey(), $contractId, $owner, [
                ...$guaranteeData,
                'amount' => '0.0040',
                'reference_number' => 'BG-CAP-ROUNDS-TO-ZERO',
                'idempotency_key' => 'guarantee-cap-rounding-zero',
            ]);
            $this->fail('A guarantee amount that rounds to zero in the organization currency must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }

        $guaranteeId = $projects->issueContractGuarantee($workspace->getKey(), $contractId, $owner, $guaranteeData);

        $secondRevisionId = $projects->createContractRevision($workspace->getKey(), $contractId, $owner, [
            'contract_amount' => '1000.0000',
            'currency' => $currency,
            'guarantee_amount' => '250.0000',
            'change_summary' => 'کاهش سقف ضمانت با حفظ تعهدهای جاری',
            'idempotency_key' => 'guarantee-cap-revision-0002',
        ]);

        try {
            $projects->approveContractRevision($workspace->getKey(), $secondRevisionId, $owner);
            $this->fail('A revised guarantee cap must not fall below active, unexpired guarantees.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('guarantee_amount', $exception->errors());
        }

        $this->assertDatabaseHas('project_accounting_contract_revisions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $firstRevisionId,
            'status' => 'approved',
        ]);
        $this->assertDatabaseHas('project_accounting_contract_revisions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $secondRevisionId,
            'status' => 'draft',
        ]);
        $this->assertDatabaseHas('project_accounting_contract_guarantees', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $guaranteeId,
            'contract_id' => $contractId,
            'contract_revision_id' => $firstRevisionId,
            'amount' => '300.0100',
            'status' => 'active',
        ]);
    }
}
