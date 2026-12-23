<?php

namespace Tests\Feature\Projects;

use App\Models\Plan;
use App\Models\User;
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
            ['name' => $name, 'workspace_profile' => 'contracting.company'],
            ['name' => $name.' سازمان', 'contracting_type' => 'company'],
        );
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    public function test_selected_project_csv_export_is_workspace_scoped_and_contains_authorized_financial_values(): void
    {
        [$owner, $tenant, $workspace] = $this->business('خروجی امن پروژه‌ها');
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));

        $projects = app(ProjectAccountingService::class);
        $visibleProjectId = $projects->createProject($workspace->getKey(), $owner, [
            'title' => 'پروژه قابل خروجی',
            'budget_amount' => '1500.0000',
            'currency' => $currency,
            'idempotency_key' => 'project-csv-visible-00000001',
        ]);

        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری مستقل خروجی', 'workspace_profile' => 'contracting.company'],
            ['name' => 'سازمان مستقل خروجی', 'contracting_type' => 'company', 'currency' => $currency],
        );
        app(CurrentTenant::class)->set($tenant);
        $foreignProjectId = app(ProjectAccountingService::class)->createProject($otherWorkspace->getKey(), $owner, [
            'title' => 'نباید صادر شود',
            'budget_amount' => '9000.0000',
            'currency' => $currency,
            'idempotency_key' => 'project-csv-foreign-0000001',
        ]);

        $this->actingAs($owner)
            ->get(route('workspaces.projects.export', [
                'workspace' => $workspace->getKey(),
                'ids' => [$visibleProjectId, $foreignProjectId],
            ]))
            ->assertNotFound();

        $response = $this->actingAs($owner)
            ->get(route('workspaces.projects.export', [
                'workspace' => $workspace->getKey(),
                'ids' => [$visibleProjectId],
            ]))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $this->assertStringContainsString('پروژه قابل خروجی', $response->streamedContent());
        $this->assertStringContainsString('1500.0000', $response->streamedContent());
    }

    public function test_project_and_wbs_stage_codes_are_generated_automatically_per_project(): void
    {
        [$owner, $tenant, $workspace] = $this->business('شناسه خودکار پروژه‌ها');
        $projects = app(ProjectAccountingService::class);
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));

        $projectOne = $projects->createProject($workspace->getKey(), $owner, [
            'title' => 'پروژه خودکار اول',
            'budget_amount' => '0.0000',
            'currency' => $currency,
            'idempotency_key' => 'auto-project-code-create-0001',
        ]);
        $projectTwo = $projects->createProject($workspace->getKey(), $owner, [
            'title' => 'پروژه خودکار دوم',
            'budget_amount' => '0.0000',
            'currency' => $currency,
            'idempotency_key' => 'auto-project-code-create-0002',
        ]);
        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای پروژه مستقل', 'workspace_profile' => 'contracting.company'],
            ['name' => 'سازمان پروژه مستقل', 'contracting_type' => 'company', 'currency' => $currency],
        );
        app(CurrentTenant::class)->set($tenant);
        $projectOtherWorkspace = app(ProjectAccountingService::class)->createProject($otherWorkspace->getKey(), $owner, [
            'title' => 'پروژه در فضای مستقل',
            'budget_amount' => '0.0000',
            'currency' => $currency,
            'idempotency_key' => 'auto-project-code-other-workspace',
        ]);

        $this->assertDatabaseHas('project_accounting_projects', [
            'id' => $projectOne,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'PRJ-01',
        ]);
        $this->assertDatabaseHas('project_accounting_projects', [
            'id' => $projectTwo,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'PRJ-02',
        ]);
        $this->assertDatabaseHas('project_accounting_projects', [
            'id' => $projectOtherWorkspace,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $otherWorkspace->getKey(),
            'code' => 'PRJ-01',
        ]);

        $stageOne = $projects->createStage($workspace->getKey(), $projectOne, $owner, [
            'title' => 'مرحله اول',
            'weight_percent' => '0.0000',
            'budget_amount' => '0.0000',
            'idempotency_key' => 'auto-project-stage-code-0001',
        ]);
        $stageTwo = $projects->createStage($workspace->getKey(), $projectOne, $owner, [
            'title' => 'مرحله دوم',
            'weight_percent' => '0.0000',
            'budget_amount' => '0.0000',
            'idempotency_key' => 'auto-project-stage-code-0002',
        ]);
        $stageOtherProject = $projects->createStage($workspace->getKey(), $projectTwo, $owner, [
            'title' => 'مرحله پروژه دوم',
            'weight_percent' => '0.0000',
            'budget_amount' => '0.0000',
            'idempotency_key' => 'auto-project-stage-code-other-project',
        ]);

        $this->assertDatabaseHas('project_accounting_stages', [
            'id' => $stageOne,
            'project_id' => $projectOne,
        ]);
        $this->assertDatabaseHas('project_accounting_stages', [
            'id' => $stageTwo,
            'project_id' => $projectOne,
        ]);
        $this->assertDatabaseHas('project_accounting_stages', [
            'id' => $stageOtherProject,
            'project_id' => $projectTwo,
            'code' => 'WBS-01',
        ]);

        $revision = (int) DB::table('project_accounting_stages')
            ->where('id', $stageOne)
            ->value('wbs_revision_id');
        $projects->updateStage($workspace->getKey(), $projectOne, $stageOne, $owner, [
            'title' => 'مرحله اول ویرایش‌شده',
            'weight_percent' => '0.0000',
            'budget_amount' => '0.0000',
            'idempotency_key' => 'auto-project-stage-update-0001',
        ]);
        $this->assertDatabaseHas('project_accounting_stages', [
            'id' => $stageOne,
            'wbs_revision_id' => $revision,
            'code' => 'WBS-01',
            'title' => 'مرحله اول ویرایش‌شده',
        ]);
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
            'title' => 'اجرای کل پروژه',
            'weight_percent' => '0.0000',
            'budget_amount' => '100000.0000',
            'planned_start_on' => '2026-01-01',
            'planned_finish_on' => '2026-12-31',
            'idempotency_key' => 'project-stage-root-01',
        ]);
        $stageA = $projects->createStage($workspace->getKey(), $projectId, $owner, [
            'parent_stage_id' => $parentStage,
            'title' => 'زیرسازی',
            'weight_percent' => '60.0000',
            'budget_amount' => '60000.0000',
            'planned_start_on' => '2026-01-01',
            'planned_finish_on' => '2026-06-30',
            'idempotency_key' => 'project-stage-test-001',
        ]);
        $stageB = $projects->createStage($workspace->getKey(), $projectId, $owner, [
            'parent_stage_id' => $parentStage,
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
            ->where('title', 'اجرای کل پروژه')
            ->firstOrFail();
        $clonedStageA = DB::table('project_accounting_stages')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('project_id', $projectId)
            ->where('wbs_revision_id', $wbsRevisionId)
            ->where('title', 'زیرسازی')
            ->firstOrFail();
        $clonedStageB = DB::table('project_accounting_stages')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('project_id', $projectId)
            ->where('wbs_revision_id', $wbsRevisionId)
            ->where('title', 'اجرای سازه')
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

        $portfolio = $projects->dashboardSummary($workspace->getKey(), $owner);
        $portfolioFinancial = collect($portfolio['financial_summary_by_currency'])
            ->firstWhere('currency', $currency);

        $this->assertTrue($portfolio['can_view_finance']);
        $this->assertNotNull($portfolioFinancial);
        $this->assertSame(1, $portfolioFinancial['project_count']);
        $this->assertSame('150.0000', $portfolioFinancial['budget_total']);
        $this->assertSame('108.0000', $portfolioFinancial['income_total']);
        $this->assertSame('0.0000', $portfolioFinancial['expense_total']);
        $this->assertSame('108.0000', $portfolioFinancial['profit_total']);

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

        $dashboardWithDraftCorrection = $projects->dashboard($workspace->getKey(), $projectId, $owner);
        $originalValuationView = collect($dashboardWithDraftCorrection['valuations'])->firstWhere('id', $originalId);
        $this->assertNotNull($originalValuationView);
        $this->assertTrue($originalValuationView->has_active_correction);
        $this->assertSame('0.0000', $originalValuationView->remaining_payable_amount);
        $this->assertFalse($originalValuationView->can_release_retention);
        $draftCorrectionView = collect($dashboardWithDraftCorrection['valuations'])->firstWhere('id', $correctionId);
        $this->assertNotNull($draftCorrectionView);
        $this->assertSame('0.0000', $draftCorrectionView->remaining_payable_amount);

        try {
            $duplicateCorrection = $correctionData;
            $duplicateCorrection['idempotency_key'] = 'project-milestone-recon-duplicate-correction';
            $projects->createValuation(
                $workspace->getKey(),
                $projectId,
                $contractId,
                $owner,
                $duplicateCorrection,
            );
            $this->fail('A valuation must not accept a second active correction.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('correction_of_id', $exception->errors());
        }

        try {
            $projects->recordValuationSettlement($workspace->getKey(), $originalId, $owner, [
                'amount' => '1.0000',
                'financial_account_id' => $account->getKey(),
                'received_at' => '2026-07-02 09:00:00',
                'idempotency_key' => 'project-milestone-original-blocked',
            ]);
            $this->fail('A valuation with an active correction must not be presented or accepted as payable.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('valuation', $exception->errors());
        }

        $projects->cancelValuationDraft($workspace->getKey(), $correctionId, $owner);
        $dashboardAfterCorrectionCancellation = $projects->dashboard($workspace->getKey(), $projectId, $owner);
        $restoredOriginalView = collect($dashboardAfterCorrectionCancellation['valuations'])
            ->firstWhere('id', $originalId);
        $this->assertNotNull($restoredOriginalView);
        $this->assertFalse($restoredOriginalView->has_active_correction);
        $this->assertSame('80.0000', $restoredOriginalView->remaining_payable_amount);
        $this->assertDatabaseHas('project_accounting_valuations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $correctionId,
            'status' => 'cancelled',
            'correction_of_id' => null,
            'cancelled_correction_of_id' => $originalId,
        ]);

        $correctionData['idempotency_key'] = 'project-milestone-recon-correction-after-cancel';
        $correctionId = $projects->createValuation(
            $workspace->getKey(),
            $projectId,
            $contractId,
            $owner,
            $correctionData,
        );
        $this->assertDatabaseHas('project_accounting_valuations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $correctionId,
            'correction_of_id' => $originalId,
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
        $guaranteeDocument = UploadedFile::fake()->createWithContent('performance-guarantee.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n");
        $documentId = $projects->attachDocument(
            $workspace->getKey(),
            $projectId,
            $owner,
            $guaranteeDocument,
            'project-guarantee-document-01',
        );
        $documentPath = (string) DB::table('project_accounting_documents')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $documentId)
            ->value('path');
        $expectedDocumentBytes = Storage::disk('local')->get($documentPath);
        $storedDocument = DB::table('project_accounting_documents')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $documentId)
            ->first(['size_bytes', 'sha256']);
        $this->assertSame(strlen($expectedDocumentBytes), (int) $storedDocument->size_bytes);
        $this->assertSame(hash('sha256', $expectedDocumentBytes), $storedDocument->sha256);

        $verifiedDownload = $projects->documentDownload(
            $workspace->getKey(),
            $documentId,
            $owner,
        );
        $this->assertIsResource($verifiedDownload['verified_stream']);
        try {
            $this->assertSame(
                $expectedDocumentBytes,
                stream_get_contents($verifiedDownload['verified_stream']),
                'The download must stream the exact SHA-256-verified bytes.',
            );
        } finally {
            fclose($verifiedDownload['verified_stream']);
        }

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
            UploadedFile::fake()->createWithContent('other-project.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n"),
            'project-guarantee-other-document-01',
        );
        $tamperedDocumentId = $projects->attachDocument(
            $workspace->getKey(),
            $projectId,
            $owner,
            UploadedFile::fake()->createWithContent('tampered-guarantee.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n"),
            'project-guarantee-tampered-document-01',
        );
        $tamperedPath = (string) DB::table('project_accounting_documents')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $tamperedDocumentId)
            ->value('path');
        Storage::disk('local')->put($tamperedPath, 'modified private document content');

        try {
            $projects->documentDownload($workspace->getKey(), $tamperedDocumentId, $owner);
            $this->fail('A private document with a modified SHA-256 digest must not be downloaded.');
        } catch (NotFoundHttpException) {
            $this->assertDatabaseHas('audit_events', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'event_key' => 'projects.document.integrity_failed',
                'subject_id' => $tamperedDocumentId,
            ]);
        }

        try {
            $projects->issueContractGuarantee($workspace->getKey(), $contractId, $owner, [
                ...$guaranteeData,
                'document_id' => $tamperedDocumentId,
                'reference_number' => 'BG-TAMPERED-DOCUMENT',
                'idempotency_key' => 'project-guarantee-tampered-document',
            ]);
            $this->fail('A modified private project document must not be attached to a guarantee.');
        } catch (NotFoundHttpException) {
            $this->assertDatabaseMissing('project_accounting_contract_guarantees', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'reference_number' => 'BG-TAMPERED-DOCUMENT',
            ]);
        }

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'projects.document.integrity_failed',
            'subject_id' => $tamperedDocumentId,
        ]);

        try {
            $projects->issueContractGuarantee($workspace->getKey(), $contractId, $owner, [
                ...$guaranteeData,
                'document_id' => $otherDocumentId,
                'reference_number' => 'BG-CROSS-PROJECT',
                'amount' => '50.0000',
                'idempotency_key' => 'project-guarantee-cross-project-doc',
            ]);
            $this->fail('A guarantee must not attach a document from another project.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('document_id', $exception->errors());
        }

        $guaranteeId = $projects->issueContractGuarantee($workspace->getKey(), $contractId, $owner, $guaranteeData);
        $this->assertSame(
            $guaranteeId,
            $projects->issueContractGuarantee($workspace->getKey(), $contractId, $owner, $guaranteeData),
            'Retrying the same guarantee request must return the original instrument.',
        );
        $this->assertDatabaseHas('project_accounting_contract_guarantees', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $guaranteeId,
            'contract_id' => $contractId,
            'contract_revision_id' => $revisionId,
            'document_id' => $documentId,
            'contract_milestone_id' => $milestoneId,
            'amount' => '300.0000',
            'currency' => $currency,
            'status' => 'active',
        ]);

        $projectDashboard = $projects->dashboard($workspace->getKey(), $projectId, $owner);
        $linkedGuarantee = collect($projectDashboard['contractGuarantees'])->firstWhere('id', $guaranteeId);
        $this->assertNotNull($linkedGuarantee);
        $this->assertSame($milestoneId, (int) $linkedGuarantee->contract_milestone_id);
        $this->assertSame('تحویل فونداسیون', $linkedGuarantee->contract_milestone_title);
        $this->assertSame(1, (int) $linkedGuarantee->contract_milestone_sequence);

        $subcontractorId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'پیمانکار فرعی آزمون ضمانت',
            'type' => 'supplier',
        ]);
        $otherContractId = $projects->createContract($workspace->getKey(), $projectId, $owner, [
            'contract_number' => 'GUARANTEE-SUB-01',
            'contract_type' => 'subcontract',
            'counterparty_party_id' => $subcontractorId,
            'idempotency_key' => 'project-guarantee-subcontract-01',
        ]);
        $otherRevisionId = $projects->createContractRevision($workspace->getKey(), $otherContractId, $owner, [
            'contract_amount' => '200.0000',
            'currency' => $currency,
            'guarantee_amount' => '100.0000',
            'milestones' => [
                [
                    'sequence' => 1,
                    'title' => 'تحویل پیمانکار فرعی',
                    'amount' => '200.0000',
                    'planned_on' => '2026-07-31',
                ],
            ],
            'idempotency_key' => 'project-guarantee-sub-revision-01',
        ]);
        $projects->approveContractRevision($workspace->getKey(), $otherRevisionId, $owner);
        $otherMilestoneId = (int) DB::table('project_accounting_contract_milestones')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('contract_revision_id', $otherRevisionId)
            ->value('id');

        try {
            $projects->issueContractGuarantee($workspace->getKey(), $contractId, $owner, [
                ...$guaranteeData,
                'contract_milestone_id' => $otherMilestoneId,
                'reference_number' => 'BG-CROSS-REVISION-MILESTONE',
                'amount' => '10.0000',
                'idempotency_key' => 'project-guarantee-cross-revision-milestone',
            ]);
            $this->fail('A guarantee cannot reference a milestone from another contract revision.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('contract_milestone_id', $exception->errors());
        }

        try {
            DB::table('project_accounting_contract_guarantees')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'contract_id' => $contractId,
                'contract_revision_id' => $otherRevisionId,
                'contract_milestone_id' => $otherMilestoneId,
                'guarantee_type' => 'performance',
                'instrument_type' => 'bank_guarantee',
                'reference_number' => 'BG-DB-CROSS-CONTRACT',
                'issuer_name' => 'بانک آزمون پایگاه داده',
                'amount' => '1.0000',
                'currency' => $currency,
                'issued_on' => '2026-01-01',
                'expires_on' => '2027-01-01',
                'status' => 'active',
                'idempotency_key' => 'project-guarantee-db-scope-invalid',
                'payload_hash' => hash('sha256', 'invalid-cross-contract-guarantee'),
                'created_by' => $owner->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('The database must reject a guarantee that mixes a contract with another contract revision.');
        } catch (QueryException) {
            $this->assertDatabaseMissing('project_accounting_contract_guarantees', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'reference_number' => 'BG-DB-CROSS-CONTRACT',
            ]);
        }

        try {
            DB::table('project_accounting_contract_guarantees')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'contract_id' => $contractId,
                'contract_revision_id' => $revisionId,
                'contract_milestone_id' => $otherMilestoneId,
                'guarantee_type' => 'performance',
                'instrument_type' => 'bank_guarantee',
                'reference_number' => 'BG-DB-CROSS-MILESTONE',
                'issuer_name' => 'بانک آزمون مرحله',
                'amount' => '1.0000',
                'currency' => $currency,
                'issued_on' => '2026-01-01',
                'expires_on' => '2027-01-01',
                'status' => 'active',
                'idempotency_key' => 'project-guarantee-db-milestone-invalid',
                'payload_hash' => hash('sha256', 'invalid-cross-revision-milestone'),
                'created_by' => $owner->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('The database must reject a milestone from another contract revision.');
        } catch (QueryException) {
            $this->assertDatabaseMissing('project_accounting_contract_guarantees', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'reference_number' => 'BG-DB-CROSS-MILESTONE',
            ]);
        }

        try {
            $projects->issueContractGuarantee($workspace->getKey(), $contractId, $owner, [
                ...$guaranteeData,
                'reference_number' => 'BG-TEST-0001',
                'amount' => '50.0000',
                'idempotency_key' => 'project-guarantee-reference-duplicate',
            ]);
            $this->fail('A guarantee reference must be unique for the same issuer in one workspace.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('reference_number', $exception->errors());
        }

        $issuedAudit = DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'projects.contract.guarantee.issued')
            ->where('subject_id', $guaranteeId)
            ->first();
        $this->assertNotNull($issuedAudit);
        $issuedMetadata = json_decode((string) $issuedAudit->metadata, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('300.0000', $issuedMetadata['amount']);
        $this->assertSame($currency, $issuedMetadata['currency']);
        $this->assertSame('performance', $issuedMetadata['guarantee_type']);
        $this->assertSame($milestoneId, $issuedMetadata['contract_milestone_id']);

        try {
            $projects->issueContractGuarantee($workspace->getKey(), $contractId, $owner, [
                ...$guaranteeData,
                'reference_number' => 'BG-TEST-0002',
                'amount' => '250.0000',
                'idempotency_key' => 'project-guarantee-issue-02',
            ]);
            $this->fail('Active guarantees must not exceed the approved revision guarantee amount.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }

        try {
            $projects->releaseContractGuarantee($workspace->getKey(), $guaranteeId, $owner, str_repeat('x', 501));
            $this->fail('A release reason longer than 500 characters must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('release_note', $exception->errors());
        }
        $this->assertDatabaseHas('project_accounting_contract_guarantees', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $guaranteeId,
            'status' => 'active',
        ]);

        $projects->releaseContractGuarantee($workspace->getKey(), $guaranteeId, $owner, 'شرایط آزادسازی محقق شد.');
        $projects->releaseContractGuarantee($workspace->getKey(), $guaranteeId, $owner, 'تکرار درخواست آزادسازی');
        $this->assertDatabaseHas('project_accounting_contract_guarantees', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $guaranteeId,
            'status' => 'released',
            'released_by' => $owner->getKey(),
            'release_note' => 'شرایط آزادسازی محقق شد.',
        ]);

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'projects.contract.guarantee.released',
            'subject_type' => 'project_accounting_contract_guarantee',
            'subject_id' => $guaranteeId,
        ]);

        $expiredGuaranteeId = $projects->issueContractGuarantee($workspace->getKey(), $contractId, $owner, [
            ...$guaranteeData,
            'reference_number' => 'BG-TEST-EXPIRED',
            'amount' => '400.0000',
            'issued_on' => '2026-01-01',
            'expires_on' => '2026-06-30',
            'idempotency_key' => 'project-guarantee-expired-01',
        ]);

        $activeOldRevisionGuaranteeId = $projects->issueContractGuarantee($workspace->getKey(), $contractId, $owner, [
            ...$guaranteeData,
            'reference_number' => 'BG-TEST-OLD-ACTIVE',
            'amount' => '400.0000',
            'expires_on' => '2027-01-31',
            'idempotency_key' => 'project-guarantee-old-active-01',
        ]);

        $revisionTwoData = [
            'contract_amount' => '1200.0000',
            'currency' => $currency,
            'guarantee_amount' => '500.0000',
            'change_summary' => 'افزایش سقف قرارداد با حفظ ضمانت‌های فعال قبلی',
            'idempotency_key' => 'project-guarantee-revision-02',
        ];
        $revisionTwoId = $projects->createContractRevision(
            $workspace->getKey(),
            $contractId,
            $owner,
            $revisionTwoData,
        );
        $this->assertSame(
            $revisionTwoId,
            $projects->createContractRevision(
                $workspace->getKey(),
                $contractId,
                $owner,
                $revisionTwoData,
            ),
        );

        try {
            $projects->createContractRevision($workspace->getKey(), $contractId, $owner, [
                ...$revisionTwoData,
                'change_summary' => 'نسخه پیش‌نویس موازی',
                'idempotency_key' => 'project-guarantee-revision-parallel',
            ]);
            $this->fail('A contract must not have competing draft revisions.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('contract_revision', $exception->errors());
        }

        $projects->approveContractRevision($workspace->getKey(), $revisionTwoId, $owner);
        // Replaying the earlier approval does not reactivate the superseded revision.
        $projects->approveContractRevision($workspace->getKey(), $revisionId, $owner);

        $this->assertDatabaseHas('project_accounting_contract_revisions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $revisionId,
            'status' => 'superseded',
        ]);
        $this->assertDatabaseHas('project_accounting_contract_revisions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $revisionTwoId,
            'status' => 'approved',
        ]);

        // A retry for an existing guarantee remains idempotent after its revision is superseded.
        $this->assertSame(
            $guaranteeId,
            $projects->issueContractGuarantee($workspace->getKey(), $contractId, $owner, $guaranteeData),
        );

        try {
            $projects->issueContractGuarantee($workspace->getKey(), $contractId, $owner, [
                ...$guaranteeData,
                'contract_revision_id' => $revisionId,
                'reference_number' => 'BG-OLD-REVISION-NEW',
                'amount' => '10.0000',
                'idempotency_key' => 'project-guarantee-old-revision-denied',
            ]);
            $this->fail('A new guarantee must not be issued under a superseded contract revision.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('contract_revision_id', $exception->errors());
        }

        try {
            $projects->issueContractGuarantee($workspace->getKey(), $contractId, $owner, [
                ...$guaranteeData,
                'contract_revision_id' => $revisionTwoId,
                'contract_milestone_id' => null,
                'reference_number' => 'BG-NEW-REVISION-OVER-CAP',
                'amount' => '150.0000',
                'idempotency_key' => 'project-guarantee-new-revision-over-cap',
            ]);
            $this->fail('Active guarantees on superseded revisions must count against the new contract cap.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }

        $newRevisionGuaranteeId = $projects->issueContractGuarantee($workspace->getKey(), $contractId, $owner, [
            ...$guaranteeData,
            'contract_revision_id' => $revisionTwoId,
            'contract_milestone_id' => null,
            'reference_number' => 'BG-NEW-REVISION-VALID',
            'amount' => '100.0000',
            'idempotency_key' => 'project-guarantee-new-revision-valid',
        ]);

        try {
            $projects->issueContractGuarantee($workspace->getKey(), $contractId, $owner, [
                ...$guaranteeData,
                'contract_revision_id' => $revisionTwoId,
                'contract_milestone_id' => null,
                'reference_number' => 'BG-NEW-REVISION-EXCESS',
                'amount' => '0.0100',
                'idempotency_key' => 'project-guarantee-new-revision-excess',
            ]);
            $this->fail('All current and carried-forward guarantee exposure must stay within the latest revision cap.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }

        $this->assertDatabaseHas('project_accounting_contract_guarantees', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $activeOldRevisionGuaranteeId,
            'contract_revision_id' => $revisionId,
            'amount' => '400.0000',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('project_accounting_contract_guarantees', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $newRevisionGuaranteeId,
            'contract_revision_id' => $revisionTwoId,
            'amount' => '100.0000',
            'status' => 'active',
        ]);
        $dashboard = $projects->dashboard($workspace->getKey(), $projectId, $owner);
        $linkedGuarantee = collect($dashboard['contractGuarantees'])->firstWhere('id', $guaranteeId);
        $this->assertNotNull($linkedGuarantee);
        $this->assertSame($documentId, (int) $linkedGuarantee->document_id);
        $this->assertSame('performance-guarantee.pdf', $linkedGuarantee->document_name);
        Storage::disk('local')->assertExists((string) DB::table('project_accounting_documents')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $documentId)
            ->value('path'));

        $expiredGuarantee = collect($dashboard['contractGuarantees'])->firstWhere('id', $expiredGuaranteeId);
        $this->assertNotNull($expiredGuarantee);
        $this->assertSame('active', $expiredGuarantee->status);
        $this->assertSame('expired', $expiredGuarantee->display_status);
    }

    public function test_guarantee_issuance_uses_currency_precision_and_revision_approval_preserves_active_commitments(): void
    {
        [$owner, $tenant, $workspace] = $this->business('دقت ارز و سقف ضمانت');
        $operations = app(SharedOperationsService::class);
        $projects = app(ProjectAccountingService::class);
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        $clientId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'کارفرمای دقت ارز',
            'type' => 'customer',
        ]);
        $projectId = $projects->createProject($workspace->getKey(), $owner, [
            'code' => 'GUARANTEE-ROUND-01',
            'title' => 'آزمون گردکردن ضمانت',
            'client_party_id' => $clientId,
            'budget_amount' => '0.0000',
            'currency' => $currency,
            'idempotency_key' => 'guarantee-round-project-0001',
        ]);
        $contractId = $projects->createContract($workspace->getKey(), $projectId, $owner, [
            'contract_number' => 'GUARANTEE-ROUND-MAIN-01',
            'contract_type' => 'main',
            'counterparty_party_id' => $clientId,
            'idempotency_key' => 'guarantee-round-contract-0001',
        ]);
        $firstRevisionId = $projects->createContractRevision($workspace->getKey(), $contractId, $owner, [
            'contract_amount' => '1000.0000',
            'currency' => $currency,
            'guarantee_amount' => '500.0000',
            'idempotency_key' => 'guarantee-round-revision-0001',
        ]);
        $projects->approveContractRevision($workspace->getKey(), $firstRevisionId, $owner);

        try {
            $projects->issueContractGuarantee($workspace->getKey(), $contractId, $owner, [
                'contract_revision_id' => $firstRevisionId,
                'guarantee_type' => 'performance',
                'instrument_type' => 'bank_guarantee',
                'reference_number' => 'BG-INVALID-DATE',
                'issuer_name' => 'بانک گردکردن',
                'amount' => '10.0000',
                'issued_on' => '2026-02-30',
                'expires_on' => '2027-12-31',
                'idempotency_key' => 'guarantee-round-invalid-date',
            ]);
            $this->fail('Invalid calendar dates must be rejected by the service.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('expires_on', $exception->errors());
        }

        try {
            $projects->issueContractGuarantee($workspace->getKey(), $contractId, $owner, [
                'contract_revision_id' => $firstRevisionId,
                'guarantee_type' => 'performance',
                'instrument_type' => 'bank_guarantee',
                'reference_number' => 'BG-ROUND-ZERO',
                'issuer_name' => 'بانک گردکردن',
                'amount' => '0.0040',
                'issued_on' => '2026-01-01',
                'expires_on' => '2027-12-31',
                'idempotency_key' => 'guarantee-round-zero-0001',
            ]);
            $this->fail('A guarantee amount rounded to zero must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }

        $guaranteeData = [
            'contract_revision_id' => $firstRevisionId,
            'guarantee_type' => 'performance',
            'instrument_type' => 'bank_guarantee',
            'reference_number' => 'BG-ROUND-300',
            'issuer_name' => 'بانک گردکردن',
            'amount' => '300.0050',
            'issued_on' => '2026-01-01',
            'expires_on' => '2027-12-31',
            'idempotency_key' => 'guarantee-round-300-0001',
        ];
        $guaranteeId = $projects->issueContractGuarantee($workspace->getKey(), $contractId, $owner, $guaranteeData);

        $this->assertDatabaseHas('project_accounting_contract_guarantees', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $guaranteeId,
            'amount' => '300.0100',
            'currency' => $currency,
        ]);
        $this->assertSame(
            $guaranteeId,
            $projects->issueContractGuarantee($workspace->getKey(), $contractId, $owner, $guaranteeData),
            'The original raw amount payload must remain idempotent after currency normalization.',
        );

        $secondRevisionId = $projects->createContractRevision($workspace->getKey(), $contractId, $owner, [
            'contract_amount' => '1000.0000',
            'currency' => $currency,
            'guarantee_amount' => '250.0000',
            'change_summary' => 'کاهش سقف ضمانت بدون تعیین‌تکلیف تعهد موجود',
            'idempotency_key' => 'guarantee-round-revision-0002',
        ]);

        try {
            $projects->approveContractRevision($workspace->getKey(), $secondRevisionId, $owner);
            $this->fail('A contract revision must not reduce the guarantee cap below active commitments.');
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
    }

    public function test_private_project_document_download_rejects_modified_file_and_records_integrity_event(): void
    {
        [$owner, $tenant, $workspace] = $this->business('اعتبارسنجی دانلود مدرک خصوصی');
        $projects = app(ProjectAccountingService::class);
        $projectId = $projects->createProject($workspace->getKey(), $owner, [
            'code' => 'PRIVATE-DOCUMENT-INTEGRITY',
            'title' => 'آزمون صحت دانلود مدرک خصوصی',
            'budget_amount' => '0.0000',
            'currency' => strtoupper((string) DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->value('currency')),
            'idempotency_key' => 'private-document-integrity-project',
        ]);

        Storage::fake('local');
        $documentId = $projects->attachDocument(
            $workspace->getKey(),
            $projectId,
            $owner,
            UploadedFile::fake()->createWithContent('integrity-check.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n"),
            'private-document-integrity-upload',
        );
        $path = (string) DB::table('project_accounting_documents')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $documentId)
            ->value('path');
        Storage::disk('local')->put($path, 'tampered content with a different digest');

        try {
            $projects->documentDownload($workspace->getKey(), $documentId, $owner);
            $this->fail('A private document whose stored bytes no longer match SHA-256 must not be downloaded.');
        } catch (NotFoundHttpException) {
            $this->assertDatabaseHas('audit_events', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'event_key' => 'projects.document.integrity_failed',
                'subject_id' => $documentId,
            ]);
        }
    }

    public function test_private_project_document_download_is_limited_to_the_assigned_branch(): void
    {
        [$owner, $tenant, $workspace] = $this->business('محدودیت شعبه در دانلود مدارک');
        $branchService = app(CreateBranch::class);
        $projectBranch = $branchService->execute($workspace, $owner, [
            'name' => 'شعبه صاحب پروژه',
            'code' => 'DOC-PROJECT-A',
            'is_main' => false,
            'status' => 'active',
        ]);
        $readerBranch = $branchService->execute($workspace, $owner, [
            'name' => 'شعبه کاربر مشاهده‌گر',
            'code' => 'DOC-READER-B',
            'is_main' => false,
            'status' => 'active',
        ]);

        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $projects = app(ProjectAccountingService::class);
        $projectId = $projects->createProject($workspace->getKey(), $owner, [
            'code' => 'PRIVATE-BRANCH-DOCUMENT',
            'title' => 'مدرک محدود به شعبه پروژه',
            'branch_id' => $projectBranch->getKey(),
            'budget_amount' => '0.0000',
            'currency' => $currency,
            'idempotency_key' => 'private-branch-document-project',
        ]);

        Storage::fake('local');
        $documentId = $projects->attachDocument(
            $workspace->getKey(),
            $projectId,
            $owner,
            UploadedFile::fake()->createWithContent('branch-private.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n"),
            'private-branch-document-upload',
        );

        $reader = User::factory()->create();
        $readerRole = 'private-document-branch-viewer';
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $readerRole,
            'name' => 'مشاهده‌گر مدارک شعبه',
            'permissions' => json_encode(['projects.view'], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $tenant->users()->attach($reader->getKey(), ['role' => 'member']);
        $workspace->users()->attach($reader->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => $readerRole,
            'status' => 'active',
        ]);
        app(ManageBranchMembers::class)->add(
            $readerBranch,
            $owner,
            (int) $reader->getKey(),
            'viewer',
        );

        try {
            $projects->documentDownload($workspace->getKey(), $documentId, $reader);
            $this->fail('A viewer assigned to a different branch must not download this project document.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('project_accounting_documents', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'id' => $documentId,
                'project_id' => $projectId,
            ]);
        }
    }

    public function test_inactive_organization_manager_source_branch_revokes_project_access_to_other_branches(): void
    {
        [$owner, $tenant, $workspace] = $this->business('لغو دسترسی مدیر سازمان با غیرفعال شدن شعبه مبدأ');
        $branchService = app(CreateBranch::class);
        $sourceBranch = $branchService->execute($workspace, $owner, [
            'name' => 'شعبه مبدأ مدیر پروژه',
            'is_main' => false,
            'status' => 'active',
        ]);
        $targetBranch = $branchService->execute($workspace, $owner, [
            'name' => 'شعبه مقصد مدیر پروژه',
            'is_main' => false,
            'status' => 'active',
        ]);

        $manager = User::factory()->create();
        $roleKey = 'project-org-manager-source-status-test';
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $roleKey,
            'name' => 'مدیر سازمانی پروژه',
            'permissions' => json_encode(
                ['projects.view', 'projects.manage'],
                JSON_THROW_ON_ERROR,
            ),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => $roleKey,
            'status' => 'active',
        ]);
        app(ManageBranchMembers::class)->add(
            $sourceBranch,
            $owner,
            (int) $manager->getKey(),
            'organization_manager',
        );

        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $projects = app(ProjectAccountingService::class);
        $projectId = $projects->createProject($workspace->getKey(), $owner, [
            'title' => 'پروژه شعبه مقصد',
            'branch_id' => $targetBranch->getKey(),
            'budget_amount' => '0.0000',
            'currency' => $currency,
            'idempotency_key' => 'project-org-source-status-001',
        ]);

        $beforeDeactivation = $projects->dashboard($workspace->getKey(), $projectId, $manager);
        $this->assertTrue($beforeDeactivation['canManage']);
        $visibleBeforeDeactivation = $projects->pageData($workspace->getKey(), $manager);
        $this->assertContains(
            $projectId,
            $visibleBeforeDeactivation['projects']->getCollection()->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
        );

        // An organization-wide role is anchored to the active branch membership
        // that granted it. Deactivating that source revokes access to peer branches.
        $sourceBranch->update(['status' => 'inactive']);

        $visibleAfterDeactivation = $projects->pageData($workspace->getKey(), $manager);
        $this->assertNotContains(
            $projectId,
            $visibleAfterDeactivation['projects']->getCollection()->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
        );

        try {
            $projects->dashboard($workspace->getKey(), $projectId, $manager);
            $this->fail('An organization manager must lose access to peer branches when their source branch is inactive.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('project_accounting_projects', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'id' => $projectId,
                'branch_id' => $targetBranch->getKey(),
            ]);
        }
    }

    public function test_project_workflow_isolation_rejects_another_tenants_workspace(): void
    {
        [$ownerA, $tenantA] = $this->business('فضای کاری پروژه اول');
        [, , $workspaceB] = $this->business('فضای کاری پروژه دوم');
        app(CurrentTenant::class)->set($tenantA);

        $this->expectException(NotFoundHttpException::class);
        app(ProjectAccountingService::class)->pageData($workspaceB->getKey(), $ownerA);
    }

    public function test_member_without_project_management_permission_cannot_create_project(): void
    {
        [$owner, $tenant, $workspace] = $this->business('کنترل مجوز ایجاد پروژه');
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));

        try {
            app(ProjectAccountingService::class)->createProject($workspace->getKey(), $member, [
                'title' => 'پروژه بدون مجوز مدیریت',
                'budget_amount' => '0.0000',
                'currency' => $currency,
                'idempotency_key' => 'project-management-permission-denied',
            ]);
            $this->fail('A member without projects.manage must not create a project.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('project_accounting_projects', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'title' => 'پروژه بدون مجوز مدیریت',
            ]);
        }
    }

    public function test_project_contract_and_valuation_dates_reject_impossible_calendar_values(): void
    {
        [$owner, $tenant, $workspace] = $this->business('اعتبارسنجی تاریخ‌های پروژه');
        $operations = app(SharedOperationsService::class);
        $projects = app(ProjectAccountingService::class);
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $clientId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'کارفرمای تاریخ',
            'type' => 'customer',
        ]);

        try {
            $projects->createProject($workspace->getKey(), $owner, [
                'title' => 'پروژه با تاریخ نامعتبر',
                'client_party_id' => $clientId,
                'budget_amount' => '100.0000',
                'currency' => $currency,
                'starts_on' => '2026-02-30',
                'ends_on' => '2026-03-01',
                'idempotency_key' => 'date-invalid-project-0001',
            ]);
            $this->fail('Impossible project calendar dates must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('starts_on', $exception->errors());
        }

        $projectId = $projects->createProject($workspace->getKey(), $owner, [
            'title' => 'پروژه برای آزمون تاریخ',
            'client_party_id' => $clientId,
            'budget_amount' => '100.0000',
            'currency' => $currency,
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'idempotency_key' => 'date-valid-project-0001',
        ]);
        $contractId = $projects->createContract($workspace->getKey(), $projectId, $owner, [
            'contract_number' => 'DATE-STRICT-CONTRACT-01',
            'contract_type' => 'main',
            'counterparty_party_id' => $clientId,
            'idempotency_key' => 'date-valid-contract-0001',
        ]);

        try {
            $projects->createContractRevision($workspace->getKey(), $contractId, $owner, [
                'contract_amount' => '1000.0000',
                'currency' => $currency,
                'starts_on' => '2026-02-30',
                'ends_on' => '2026-12-31',
                'idempotency_key' => 'date-invalid-revision-0001',
            ]);
            $this->fail('Impossible contract revision dates must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('starts_on', $exception->errors());
        }

        try {
            $projects->createContractRevision($workspace->getKey(), $contractId, $owner, [
                'contract_amount' => '1000.0000',
                'currency' => $currency,
                'milestones' => [[
                    'title' => 'مرحله دارای تاریخ نامعتبر',
                    'amount' => '100.0000',
                    'planned_on' => '2026-02-30',
                ]],
                'idempotency_key' => 'date-invalid-milestone-0001',
            ]);
            $this->fail('Impossible milestone dates must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('milestones.0.planned_on', $exception->errors());
        }

        $revisionId = $projects->createContractRevision($workspace->getKey(), $contractId, $owner, [
            'contract_amount' => '1000.0000',
            'currency' => $currency,
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'idempotency_key' => 'date-valid-revision-0001',
        ]);
        $projects->approveContractRevision($workspace->getKey(), $revisionId, $owner);

        try {
            $projects->createValuation($workspace->getKey(), $projectId, $contractId, $owner, [
                'contract_revision_id' => $revisionId,
                'period_start' => '2026-02-30',
                'period_end' => '2026-03-31',
                'idempotency_key' => 'date-invalid-valuation-0001',
            ]);
            $this->fail('Impossible valuation period dates must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('period_start', $exception->errors());
        }

        try {
            $projects->createValuation($workspace->getKey(), $projectId, $contractId, $owner, [
                'contract_revision_id' => $revisionId,
                'period_start' => '2026-02-01',
                'period_end' => '2026-02-28',
                'due_on' => '2026-02-30',
                'idempotency_key' => 'date-invalid-valuation-due-0001',
            ]);
            $this->fail('Impossible valuation due dates must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('due_on', $exception->errors());
        }
        try {
            $projects->submitProgressReport($workspace->getKey(), $projectId, $owner, [
                'period_start' => '2026-02-30',
                'period_end' => '2026-03-31',
                'summary' => 'گزارش با تاریخ نامعتبر',
                'items' => [],
                'idempotency_key' => 'date-invalid-progress-0001',
            ]);
            $this->fail('Impossible progress report dates must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('period_start', $exception->errors());
        }

        try {
            $projects->periodReport($workspace->getKey(), $owner, '2026-02-30', '2026-03-31');
            $this->fail('Impossible period report dates must be rejected by the service.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('starts_on', $exception->errors());
        }

        try {
            $projects->createStage($workspace->getKey(), $projectId, $owner, [
                'title' => 'مرحله با تاریخ نامعتبر',
                'weight_percent' => '100',
                'budget_amount' => '0.0000',
                'planned_start_on' => '2026-02-30',
                'planned_finish_on' => '2026-03-31',
                'idempotency_key' => 'date-invalid-stage-0001',
            ]);
            $this->fail('Impossible WBS stage dates must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('planned_start_on', $exception->errors());
        }

        try {
            $projects->createDailyLog($workspace->getKey(), $projectId, $owner, [
                'log_date' => '2026-02-30',
                'work_description' => 'گزارش روزانه با تاریخ نامعتبر',
                'idempotency_key' => 'date-invalid-daily-log-0001',
            ]);
            $this->fail('Impossible daily log dates must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('log_date', $exception->errors());
        }

    }
}
