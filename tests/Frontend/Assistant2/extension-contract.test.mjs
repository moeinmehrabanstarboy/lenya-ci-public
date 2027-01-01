import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const root = process.cwd();
const read = (path) => readFileSync(resolve(root, path), 'utf8');
const compact = (path) => read(path).replace(/\s+/g, ' ');

void test('manufacturing and projects pages are present and linked from the workspace card by permission', () => {
    const pages = [
        'resources/js/pages/workspaces/manufacturing/index.tsx',
        'resources/js/pages/workspaces/manufacturing/order.tsx',
        'resources/js/pages/workspaces/projects/index.tsx',
        'resources/js/pages/workspaces/projects/show.tsx',
        'resources/js/pages/workspaces/projects/report.tsx',
    ];

    for (const page of pages) {
        assert.ok(existsSync(resolve(root, page)), 'Missing page: ' + page);
    }

    const card = compact(
        'resources/js/components/workspaces/core/WorkspaceCard.tsx',
    );
    assert.match(card, /workspace\.canReadManufacturing/);
    assert.match(card, /workspace\.canReadProjects/);
    assert.match(
        card,
        /\/workspaces\/[' ]\s*\+\s*workspace\.id\s*\+\s*'\/manufacturing'/,
    );
    assert.match(
        card,
        /\/workspaces\/[' ]\s*\+\s*workspace\.id\s*\+\s*'\/projects'/,
    );

    const middleware = compact('app/Http/Middleware/HandleInertiaRequests.php');
    assert.match(middleware, /canReadManufacturing/);
    assert.match(middleware, /canWriteManufacturing/);
    assert.match(middleware, /canReadProjects/);
    assert.match(middleware, /canWriteProjects/);
});

void test('manufacturing page creates versioned BOMs and exposes only same-unit alternatives', () => {
    const page = compact(
        'resources/js/pages/workspaces/manufacturing/index.tsx',
    );
    const service = compact(
        'app/Services/Manufacturing/ManufacturingService.php',
    );
    const controller = compact(
        'app/Http/Controllers/Manufacturing/ManufacturingController.php',
    );

    assert.match(page, /output_quantity/);
    assert.match(page, /yield_percent/);
    assert.match(page, /allowed_scrap_percent/);
    assert.match(page, /valid_from/);
    assert.match(page, /valid_until/);
    assert.match(page, /bomAlternatives/);
    assert.match(page, /selectableBomItems/);
    assert.match(page, /visitBom/);
    assert.match(page, /product\.unit_id\s*===\s*item\.unit_id/);
    assert.match(page, /alternatives:\s*\{\}/);
    assert.match(page, /\/boms/);
    assert.match(
        page,
        /\/bom-items\/[' ]\s*\+\s*bomItemId\s*\+\s*'\/alternatives'/,
    );
    assert.match(service, /quantity_factor/);
    assert.match(service, /selectedAlternativeId/);
    assert.match(service, /alternativeFactor/);
    assert.match(service, /expandableBomItemIds/);
    assert.match(service, /eligibleBomItemIds/);
    assert.match(service, /assertBomHasNoCycle/);
    assert.match(controller, /'alternatives'\s*=>\s*\['nullable', 'array'/);
    assert.match(
        controller,
        /'alternatives\.\*'\s*=>\s*\['required', 'integer'/,
    );
});

void test('BOM routing operations are editable, scoped, and finance rates are permission-gated', () => {
    const page = compact(
        'resources/js/pages/workspaces/manufacturing/index.tsx',
    );
    const service = compact(
        'app/Services/Manufacturing/ManufacturingService.php',
    );
    const controller = compact(
        'app/Http/Controllers/Manufacturing/ManufacturingController.php',
    );
    const routes = compact('routes/manufacturing.php');
    const featureTests = compact(
        'tests/Feature/Manufacturing/ManufacturingWorkflowTest.php',
    );

    assert.match(page, /submitBomOperation/);
    assert.match(page, /bomOperations/);
    assert.match(page, /name="name"/);
    assert.match(page, /standard_minutes/);
    assert.match(page, /canManageFinance/);
    assert.match(page, /labor_rate/);
    assert.match(page, /overhead_rate/);
    assert.match(service, /work_center_name/);
    assert.match(service, /canViewFinance/);
    assert.match(
        service,
        /whereIn\('operations\.work_center_id', \$centerIds\)/,
    );
    assert.match(service, /operation->standard_minutes/);
    assert.match(page, /typeof value === 'string'/);
    assert.match(service, /finance\.manage/);
    assert.match(controller, /addBomOperation/);
    assert.match(routes, /boms\/\{bom\}\/operations/);
    assert.match(
        featureTests,
        /test_bom_order_reservation_consumption_and_output_use_shared_inventory/,
    );
    assert.match(featureTests, /mfg-bom-operation-test-0001/);
    assert.match(featureTests, /70\.0000/);
    assert.match(
        service,
        /\$overlappingTime\s*=\s*DB::table\('manufacturing_operation_time_logs'\)/,
    );
    assert.match(
        service,
        /->where\('started_at',\s*'<',\s*\$endedAt->format\('Y-m-d H:i:s'\)\)/,
    );
    assert.match(
        service,
        /->orWhere\('ended_at',\s*'>',\s*\$startedAt->format\('Y-m-d H:i:s'\)\)/,
    );
    assert.match(service, /workspace_members.*lockForUpdate/);
    assert.match(
        featureTests,
        /One operator must not have overlapping time logs across separate production orders/,
    );
    assert.match(
        featureTests,
        /test_bom_routing_operations_are_branch_scoped_and_finance_rates_are_hidden/,
    );
    assert.match(service, /assigned_branches\.organization_id/);
    assert.match(service, /organization_manager/);
    assert.match(service, /assigned_branch_status === 'active'/);
    assert.match(service, /whereIn\('memberships\.role',\s*\[/);
    assert.match(
        service,
        /whereNotNull\(\$column\)->whereIn\(\$column,\s*\$branchIds\)/,
    );
    assert.match(service, /whereIn\('organization_id', \$organizationIds\)/);
    assert.match(service, /عملیات نوشتن روی منابع مشترک بدون شعبه/);
    assert.match(page, /canManageAllBranches/);
    assert.match(page, /centerForm\.data\.branch_id/);
    assert.match(page, /required=\{\s*!props\.canManageAllBranches\s*\}/);
    assert.match(page, /props\.branches\.map/);
    assert.match(
        featureTests,
        /test_organization_manager_can_manage_active_branches_in_their_organization_only/,
    );
    assert.match(featureTests, /MFG-ORG-GLOBAL-DENIED/);
    assert.match(featureTests, /MFG-ORG-INACTIVE-DENIED/);
    assert.match(featureTests, /MFG-ORG-CENTER-GLOBAL/);
});

void test('production orders use shared inventory transitions and expose finance costs only by permission', () => {
    const page = compact(
        'resources/js/pages/workspaces/manufacturing/order.tsx',
    );
    const service = compact(
        'app/Services/Manufacturing/ManufacturingService.php',
    );
    const concurrencyTests = compact(
        'tests/Feature/Operations/OperationsConcurrencyTest.php',
    );
    const worker = compact('tests/Support/OperationsMutationWorker.php');
    const featureTests = compact(
        'tests/Feature/Manufacturing/ManufacturingWorkflowTest.php',
    );

    for (const action of [
        'reserve',
        'status/start',
        'status/pause',
        'status/resume',
        'status/complete',
        'status/cancel',
        'outputs',
    ]) {
        assert.ok(page.includes(action), 'Missing production action ' + action);
    }
    assert.match(page, /\/materials\/[' ]\s*\+/);
    assert.match(page, /\/operations\/[' ]\s*\+/);
    assert.match(page, /direct-costs/);
    assert.match(page, /props\.canViewFinance/);
    assert.match(page, /props\.directCostTotal/);
    assert.match(service, /reserveManufacturingStock/);
    assert.match(service, /consumeManufacturingStock/);
    assert.match(service, /receiveManufacturingStock/);
    assert.match(service, /releaseManufacturingStock/);
    assert.match(service, /hasRecordedOrderEvent/);
    assert.match(service, /directCostTotal/);
    assert.match(service, /'costs'\s*=>\s*\$costs/);
    assert.match(page, /operators:\s*OperatorOption\[\]/);
    assert.match(page, /props\.operators\.map/);
    assert.match(page, /operator_name: string/);
    assert.match(page, /log\.operator_name/);
    assert.match(service, /operators\.name as operator_name/);
    assert.match(service, /eligibleOperatorsQuery/);
    assert.match(service, /branch_members\.role/);
    assert.match(service, /canUseWorkspaceWideCenters/);
    assert.match(service, /canManageWorkspaceWideResources/);
    assert.match(service, /whereNull\('centers\.branch_id'\)/);
    assert.match(service, /رزرو ظرفیت مرکز مشترک فضای کاری/);
    assert.match(
        featureTests,
        /test_bom_routing_operations_are_branch_scoped_and_finance_rates_are_hidden/,
    );
    assert.match(featureTests, /mfg-branch-global-center-order-denied/);
    assert.match(featureTests, /mfg-branch-global-center-schedule-denied/);
    assert.match(featureTests, /eligibleOperatorIds/);
    assert.match(
        concurrencyTests,
        /test_concurrent_operator_time_logs_across_orders_reject_overlaps/,
    );
    assert.match(worker, /manufacturing-time-log/);
});

void test('project pages support contracts, weighted WBS, progress, documents and shared-ledger valuations', () => {
    const page = compact('resources/js/pages/workspaces/projects/show.tsx');
    const list = compact('resources/js/pages/workspaces/projects/index.tsx');
    const service = compact(
        'app/Services/Projects/ProjectAccountingService.php',
    );
    const projectFeatureTests = compact(
        'tests/Feature/Projects/ProjectAccountingWorkflowTest.php',
    );

    for (const route of [
        '/contracts',
        '/stages',
        '/progress',
        '/daily-logs',
        '/transactions',
        '/ledger-entries/',
        '/valuations',
        '/settlements',
        '/documents',
    ]) {
        assert.ok(page.includes(route), 'Missing project route ' + route);
    }
    assert.match(page, /approve-weights/);
    assert.match(page, /wbsRevisions/);
    assert.match(page, /wbsStages/);
    assert.match(page, /wbsStageChanges/);
    assert.match(page, /تاریخچه تغییرات مراحل/);
    assert.match(page, /submitWbsRevision/);
    assert.match(page, /submitStageEdit/);
    assert.match(page, /نسخه پیش‌نویس/);
    assert.match(page, /weighted_physical_progress/);
    assert.match(page, /weighted_financial_progress/);
    assert.match(page, /progressTrend/);
    assert.match(page, /روند پیشرفت تأییدشده/);
    assert.match(page, /planned_physical_progress/);
    assert.match(page, /physical_schedule_variance/);
    assert.match(page, /انحراف/);
    assert.match(service, /plannedPhysicalProgressForDate/);
    assert.match(service, /physical_schedule_variance/);
    assert.match(service, /orderByDesc\('period_end'\)/);
    assert.match(service, /->reverse\(\)/);
    assert.match(service, /'progressTrend'\s*=>\s*\$progressTrend/);
    assert.match(page, /contract_revision_id/);
    assert.match(page, /contract_milestone_id/);
    assert.match(page, /remaining_to_invoice/);
    assert.match(page, /invoiced_amount/);
    assert.match(page, /paid_amount/);
    assert.match(page, /advance_recovery/);
    assert.match(page, /retention_amount/);
    assert.match(page, /correction_of_id/);
    assert.match(page, /has_active_correction/);
    assert.match(page, /این صورت‌وضعیت اصلاح شده است/);
    assert.match(service, /has_active_correction/);
    assert.match(
        service,
        /canBeSettled\s*=\s*!\s*\$valuation->has_active_correction/,
    );
    assert.match(
        service,
        /in_array\(\$valuation->status,\s*\['approved', 'partially_paid'\]/,
    );
    assert.match(service, /remaining_payable_amount\s*=\s*\$canBeSettled/);
    assert.match(
        service,
        /'cancelled_correction_of_id'\s*=>\s*\$originalCorrectionId/,
    );
    assert.match(service, /'correction_of_id'\s*=>\s*null/);
    assert.match(projectFeatureTests, /\$projects->cancelValuationDraft/);
    assert.match(
        projectFeatureTests,
        /restoredOriginalView->remaining_payable_amount/,
    );
    assert.match(
        projectFeatureTests,
        /project-milestone-recon-correction-after-cancel/,
    );
    assert.match(page, /ledgerEntries/);
    assert.match(list, /\/reports\/period/);
    assert.match(service, /contract_milestone_id/);
    assert.match(service, /remaining_to_invoice/);
    assert.match(service, /whereNotExists/);
    assert.match(service, /percentOf\(/);
    const milestoneMigration = compact(
        'database/migrations/2026_12_04_160000_link_project_valuation_items_to_contract_milestones.php',
    );
    assert.match(milestoneMigration, /proj_valuation_items_milestone_fk/);
    assert.match(milestoneMigration, /project_accounting_contract_milestones/);
    assert.match(service, /Decimal::compare\(\$totalWeight, '100\.0000'\)/);
    assert.match(service, /PostFinancialJournalEntry|journals->execute/);
    assert.match(service, /ReverseFinancialTransaction|reversals->execute/);
    assert.doesNotMatch(service, /CREATE TABLE.*project_.*ledger/i);
    const wbsRevisionMigration = compact(
        'database/migrations/2026_12_04_190000_create_project_accounting_wbs_revisions.php',
    );
    const wbsChangeMigration = compact(
        'database/migrations/2026_12_04_200000_create_project_accounting_wbs_stage_changes.php',
    );
    const wbsScopeMigration = compact(
        'database/migrations/2026_12_04_210000_enforce_wbs_revision_consistency.php',
    );
    const wbsStageChangeScopeMigration = compact(
        'database/migrations/2026_12_05_140000_enforce_wbs_stage_change_revision_scope.php',
    );
    const controller = compact(
        'app/Http/Controllers/Projects/ProjectAccountingController.php',
    );
    const routes = compact('routes/projects.php');
    const projectWorkflowFeatureTests = compact(
        'tests/Feature/Projects/ProjectAccountingWorkflowTest.php',
    );
    assert.match(service, /createWbsRevision/);
    assert.match(service, /based_on_revision_id/);
    assert.match(service, /updateStage/);
    assert.match(service, /project_accounting_wbs_stage_changes/);
    assert.match(
        service,
        /unset\(\$change->previous_values\['budget_amount'\]/,
    );
    assert.match(
        service,
        /unset\([^;]*\$change->new_values\['budget_amount'\]/,
    );
    assert.match(service, /physical_schedule_variance/);
    assert.match(controller, /createWbsRevision/);
    assert.match(controller, /updateStage/);
    assert.match(routes, /wbs-revisions/);
    assert.match(routes, /stages\/\{stage\}/);
    assert.match(wbsRevisionMigration, /proj_stages_wbs_revision_fk/);
    assert.match(wbsRevisionMigration, /proj_progress_reports_wbs_revision_fk/);
    assert.match(wbsRevisionMigration, /proj_stages_code_revision_unique/);
    assert.match(wbsChangeMigration, /previous_values/);
    assert.match(wbsChangeMigration, /new_values/);
    assert.match(wbsScopeMigration, /proj_stages_revision_parent_fk/);
    assert.match(wbsScopeMigration, /proj_progress_items_report_revision_fk/);
    assert.match(wbsScopeMigration, /proj_progress_items_stage_revision_fk/);
    assert.match(
        wbsStageChangeScopeMigration,
        /proj_wbs_changes_stage_revision_fk/,
    );
    assert.match(wbsStageChangeScopeMigration, /wbs_revision_id.*stage_id/s);
    assert.match(service, /'project_id' => \$projectId/);
    assert.match(service, /'wbs_revision_id' => \$wbsRevision->id/);
    assert.match(
        projectWorkflowFeatureTests,
        /test_project_contract_and_weighted_progress_workflow_uses_approved_leaf_weights/,
    );
    assert.match(projectWorkflowFeatureTests, /project-wbs-revision-test-01/);
    assert.match(projectWorkflowFeatureTests, /project-wbs-stage-edit-001/);
    assert.match(
        projectWorkflowFeatureTests,
        /project-wbs-cross-revision-change/,
    );
    assert.match(projectWorkflowFeatureTests, /project-progress-historical-01/);
});

void test('contract guarantees enforce revision caps and expose issue, expiry and release controls', () => {
    const page = compact('resources/js/pages/workspaces/projects/show.tsx');
    const service = compact(
        'app/Services/Projects/ProjectAccountingService.php',
    );
    const audit = compact('app/Services/Audit/RecordAuditEvent.php');
    const controller = compact(
        'app/Http/Controllers/Projects/ProjectAccountingController.php',
    );
    const routes = compact('routes/projects.php');
    const migration = compact(
        'database/migrations/2026_12_04_170000_create_project_accounting_contract_guarantees.php',
    );
    const documentMigration = compact(
        'database/migrations/2026_12_04_180000_link_guarantees_project_documents.php',
    );
    const guaranteeScopeMigration = compact(
        'database/migrations/2026_12_05_130000_enforce_contract_guarantee_revision_milestone_scope.php',
    );
    const guaranteeAudit = compact('app/Services/Audit/RecordAuditEvent.php');
    const featureTests = compact(
        'tests/Feature/Projects/ProjectAccountingWorkflowTest.php',
    );

    assert.match(page, /contractGuarantees/);
    assert.match(page, /contract_milestone_id/);
    assert.match(page, /contract_milestone_title/);
    assert.ok(page.includes('مرحله مرتبط (اختیاری)'));
    assert.match(service, /'contract_milestone_id' => \$milestoneId/);
    assert.match(service, /milestones\.contract_revision_id/);
    assert.match(
        controller,
        /'contract_milestone_id' => \['nullable', 'integer', 'min:1'\]/,
    );
    assert.match(
        guaranteeScopeMigration,
        /proj_guarantees_contract_revision_fk/,
    );
    assert.match(guaranteeScopeMigration, /proj_guarantees_milestone_fk/);
    assert.match(guaranteeAudit, /projects[.]contract[.]guarantee[.]issued/);
    assert.match(guaranteeAudit, /contract_milestone_id/);
    assert.match(page, /previousRevision/);
    assert.match(page, /مقایسه با نسخه قبلی/);
    assert.match(page, /previousRevision\.guarantee_amount/);
    assert.match(page, /submitGuarantee/);
    assert.match(page, /releaseGuarantee/);
    assert.match(service, /issueContractGuarantee/);
    assert.match(service, /releaseContractGuarantee/);
    assert.match(audit, /projects\.contract\.guarantee\.issued/);
    assert.match(audit, /projects\.contract\.guarantee\.released/);
    assert.match(audit, /project_accounting_contract_guarantee/);
    assert.match(service, /revision->guarantee_amount/);
    assert.match(service, /whereDate\('expires_on'/);
    assert.match(controller, /issueContractGuarantee/);
    assert.match(controller, /releaseContractGuarantee/);
    assert.match(routes, /contracts\/\{contract\}\/guarantees/);
    assert.match(routes, /guarantees\/\{guarantee\}\/release/);
    assert.match(migration, /proj_guarantees_idem_unique/);
    assert.match(migration, /project_accounting_contract_revisions/);
    assert.match(documentMigration, /proj_guarantees_document_fk/);
    assert.match(documentMigration, /project_accounting_documents/);
    assert.match(
        guaranteeScopeMigration,
        /proj_guarantees_contract_revision_fk/,
    );
    assert.match(guaranteeScopeMigration, /proj_guarantees_milestone_fk/);
    assert.match(
        audit,
        /'projects\.contract\.guarantee\.issued' => \['contract_id', 'contract_revision_id', 'contract_milestone_id'/,
    );
    assert.match(service, /'document_id' => \$documentId/);
    assert.match(service, /'contract_milestone_id' => \$milestoneId/);
    assert.match(service, /document_name/);
    assert.match(
        service,
        /if\s*\(\s*\$documentId\s*!==\s*null\s*&&\s*\(\s*\$verifiedDocumentProjectId\s*===\s*null\s*\|\|\s*\$verifiedDocumentProjectId\s*!==\s*\(int\)\s*\$contract->project_id\s*\)\s*\)/,
    );
    assert.match(page, /مدرک پشتیبان \(اختیاری\)/);
    assert.match(page, /guarantee\.document_id/);
    assert.match(
        featureTests,
        /test_contract_guarantee_issue_is_capped_idempotent_and_releasable/,
    );
});

void test('manufacturing orders automatically orchestrate tenant-scoped semi-finished child orders', () => {
    const service = compact(
        'app/Services/Manufacturing/ManufacturingService.php',
    );
    const migration = compact(
        'database/migrations/2026_12_04_180000_add_manufacturing_parent_child_orders.php',
    );
    const page = compact(
        'resources/js/pages/workspaces/manufacturing/order.tsx',
    );
    const feature = compact(
        'tests/Feature/Manufacturing/ManufacturingWorkflowTest.php',
    );

    assert.match(service, /'supply_mode' => \$requirement\['supply_mode'\]/);
    assert.match(service, /createProductionOrder\(\$workspaceId, \$actor/);
    assert.match(service, /child_production_order_id/);
    assert.match(service, /assertManufacturedChildrenCompleted/);
    assert.match(service, /parent_production_order_id/);
    assert.match(migration, /mfg_orders_parent_fk/);
    assert.match(migration, /mfg_order_material_child_fk/);
    assert.match(migration, /getDriverName\(\) === 'sqlite'/);
    assert.match(page, /child_order_number/);
    assert.match(page, /ساخت داخل/);
    assert.match(feature, /parent_production_order_id/);
    assert.match(feature, /multi-parent-reserve-before-child/);
    assert.match(service, /cancelUnstartedManufacturedChildren/);
    assert.match(service, /childAlternatives/);
    assert.match(service, /array_intersect_key/);
    assert.match(service, /لغو سفارش فرزند باید از طریق سفارش والد/);
    assert.match(service, /لغو سفارش والد مجاز نیست/);
    assert.match(feature, /multi-cancel-parent-request-01/);
    assert.match(feature, /multi-active-parent-cancel-denied/);
    assert.match(
        feature,
        /test_manufactured_child_orders_receive_parent_nested_alternative_selections/,
    );
    assert.match(feature, /child-alt-reserve-materials-01/);
    assert.match(feature, /child-alt-substitute-stock-01/);
});

void test('manufacturing order conversion cost variance is finance-gated and excludes inventory valuation', () => {
    const service = compact(
        'app/Services/Manufacturing/ManufacturingService.php',
    );
    const page = compact(
        'resources/js/pages/workspaces/manufacturing/order.tsx',
    );
    const catalogPage = compact(
        'resources/js/pages/workspaces/manufacturing/index.tsx',
    );
    const feature = compact(
        'tests/Feature/Manufacturing/ManufacturingWorkflowTest.php',
    );

    assert.match(service, /plannedLaborCost/);
    assert.match(service, /plannedOverheadCost/);
    assert.match(service, /plannedConversionCost/);
    assert.match(service, /actualConversionCost/);
    assert.match(service, /conversionCostVariance/);
    assert.match(
        service,
        /Decimal::multiply\(\s*\(string\) \(\$operation->labor_rate/,
    );
    assert.match(
        service,
        /Decimal::multiply\(\s*\(string\) \(\$operation->overhead_rate/,
    );
    assert.match(
        service,
        /'conversionCostVariance'\s*=>\s*\$canViewFinance\s*\?/,
    );
    assert.match(page, /plannedConversionCost:\s*string\s*\|\s*null/);
    assert.match(page, /conversionCostVariance:\s*string\s*\|\s*null/);
    assert.match(page, /انحراف هزینه تبدیل/);
    assert.match(catalogPage, /نرخ دستمزد \/ دقیقه/);
    assert.match(catalogPage, /نرخ سربار \/ دقیقه/);
    assert.match(catalogPage, /ارز سازمان/);
    assert.match(page, /WIP/);
    assert.match(feature, /mfg-variance-labor-0001/);
    assert.match(feature, /mfg-variance-overhead-001/);
    assert.match(
        feature,
        /\$this->assertSame\('52\.5000', \$costDetails\['plannedConversionCost'\]\)/,
    );
    assert.match(
        feature,
        /\$this->assertSame\('12\.5000', \$costDetails\['conversionCostVariance'\]\)/,
    );
});

void test('finance values are redacted in backend payloads for roles without finance.view', () => {
    const projectService = compact(
        'app/Services/Projects/ProjectAccountingService.php',
    );
    const manufacturingService = compact(
        'app/Services/Manufacturing/ManufacturingService.php',
    );
    const projectsPage = compact(
        'resources/js/pages/workspaces/projects/show.tsx',
    );
    const orderPage = compact(
        'resources/js/pages/workspaces/manufacturing/order.tsx',
    );

    assert.match(
        projectService,
        /if\s*\(!\s*\$canViewFinance\)\s*\{\s*\$visibleProject->budget_amount\s*=\s*null/,
    );
    assert.match(projectService, /NULL as budget_amount/);
    assert.match(projectService, /NULL as weighted_financial_progress/);
    assert.match(projectService, /'financial'\s*=>\s*\$canViewFinance\s*\?/);
    assert.match(
        manufacturingService,
        /'directCostTotal'\s*=>\s*\$canViewFinance\s*\?/,
    );
    assert.match(manufacturingService, /'costs'\s*=>\s*\$costs/);
    assert.match(projectsPage, /budget_amount:\s*string\s*\|\s*null/);
    assert.match(projectsPage, /budget_amount:\s*string\s*\|\s*null/);
    assert.match(orderPage, /directCostTotal:\s*string\s*\|\s*null/);
    assert.match(orderPage, /plannedLaborCost:\s*string\s*\|\s*null/);
    assert.match(orderPage, /plannedOverheadCost:\s*string\s*\|\s*null/);
    assert.match(orderPage, /actualConversionCost:\s*string\s*\|\s*null/);
    assert.match(orderPage, /conversionCostVariance:\s*string\s*\|\s*null/);
});

void test('manufacturing and project Feature tests cover tenant isolation, material alternatives and valuation settlement', () => {
    const manufacturing = compact(
        'tests/Feature/Manufacturing/ManufacturingWorkflowTest.php',
    );
    const projects = compact(
        'tests/Feature/Projects/ProjectAccountingWorkflowTest.php',
    );
    const sharedOperations = compact(
        'app/Services/Operations/SharedOperationsService.php',
    );

    assert.match(
        manufacturing,
        /test_manufacturing_isolation_rejects_another_tenants_workspace/,
    );
    assert.match(
        manufacturing,
        /test_member_without_manufacturing_permission_cannot_create_work_center/,
    );
    assert.match(
        manufacturing,
        /test_multilevel_manufacturing_can_produce_semi_finished_stock_before_final_order/,
    );
    assert.match(manufacturing, /mfg-bom-alternative-001/);
    assert.match(
        manufacturing,
        /A manager whose organization source branch is inactive must not reserve stock/,
    );
    assert.match(sharedOperations, /reserveManufacturingStock/);
    assert.match(sharedOperations, /where\('branches\.status', 'active'\)/);
    assert.match(
        projects,
        /test_project_workflow_isolation_rejects_another_tenants_workspace/,
    );
    assert.match(
        projects,
        /test_member_without_project_management_permission_cannot_create_project/,
    );
    assert.match(
        projects,
        /test_project_valuation_posts_to_shared_ledger_and_supports_retry_safe_partial_settlement/,
    );
});

void test('intraday manufacturing scheduling honours weekly/date shifts and active time reservations', () => {
    const service = compact(
        'app/Services/Manufacturing/ManufacturingService.php',
    );
    const controller = compact(
        'app/Http/Controllers/Manufacturing/ManufacturingController.php',
    );
    const calendar = compact(
        'resources/js/pages/workspaces/manufacturing/index.tsx',
    );
    const order = compact(
        'resources/js/pages/workspaces/manufacturing/order.tsx',
    );
    const weeklyMigration = compact(
        'database/migrations/2026_12_05_210000_add_manufacturing_shift_windows_and_timed_allocations.php',
    );
    const segmentsMigration = compact(
        'database/migrations/2026_12_05_220000_allow_multiple_daily_operation_shift_allocations.php',
    );
    const feature = compact(
        'tests/Feature/Manufacturing/ManufacturingWorkflowTest.php',
    );

    assert.match(service, /normalizeShiftWindows/);
    assert.match(service, /assertShiftWindowsPreserveAllocations/);
    assert.match(service, /allocation_start_at/);
    assert.match(service, /allocation_end_at/);
    assert.match(service, /reservedIntervals/);
    assert.match(service, /legacyBlockedDates/);
    assert.match(controller, /days\.\*\.shift_windows/);
    assert.match(controller, /start_time/);
    assert.match(calendar, /shift_windows/);
    assert.match(calendar, /ساعات اختصاصی برای این تاریخ/);
    assert.match(calendar, /workCenterDateOverrides\.find/);
    assert.match(order, /start_time:\s*'08:00'/);
    assert.match(order, /allocation_start_at/);
    assert.match(order, /allocation_end_at/);
    assert.match(weeklyMigration, /allocation_start_at/);
    assert.match(weeklyMigration, /shift_windows/);
    assert.match(segmentsMigration, /mfg_capacity_alloc_operation_time_unique/);
    assert.match(segmentsMigration, /COUNT\(\*\) > 1/);
    assert.match(
        feature,
        /test_intraday_scheduler_splits_operations_across_shifts_without_overlapping_reservations/,
    );
    assert.match(feature, /Overlapping shift windows must be rejected/);
    assert.match(
        feature,
        /date-specific shift change must not invalidate an active allocation/,
    );
});

void test('project advance recovery carries unused allowance across approved contract revisions', () => {
    const service = compact(
        'app/Services/Projects/ProjectAccountingService.php',
    );
    const feature = compact(
        'tests/Feature/Projects/ProjectAccountingWorkflowTest.php',
    );

    assert.match(service, /Outstanding advance allowance carries forward/);
    assert.match(service, /advanceRevisionIds/);
    assert.match(service, /remainingAdvanceCap/);
    assert.match(service, /whereIn\('status', \['approved', 'superseded'\]\)/);
    assert.match(
        service,
        /whereIn\('valuations\.contract_revision_id', \$advanceRevisionIds\)/,
    );
    assert.match(service, /corrections\.correction_of_id/);
    assert.match(service, /alreadyValued/);
    assert.match(service, /alreadyRetained/);
    assert.match(service, /revisedRetentionCap/);
    assert.match(service, /contractCap/);
    assert.match(service, /idempotency_key', '<>', \$key/);
    assert.match(
        feature,
        /test_unused_advance_allowance_carries_forward_to_the_next_approved_contract_revision/,
    );
    assert.match(feature, /advance_recovery' => '120\.0000'/);
    assert.match(
        feature,
        /cumulative carried-forward advance cap must reject recovery beyond its remaining balance/,
    );
});

void test('project visibility and private downloads use the supported branch staff roles', () => {
    const service = compact(
        'app/Services/Projects/ProjectAccountingService.php',
    );
    const roles = [
        'branch_manager',
        'supervisor',
        'employee',
        'viewer',
        'operator',
    ];

    for (const role of roles) {
        assert.ok(
            service.includes("'" + role + "'"),
            'Missing branch read role ' + role,
        );
    }

    assert.match(
        service,
        /\$branchRoles = \$write\s*\?\s*\['branch_manager'\]/,
    );
    assert.match(service, /whereIn\('memberships\.role', \$branchRoles\)/);
    assert.match(service, /projects\.view/);
    const feature = compact(
        'tests/Feature/Projects/ProjectAccountingWorkflowTest.php',
    );
    assert.match(
        feature,
        /test_private_project_document_download_is_limited_to_the_assigned_branch/,
    );
});

void test('private project document uploads expose progress and downloads verify stored content integrity', () => {
    const page = compact('resources/js/pages/workspaces/projects/show.tsx');
    const service = compact(
        'app/Services/Projects/ProjectAccountingService.php',
    );
    const controller = compact(
        'app/Http/Controllers/Projects/ProjectAccountingController.php',
    );
    const audit = compact('app/Services/Audit/RecordAuditEvent.php');
    const feature = compact(
        'tests/Feature/Projects/ProjectAccountingWorkflowTest.php',
    );

    assert.match(page, /documentForm\.progress/);
    assert.match(page, /documentForm\.errors\.file/);
    assert.match(page, /documentForm\.errors\.progress_report_id/);
    assert.match(service, /hash_file\('sha256'/);
    assert.match(service, /readStream/);
    assert.match(service, /hash_update\(/);
    assert.match(service, /hash_equals/);
    assert.match(service, /sizeMatches/);
    assert.match(service, /verified_stream/);
    assert.match(service, /projects\.document\.integrity_failed/);
    assert.match(controller, /documentDownload/);
    assert.match(controller, /streamDownload/);
    assert.match(controller, /fpassthru/);
    assert.match(
        audit,
        /'projects\.document\.integrity_failed' => 'project_accounting_document'/,
    );
    assert.match(
        audit,
        /'projects\.document\.integrity_failed' => \['reason', 'role'\]/,
    );
    assert.match(
        feature,
        /test_private_project_document_download_rejects_modified_file_and_records_integrity_event/,
    );
});

void test('AI form field errors are accessible and translated', () => {
    const formService = compact('app/Ai/Forms/FormDraftService.php');
    const validationFa = compact('lang/fa/validation.php');
    const aiClient = compact('resources/js/lib/ai/client.ts');
    const aiTypes = compact('resources/js/lib/ai/types.ts');
    const formCard = compact('resources/js/components/ai/form-draft-card.tsx');

    assert.match(formService, /localizedValidationMessage/);
    assert.match(formService, /__\('validation\.ai\.'\s*\.\s*\$key/);
    assert.match(validationFa, /فیلد «:attribute» باید با قالب مجاز وارد شود/);
    for (const language of ['fa', 'en', 'zh', 'fr', 'ru']) {
        assert.match(
            compact('lang/' + language + '/validation.php'),
            /['"]format['"]\s*=>/,
            language + ' must provide the AI format validation message.',
        );
    }
    assert.match(aiClient, /readonly fieldErrors: Record<string, string>/);
    assert.match(aiClient, /item\.field/);
    assert.match(aiTypes, /field\?: string/);
    assert.match(formCard, /setValidationErrors/);
    assert.match(formCard, /aria-invalid=\{Boolean\(fieldError\)\}/);
    assert.match(formCard, /aria-describedby=\{/);
});

void test('RAG citations show safe source filenames', () => {
    const retrieval = compact('app/Ai/Knowledge/KnowledgeRetrievalService.php');
    const normalizer = compact('resources/js/hooks/ai/use-ai-chat.ts');
    const types = compact('resources/js/lib/ai/types.ts');
    const message = compact('resources/js/components/ai/assistant-message.tsx');

    assert.match(
        retrieval,
        /'source_filename'\s*=>\s*\$source->original_filename/,
    );
    assert.match(
        normalizer,
        /sourceFilename:\s*asString\(value\.source_filename/,
    );
    assert.match(types, /sourceFilename\?: string \| null/);
    assert.match(message, /فایل:\s*\{citation\.sourceFilename\}/);
});

void test('AI validation error maps ignore inherited keys', () => {
    const client = compact('resources/js/lib/ai/client.ts');
    const card = compact('resources/js/components/ai/form-draft-card.tsx');

    assert.match(client, /Object\.create\(null\)/);
    assert.match(client, /Object\.hasOwn\(fieldErrors, item\.field\)/);
    assert.match(card, /Object\.keys\(reason\.fieldErrors\)/);
});

void test('AI history search is scoped and responsive', () => {
    const controller = compact(
        'app/Http/Controllers/Ai/Core/AiConversationController.php',
    );
    const client = compact('resources/js/lib/ai/client.ts');
    const hook = compact('resources/js/hooks/ai/use-ai-chat.ts');
    const chat = compact('resources/js/components/ai/assistant-chat.tsx');
    const feature = compact('tests/Feature/Ai/CoreChatApiTest.php');

    assert.match(
        controller,
        /'search' => \['sometimes', 'nullable', 'string', 'max:100'\]/,
    );
    assert.match(controller, /queryFor\(\$request->user\(\)\)/);
    assert.match(controller, /where\('title', 'like'/);
    assert.match(client, /encodeURIComponent\(query\)/);
    assert.match(hook, /conversationLoadSequenceRef/);
    assert.match(hook, /searchConversations/);
    assert.match(hook, /conversationLoadSequenceRef.current \+= 1/);
    assert.match(chat, /aria-label="جست‌وجوی عنوان گفتگوها"/);
    assert.match(chat, /variant === 'page' \? 'xl:hidden' : ''/);
    assert.match(chat, /historyOpen \?/);
    assert.match(
        feature,
        /test_conversation_search_is_limited_to_the_authenticated_users_visible_history/,
    );
    assert.match(
        feature,
        /test_conversation_search_rejects_terms_longer_than_one_hundred_characters/,
    );
});
