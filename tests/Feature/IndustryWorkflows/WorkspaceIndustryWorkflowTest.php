<?php

namespace Tests\Feature\IndustryWorkflows;

use App\Http\Controllers\Workspaces\WorkspaceIndustryWorkflowController;
use App\Models\Branch;
use App\Models\IndustryWorkflowEvent;
use App\Models\IndustryWorkflowItem;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\IndustryPacks\InstallWorkspaceIndustryPack;
use App\Services\IndustryWorkflows\WorkspaceIndustryWorkflowService;
use App\Services\Integrations\SmsService;
use App\Services\Integrations\WebhookService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Services\Workspaces\ManageWorkspaceRoles;
use App\Support\IndustryWorkflows\IndustryWorkflowCatalog;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceProfileCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\TestCase;

final class WorkspaceIndustryWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_disabled_account_cannot_access_industry_workflow_service_directly(): void
    {
        [$owner, , $workspace, $branch] = $this->industryWorkspace('commercial.auto_service');
        DB::table('users')->where('id', $owner->getKey())->update(['disabled_at' => now()]);
        $this->assertNull($owner->disabled_at, 'The fixture intentionally retains a stale Industry Workflow User instance.');

        $this->expectException(AuthorizationException::class);

        app(WorkspaceIndustryWorkflowService::class)->create(
            $workspace,
            $branch,
            $owner,
            $this->autoServiceCaseData('industry-workflow.disabled-account.0001'),
        );
    }

    public function test_owner_can_open_auto_service_workflow_create_case_and_replay_transition_safely(): void
    {

        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.auto_service');
        $service = app(WorkspaceIndustryWorkflowService::class);

        $entryRoute = app('router')->getRoutes()->getByName('workspaces.industry-workflows.entry');
        $this->assertNotNull($entryRoute);
        $this->assertSame('workspaces/{workspace}/industry-workflows', $entryRoute->uri());
        $this->assertContains('workspace.module:industry_workflows', $entryRoute->getAction('middleware') ?? []);

        $this->assertSame(
            (int) $branch->getKey(),
            $service->workspaceEntryBranchId((int) $workspace->getKey(), $owner),
        );

        $definition = $service->definition($workspace, $branch, $owner);
        $this->assertSame('auto_service', $definition['key']);
        $this->assertCount(3, $definition['record_types']);

        $pageData = $service->pageData($workspace, $branch, $owner);
        $this->assertSame('auto_service', $pageData['definition']['key']);
        $this->assertTrue($pageData['canManage']);
        $this->assertCount(3, $pageData['definition']['recordTypes']);

        $data = $this->autoServiceCaseData('industry-workflow.create.auto-service.0001');
        $item = $service->create($workspace, $branch, $owner, $data);

        $this->assertSame('auto_service', $item->domain_key);
        $this->assertSame('service_order', $item->record_type);
        $this->assertSame('received', $item->status);
        $this->assertSame(1, (int) $item->revision);
        $this->assertDatabaseCount('industry_workflow_events', 1);

        $replayed = $service->create($workspace, $branch, $owner, $data);

        $this->assertSame((int) $item->getKey(), (int) $replayed->getKey());
        $this->assertDatabaseCount('industry_workflow_items', 1);
        $this->assertDatabaseCount('industry_workflow_events', 1);

        $transitionKey = 'industry-workflow.transition.auto-service.0001';

        $transitioned = $service->transition(
            $workspace,
            $branch,
            $item,
            $owner,
            'inspection',
            1,
            $transitionKey,
            'بازدید اولیه ثبت شد',
        );

        $this->assertSame('inspection', $transitioned->status);
        $this->assertSame(2, (int) $transitioned->revision);

        $replayedTransition = $service->transition(
            $workspace,
            $branch,
            $transitioned,
            $owner,
            'inspection',
            1,
            $transitionKey,
            'بازدید اولیه ثبت شد',
        );

        $this->assertSame('inspection', $replayedTransition->status);
        $this->assertDatabaseCount('industry_workflow_events', 2);

        try {
            $service->transition(
                $workspace,
                $branch,
                $transitioned,
                $owner,
                'cancelled',
                1,
                $transitionKey,
                'payload متفاوت',
            );
            $this->fail('An idempotency key must not be reused for a different workflow transition.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        try {
            $service->transition(
                $workspace,
                $branch,
                $transitioned,
                $owner,
                'delivered',
                2,
                'industry-workflow.transition.auto-service.invalid.0001',
            );
            $this->fail('A workflow must reject transitions that are not in its server-owned state graph.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $this->assertDatabaseCount('industry_workflow_events', 2);

        $secondItemData = $data;
        $secondItemData['idempotency_key'] = 'industry-workflow.create.auto-service.0002';
        $secondItem = $service->create($workspace, $branch, $owner, $secondItemData);
        $this->assertSame('received', $secondItem->status);

        try {
            $service->transition(
                $workspace,
                $branch,
                $secondItem,
                $owner,
                'inspection',
                1,
                $transitionKey,
                'بازدید اولیه ثبت شد',
            );
            $this->fail('A transition idempotency key must be bound to the exact workflow item.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $this->assertSame('received', $secondItem->fresh()->status);
        $this->assertDatabaseCount('industry_workflow_events', 3);

        $event = IndustryWorkflowEvent::query()->firstOrFail();

        try {
            $event->update(['to_status' => 'cancelled']);
            $this->fail('Workflow history records must reject model updates.');
        } catch (LogicException) {
            $this->assertDatabaseHas('industry_workflow_events', [
                'id' => $event->getKey(),
                'to_status' => 'received',
            ]);
        }

        try {
            $event->delete();
            $this->fail('Workflow history records must reject model deletion.');
        } catch (LogicException) {
            $this->assertDatabaseCount('industry_workflow_events', 3);
        }
    }

    public function test_specialist_record_details_support_revisioned_updates_and_http_route_contract(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.auto_service');
        app(CurrentTenant::class)->set($tenant);
        $service = app(WorkspaceIndustryWorkflowService::class);
        $item = $service->create(
            $workspace,
            $branch,
            $owner,
            $this->autoServiceCaseData('industry-workflow.update.auto-service.create.0001'),
        );
        $inspected = $service->transition(
            $workspace,
            $branch,
            $item,
            $owner,
            'inspection',
            1,
            'industry-workflow.update.auto-service.inspection.0001',
        );

        try {
            $service->transition(
                $workspace,
                $branch,
                $inspected,
                $owner,
                'estimate_pending',
                2,
                'industry-workflow.update.auto-service.estimate-before-data.0001',
            );
            $this->fail('An estimate cannot be requested before inspection and estimate references are recorded.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $updatePayload = [
            'revision' => 2,
            'idempotency_key' => 'industry-workflow.update.auto-service.details.0001',
            'details' => [
                'inspection_summary' => 'بازبینی اولیه انجام شد',
                'estimate_reference' => 'ESTIMATE-AUTO-001',
            ],
        ];

        $updateRoute = app('router')->getRoutes()->getByName('workspaces.industry-workflows.items.update-details');
        $this->assertNotNull($updateRoute);
        $this->assertSame('PATCH', $updateRoute->methods()[0]);
        $this->assertSame(
            'workspaces/{workspace}/branches/{branch}/industry-workflows/items/{item}/details',
            $updateRoute->uri(),
        );
        $this->assertSame(
            'App\Http\Controllers\Workspaces\WorkspaceIndustryWorkflowController@updateDetails',
            $updateRoute->getAction('uses'),
        );

        $updated = $service->updateDetails(
            $workspace,
            $branch,
            $item,
            $owner,
            $updatePayload['details'],
            $updatePayload['revision'],
            $updatePayload['idempotency_key'],
        );
        $this->assertSame(3, (int) $updated->revision);
        $this->assertSame('بازبینی اولیه انجام شد', $updated->details['inspection_summary']);
        $this->assertSame('ESTIMATE-AUTO-001', $updated->details['estimate_reference']);
        $this->assertDatabaseCount('industry_workflow_events', 3);

        $replayedUpdatePayload = $updatePayload;
        $replayedUpdatePayload['details'] = array_reverse($updatePayload['details'], true);
        $replayed = $service->updateDetails(
            $workspace,
            $branch,
            $item,
            $owner,
            $replayedUpdatePayload['details'],
            $replayedUpdatePayload['revision'],
            $replayedUpdatePayload['idempotency_key'],
        );
        $this->assertSame((int) $updated->getKey(), (int) $replayed->getKey());

        app(CurrentTenant::class)->set($tenant);

        $this->assertSame(3, (int) $item->fresh()->revision);
        $this->assertDatabaseCount('industry_workflow_events', 3);

        try {
            $differentPayload = $updatePayload;
            $differentPayload['details']['inspection_summary'] = 'محتوای متفاوت';
            $service->updateDetails(
                $workspace,
                $branch,
                $item,
                $owner,
                $differentPayload['details'],
                2,
                $differentPayload['idempotency_key'],
            );
            $this->fail('A detail-update idempotency key cannot be reused for a different payload.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        try {
            $service->updateDetails(
                $workspace,
                $branch,
                $item,
                $owner,
                ['inspection_summary' => 'تغییر با نسخه قدیمی'],
                2,
                'industry-workflow.update.auto-service.stale.0001',
            );
            $this->fail('A detail update must reject a stale revision.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('revision', $exception->errors());
        }

        $estimatePending = $service->transition(
            $workspace,
            $branch,
            $updated,
            $owner,
            'estimate_pending',
            3,
            'industry-workflow.update.auto-service.estimate-after-data.0001',
        );
        $this->assertSame('estimate_pending', $estimatePending->status);
        $this->assertSame(4, (int) $estimatePending->revision);

        $approvedDetails = $service->updateDetails(
            $workspace,
            $branch,
            $item,
            $owner,
            ['customer_approval_reference' => 'CUSTOMER-APPROVAL-001'],
            4,
            'industry-workflow.update.auto-service.approval.0001',
        );
        $approved = $service->transition(
            $workspace,
            $branch,
            $approvedDetails,
            $owner,
            'approved',
            5,
            'industry-workflow.update.auto-service.approved.0001',
        );
        $this->assertSame('approved', $approved->status);

        $technicianDetails = $service->updateDetails(
            $workspace,
            $branch,
            $item,
            $owner,
            ['technician' => 'تکنسین مسئول'],
            6,
            'industry-workflow.update.auto-service.technician.0001',
        );
        $inService = $service->transition(
            $workspace,
            $branch,
            $technicianDetails,
            $owner,
            'in_service',
            7,
            'industry-workflow.update.auto-service.in-service.0001',
        );
        $this->assertSame('in_service', $inService->status);

        $laborDetails = $service->updateDetails(
            $workspace,
            $branch,
            $item,
            $owner,
            ['labor_summary' => 'خدمات تأییدشده اجرا شد'],
            8,
            'industry-workflow.update.auto-service.labor.0001',
        );
        $qualityCheck = $service->transition(
            $workspace,
            $branch,
            $laborDetails,
            $owner,
            'quality_check',
            9,
            'industry-workflow.update.auto-service.quality-check.0001',
        );
        try {
            $service->transition(
                $workspace,
                $branch,
                $qualityCheck,
                $owner,
                'ready',
                10,
                'industry-workflow.update.auto-service.ready-without-qc.0001',
            );
            $this->fail('A vehicle cannot be marked ready without a final quality-check reference.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $qualityEvidence = $service->updateDetails(
            $workspace,
            $branch,
            $item,
            $owner,
            ['quality_check_reference' => 'AUTO-QC-001'],
            10,
            'industry-workflow.update.auto-service.quality-evidence.0001',
        );
        $ready = $service->transition(
            $workspace,
            $branch,
            $qualityEvidence,
            $owner,
            'ready',
            11,
            'industry-workflow.update.auto-service.ready.0001',
        );

        try {
            $service->transition(
                $workspace,
                $branch,
                $ready,
                $owner,
                'delivered',
                12,
                'industry-workflow.update.auto-service.delivered-without-proof.0001',
            );
            $this->fail('Vehicle delivery requires a delivery reference and date.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $deliveryEvidence = $service->updateDetails(
            $workspace,
            $branch,
            $item,
            $owner,
            [
                'delivery_reference' => 'VEHICLE-HANDOVER-001',
                'delivered_on' => '2027-01-20',
            ],
            12,
            'industry-workflow.update.auto-service.delivery-evidence.0001',
        );
        $delivered = $service->transition(
            $workspace,
            $branch,
            $deliveryEvidence,
            $owner,
            'delivered',
            13,
            'industry-workflow.update.auto-service.delivered.0001',
        );

        $this->assertSame('delivered', $delivered->status);
        $this->assertSame(14, (int) $delivered->revision);
        $this->assertDatabaseCount('industry_workflow_events', 14);

        try {
            $service->updateDetails(
                $workspace,
                $branch,
                $item,
                $owner,
                ['parts_summary' => 'تغییر پس از تحویل'],
                14,
                'industry-workflow.update.auto-service.after-delivery.0001',
            );
            $this->fail('A delivered vehicle order is terminal and must not accept detail changes.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $secondItem = $service->create(
            $workspace,
            $branch,
            $owner,
            $this->autoServiceCaseData('industry-workflow.update.auto-service.second-item.0001'),
        );

        try {
            $service->updateDetails(
                $workspace,
                $branch,
                $secondItem,
                $owner,
                $updatePayload['details'],
                1,
                $updatePayload['idempotency_key'],
            );
            $this->fail('A detail-update idempotency key cannot be reused for a different workflow item.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $this->assertSame(1, (int) $secondItem->fresh()->revision);
        $this->assertDatabaseCount('industry_workflow_items', 2);
        $this->assertDatabaseCount('industry_workflow_events', 15);
    }

    public function test_workflow_events_are_immutable_and_append_only(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.auto_service');

        $item = app(WorkspaceIndustryWorkflowService::class)->create(
            $workspace,
            $branch,
            $owner,
            $this->autoServiceCaseData('industry-workflow.immutable-events.0001'),
        );
        $event = IndustryWorkflowEvent::query()->where('item_id', $item->getKey())->firstOrFail();

        try {
            $event->forceFill(['to_status' => 'cancelled'])->save();
            $this->fail('Workflow audit events must reject Eloquent updates.');
        } catch (LogicException $exception) {
            $this->assertSame('Industry workflow events are immutable.', $exception->getMessage());
        }

        $event = IndustryWorkflowEvent::query()->where('item_id', $item->getKey())->firstOrFail();

        try {
            $event->delete();
            $this->fail('Workflow audit events must reject Eloquent deletion.');
        } catch (LogicException $exception) {
            $this->assertSame('Industry workflow events cannot be deleted.', $exception->getMessage());
        }

        $this->assertDatabaseCount('industry_workflow_events', 1);
        $this->assertDatabaseHas('industry_workflow_events', [
            'id' => $event->getKey(),
            'item_id' => $item->getKey(),
            'event_type' => 'created',
            'to_status' => 'received',
            'revision' => 1,
        ]);
    }

    public function test_database_rejects_direct_update_and_delete_of_workflow_events(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.auto_service');

        $item = app(WorkspaceIndustryWorkflowService::class)->create(
            $workspace,
            $branch,
            $owner,
            $this->autoServiceCaseData('industry-workflow.database-immutable.0001'),
        );
        $eventId = (int) DB::table('industry_workflow_events')
            ->where('item_id', $item->getKey())
            ->value('id');

        try {
            DB::table('industry_workflow_events')
                ->where('id', $eventId)
                ->update(['to_status' => 'cancelled']);
            $this->fail('The database must reject direct workflow-event updates.');
        } catch (QueryException) {
            $this->assertDatabaseHas('industry_workflow_events', [
                'id' => $eventId,
                'to_status' => 'received',
            ]);
        }

        try {
            DB::table('industry_workflow_events')
                ->where('id', $eventId)
                ->delete();
            $this->fail('The database must reject direct workflow-event deletion.');
        } catch (QueryException) {
            $this->assertDatabaseCount('industry_workflow_events', 1);
        }
    }

    public function test_specialist_workflow_is_available_for_every_profile_with_a_workflow_domain(): void
    {
        $profiles = array_filter(
            WorkspaceProfileCatalog::selectableProfiles(),
            static fn (array $profile): bool => isset($profile['workflow_domain']),
        );

        $this->assertGreaterThanOrEqual(15, count($profiles));

        foreach ($profiles as $profile) {
            $definition = IndustryWorkflowCatalog::forProfile($profile);
            $this->assertSame($profile['workflow_domain'], $definition['key']);
            $this->assertNotEmpty($definition['record_types']);
        }
    }

    public function test_specialist_workflow_read_model_localizes_select_values(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('industrial.recycling');

        app(WorkspaceIndustryWorkflowService::class)->create(
            $workspace,
            $branch,
            $owner,
            [
                'record_type' => 'material_lot',
                'title' => 'محموله کاغذ آزمایشی',
                'idempotency_key' => 'industry-workflow.recycling-localized-selects.0001',
                'details' => [
                    'material_group' => 'paper',
                    'net_weight' => 250,
                    'weight_unit' => 'kg',
                    'quality_grade' => 'A',
                ],
            ],
        );

        $readModel = app(WorkspaceIndustryWorkflowService::class)->pageData($workspace, $branch, $owner);
        $details = collect($readModel['items'][0]['details'])->keyBy('key');

        $this->assertSame('کاغذ', $details['material_group']['value']);
        $this->assertSame('کیلوگرم', $details['weight_unit']['value']);
        $this->assertSame('درجه A', $details['quality_grade']['value']);
        $this->assertDatabaseHas('industry_workflow_items', [
            'domain_key' => 'recycling',
            'record_type' => 'material_lot',
        ]);
    }

    public function test_every_selectable_specialty_profile_can_create_a_domain_record(): void
    {
        $profiles = WorkspaceProfileCatalog::selectableProfiles();
        $service = app(WorkspaceIndustryWorkflowService::class);
        $created = 0;

        foreach ($profiles as $profileId => $profile) {
            if (! isset($profile['workflow_domain'])) {
                continue;
            }

            [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace($profileId);
            $definition = IndustryWorkflowCatalog::forProfile($profile);
            $recordType = (string) array_key_first($definition['record_types']);
            $record = $definition['record_types'][$recordType];
            $payload = [
                'record_type' => $recordType,
                'idempotency_key' => 'industry-workflow.profile-coverage.'.str_pad((string) $created, 6, '0', STR_PAD_LEFT),
                'details' => $this->requiredIndustryWorkflowDetails($record),
            ];

            if ($definition['key'] !== 'medical_practice') {
                $payload['title'] = 'پرونده آزمون '.$profileId;
            }

            $item = $service->create($workspace, $branch, $owner, $payload);

            $this->assertSame($definition['key'], $item->domain_key, $profileId);
            $this->assertSame($recordType, $item->record_type, $profileId);
            $this->assertSame($record['initial_status'], $item->status, $profileId);
            $this->assertSame((int) $tenant->getKey(), (int) $item->tenant_id, $profileId);
            $this->assertSame((int) $workspace->getKey(), (int) $item->workspace_id, $profileId);
            $this->assertSame((int) $branch->getKey(), (int) $item->branch_id, $profileId);

            $created++;
        }

        $expectedWorkflowProfiles = count(array_filter($profiles, static fn (array $profile): bool => isset($profile['workflow_domain'])));
        $this->assertSame(65, $expectedWorkflowProfiles, 'Every new specialist Workspace profile must be workflow-bound.');
        $this->assertSame($expectedWorkflowProfiles, $created, 'Every selectable workflow-bound Workspace profile must have a successful create path.');
        $this->assertDatabaseCount('industry_workflow_items', $created);
        $this->assertDatabaseCount('industry_workflow_events', $created);
    }

    public function test_confectionery_claims_delivery_stops_salon_packages_and_car_wash_memberships_create_records(): void
    {
        $service = app(WorkspaceIndustryWorkflowService::class);
        $cases = [
            [
                'commercial.confectionery',
                'food_batch',
                'industry-workflow.confectionery-batch.0001',
                [
                    'product_reference' => 'STORE-PRODUCT-CAKE-01',
                    'recipe_reference' => 'RECIPE-REF-01',
                    'batch_reference' => 'BATCH-CAKE-2027-01',
                    'planned_quantity' => 80,
                    'actual_quantity' => 76,
                    'waste_quantity' => 4,
                    'unit' => 'piece',
                    'production_date' => '2027-01-15',
                    'best_before' => '2027-01-17',
                    'quality_check_reference' => 'QC-CAKE-01',
                ],
            ],
            [
                'commercial.insurance_agency',
                'claim_case',
                'industry-workflow.insurance-claim.0001',
                [
                    'claim_reference' => 'CLAIM-REF-001',
                    'policy_reference' => 'POLICY-REF-001',
                    'reported_on' => '2027-01-15',
                    'claim_category' => 'property',
                    'insurer_case_reference' => 'INSURER-CASE-001',
                    'documentation_reference' => 'DOC-REF-001',
                    'insurer_decision_reference' => 'INSURER-DECISION-REF-001',
                ],
            ],
            [
                'commercial.distribution',
                'delivery_stop',
                'industry-workflow.distribution-stop.0001',
                [
                    'run_reference' => 'resolved-after-run-create',
                    'stop_sequence' => 1,
                    'customer_reference' => 'CUSTOMER-REF-001',
                    'order_reference' => 'ORDER-REF-001',
                    'quantity_delivered' => 8,
                    'proof_of_delivery_reference' => 'POD-REF-001',
                ],
            ],
            [
                'commercial.hair_salon',
                'service_package',
                'industry-workflow.salon-package.0001',
                [
                    'package_name' => 'بسته نمونه خدمات',
                    'included_sessions' => 6,
                    'valid_from' => '2027-01-01',
                    'valid_until' => '2027-06-30',
                    'membership_reference' => 'SALON-MEMBER-001',
                ],
            ],
            [
                'commercial.car_wash',
                'wash_membership',
                'industry-workflow.car-wash-card.0001',
                [
                    'card_reference' => 'WASH-CARD-001',
                    'vehicle_reference' => 'VEHICLE-REF-001',
                    'plan_name' => 'بسته شست‌وشوی دوره‌ای',
                    'visits_included' => 12,
                    'valid_until' => '2027-12-31',
                ],
            ],
            [
                'commercial.computer_mobile',
                'assembly_job',
                'industry-workflow.device-assembly.0001',
                [
                    'device_reference' => 'STORE-DEVICE-REF-001',
                    'target_model' => 'مدل نمونه دستگاه',
                    'component_references' => "COMPONENT-01\nCOMPONENT-02\nCOMPONENT-03",
                    'assembly_reference' => 'ASSEMBLY-WORK-REF-001',
                    'technician_reference' => 'TECHNICIAN-REF-001',
                    'quality_check_reference' => 'QC-REF-DEVICE-001',
                    'warranty_reference' => 'WARRANTY-REF-DEVICE-001',
                ],
            ],
        ];

        $expectedRecords = 0;
        $expectedEvents = 0;

        foreach ($cases as [$profileId, $recordType, $key, $details]) {
            [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace($profileId);
            $profile = WorkspaceProfileCatalog::find($profileId);
            $definition = IndustryWorkflowCatalog::forProfile($profile);

            if ($profileId === 'commercial.insurance_agency' && $recordType === 'claim_case') {
                $policy = $service->create($workspace, $branch, $owner, [
                    'record_type' => 'policy_record',
                    'title' => 'بیمه‌نامه مرجع آزمون',
                    'idempotency_key' => 'industry-workflow.insurance-policy-parent.0001',
                    'details' => [
                        'insurer_name' => 'بیمه‌گر نمونه',
                        'policy_type' => 'مسئولیت',
                        'policy_reference' => 'POLICY-REF-001',
                        'effective_date' => '2027-01-01',
                        'expires_on' => '2027-12-31',
                    ],
                ]);
                $expectedRecords++;
                $expectedEvents++;

                $quotedPolicy = $service->transition(
                    $workspace,
                    $branch,
                    $policy,
                    $owner,
                    'quoted',
                    1,
                    'industry-workflow.insurance-policy-parent.quoted.0001',
                );
                $issuedPolicy = $service->transition(
                    $workspace,
                    $branch,
                    $quotedPolicy,
                    $owner,
                    'issued',
                    2,
                    'industry-workflow.insurance-policy-parent.issued.0001',
                );
                $activePolicy = $service->transition(
                    $workspace,
                    $branch,
                    $issuedPolicy,
                    $owner,
                    'active',
                    3,
                    'industry-workflow.insurance-policy-parent.active.0001',
                );
                $this->assertSame('active', $activePolicy->status);
                $expectedEvents += 3;
            }

            if ($profileId === 'commercial.distribution' && $recordType === 'delivery_stop') {
                $this->createDistributionSalesOrder($tenant, $workspace, $branch, $owner, 'ORDER-REF-001');
                $run = $service->create($workspace, $branch, $owner, [
                    'record_type' => 'delivery_run',
                    'title' => 'سری ارسال مرجع آزمون',
                    'idempotency_key' => 'industry-workflow.distribution-run-parent.0001',
                    'details' => [
                        'route_name' => 'مسیر شمال',
                        'driver_name' => 'راننده نمونه',
                        'dispatch_date' => '2027-01-15',
                        'stop_count' => 1,
                    ],
                ]);
                $details['run_reference'] = $run->reference;
                $expectedRecords++;
                $expectedEvents++;
            }

            $item = $service->create($workspace, $branch, $owner, [
                'record_type' => $recordType,
                'title' => 'پرونده تخصصی '.$profileId,
                'idempotency_key' => $key,
                'details' => $details,
            ]);
            $expectedRecords++;
            $expectedEvents++;

            $this->assertSame($definition['key'], $item->domain_key, $profileId);
            $this->assertSame($recordType, $item->record_type, $profileId);
            $this->assertSame($definition['record_types'][$recordType]['initial_status'], $item->status, $profileId);
            $this->assertSame((int) $tenant->getKey(), (int) $item->tenant_id);
            $this->assertSame((int) $workspace->getKey(), (int) $item->workspace_id);
            $this->assertSame((int) $branch->getKey(), (int) $item->branch_id);
        }

        $this->assertDatabaseCount('industry_workflow_items', $expectedRecords);
        $this->assertDatabaseCount('industry_workflow_events', $expectedEvents);
    }

    public function test_scheduled_workflows_prevent_resource_conflicts_and_allow_back_to_back_slots(): void
    {
        $cases = [
            [
                'commercial.sports_facility',
                'facility_booking',
                [
                    'facility_name' => 'زمین شماره یک',
                    'instructor_name' => 'مربی الف',
                    'service_category' => 'کلاس گروهی',
                    'scheduled_at' => '2027-01-15 10:00:00',
                    'duration_minutes' => 60,
                ],
                [
                    'facility_name' => 'زمین شماره یک',
                    'instructor_name' => 'مربی ب',
                    'service_category' => 'کلاس گروهی',
                    'scheduled_at' => '2027-01-15 10:30:00',
                    'duration_minutes' => 30,
                ],
                '2027-01-15 11:00:00',
            ],
            [
                'commercial.sports_facility',
                'facility_booking',
                [
                    'facility_name' => 'زمین شماره دو',
                    'instructor_name' => 'Coach-A',
                    'service_category' => 'تمرین گروهی',
                    'scheduled_at' => '2027-01-15 12:00:00',
                    'duration_minutes' => 60,
                ],
                [
                    'facility_name' => 'زمین شماره سه',
                    'instructor_name' => 'coach-a',
                    'service_category' => 'تمرین خصوصی',
                    'scheduled_at' => '2027-01-15 12:30:00',
                    'duration_minutes' => 30,
                ],
                '2027-01-15 13:00:00',
            ],
            [
                'commercial.medical_practice',
                'appointment',
                [
                    'patient_reference' => 'e2b2f6d2-8d49-43d9-ae80-4d4fdbe2d631',
                    'practitioner' => 'ارائه‌دهنده الف',
                    'appointment_type' => 'مشاوره',
                    'scheduled_at' => '2027-01-15 10:00:00',
                    'duration_minutes' => 20,
                ],
                [
                    'patient_reference' => '4c4a4b18-49b3-4f2d-9e8d-4c48fa11cb4b',
                    'practitioner' => 'ارائه‌دهنده الف',
                    'appointment_type' => 'پیگیری',
                    'scheduled_at' => '2027-01-15 10:10:00',
                    'duration_minutes' => 10,
                ],
                '2027-01-15 10:20:00',
            ],
            [
                'commercial.beauty_clinic',
                'appointment',
                [
                    'service_name' => 'خدمت نمونه',
                    'specialist_name' => 'کارشناس الف',
                    'room_name' => 'اتاق شماره یک',
                    'scheduled_at' => '2027-01-15 10:00:00',
                    'duration_minutes' => 45,
                ],
                [
                    'service_name' => 'خدمت دیگر',
                    'specialist_name' => 'کارشناس الف',
                    'room_name' => 'اتاق شماره دو',
                    'scheduled_at' => '2027-01-15 10:30:00',
                    'duration_minutes' => 15,
                ],
                '2027-01-15 10:45:00',
            ],
            [
                'commercial.hair_salon',
                'appointment',
                [
                    'service_name' => 'اصلاح',
                    'staff_name' => 'کارمند الف',
                    'staff_schedule_reference' => 'STAFF-SCHEDULE-A',
                    'scheduled_at' => '2027-01-15 10:00:00',
                    'duration_minutes' => 45,
                ],
                [
                    'service_name' => 'رنگ مو',
                    'staff_name' => 'کارمند الف',
                    'staff_schedule_reference' => 'STAFF-SCHEDULE-A',
                    'scheduled_at' => '2027-01-15 10:30:00',
                    'duration_minutes' => 15,
                ],
                '2027-01-15 10:45:00',
            ],
            [
                'commercial.auto_service',
                'service_order',
                [
                    'vehicle_plate' => 'HH-AA-1001',
                    'vehicle_model' => 'خودروی نمونه یک',
                    'service_summary' => 'سرویس دوره‌ای',
                    'service_bay_name' => 'باکس یک',
                    'technician' => 'تکنسین الف',
                    'scheduled_at' => '2027-01-15 10:00:00',
                    'duration_minutes' => 120,
                ],
                [
                    'vehicle_plate' => 'HH-AA-1002',
                    'vehicle_model' => 'خودروی نمونه دو',
                    'service_summary' => 'بازرسی ترمز',
                    'service_bay_name' => 'باکس یک',
                    'technician' => 'تکنسین ب',
                    'scheduled_at' => '2027-01-15 11:00:00',
                    'duration_minutes' => 30,
                ],
                '2027-01-15 12:00:00',
            ],
            [
                'commercial.auto_service',
                'service_order',
                [
                    'vehicle_plate' => 'HH-AA-2001',
                    'vehicle_model' => 'خودروی نمونه سه',
                    'service_summary' => 'سرویس موتور',
                    'service_bay_name' => 'باکس دو',
                    'technician' => 'تکنسین مشترک',
                    'scheduled_at' => '2027-01-15 13:00:00',
                    'duration_minutes' => 60,
                ],
                [
                    'vehicle_plate' => 'HH-AA-2002',
                    'vehicle_model' => 'خودروی نمونه چهار',
                    'service_summary' => 'بازبینی سیستم تعلیق',
                    'service_bay_name' => 'باکس سه',
                    'technician' => 'تکنسین مشترک',
                    'scheduled_at' => '2027-01-15 13:30:00',
                    'duration_minutes' => 30,
                ],
                '2027-01-15 14:00:00',
            ],
            [
                'commercial.car_wash',
                'service_order',
                [
                    'vehicle_plate' => 'HH-AA-3001',
                    'vehicle_type' => 'سواری',
                    'service_name' => 'شست‌وشوی کامل',
                    'bay_name' => 'جایگاه کارواش یک',
                    'wash_staff_reference' => 'WASH-STAFF-A',
                    'scheduled_at' => '2027-01-15 15:00:00',
                    'duration_minutes' => 60,
                ],
                [
                    'vehicle_plate' => 'HH-AA-3002',
                    'vehicle_type' => 'سواری',
                    'service_name' => 'شست‌وشوی بدنه',
                    'bay_name' => 'جایگاه کارواش یک',
                    'wash_staff_reference' => 'WASH-STAFF-B',
                    'scheduled_at' => '2027-01-15 15:30:00',
                    'duration_minutes' => 30,
                ],
                '2027-01-15 16:00:00',
            ],
            [
                'commercial.car_wash',
                'service_order',
                [
                    'vehicle_plate' => 'HH-AA-3003',
                    'vehicle_type' => 'شاسی‌بلند',
                    'service_name' => 'شست‌وشوی کامل',
                    'bay_name' => 'جایگاه کارواش دو',
                    'wash_staff_reference' => 'WASH-STAFF-C',
                    'scheduled_at' => '2027-01-15 17:00:00',
                    'duration_minutes' => 60,
                ],
                [
                    'vehicle_plate' => 'HH-AA-3004',
                    'vehicle_type' => 'شاسی‌بلند',
                    'service_name' => 'شست‌وشوی بدنه',
                    'bay_name' => 'جایگاه کارواش سه',
                    'wash_staff_reference' => 'WASH-STAFF-C',
                    'scheduled_at' => '2027-01-15 17:30:00',
                    'duration_minutes' => 30,
                ],
                '2027-01-15 18:00:00',
            ],
        ];

        $expectedTotal = 0;
        $expectedEvents = 0;

        foreach ($cases as $index => [$profileId, $recordType, $firstDetails, $overlappingDetails, $backToBackStart]) {
            [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace($profileId);
            $service = app(WorkspaceIndustryWorkflowService::class);
            $first = $service->create($workspace, $branch, $owner, [
                'record_type' => $recordType,
                ...($profileId === 'commercial.medical_practice' ? [] : ['title' => 'رزرو نخست']),
                'idempotency_key' => 'industry-workflow.schedule-first.'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                'details' => $firstDetails,
            ]);

            try {
                $service->create($workspace, $branch, $owner, [
                    'record_type' => $recordType,
                    ...($profileId === 'commercial.medical_practice' ? [] : ['title' => 'رزرو هم‌پوشان']),
                    'idempotency_key' => 'industry-workflow.schedule-overlap.'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                    'details' => $overlappingDetails,
                ]);
                $this->fail('A shared resource must not be reserved during an existing appointment.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('details.scheduled_at', $exception->errors());
            }

            $backToBackDetails = $firstDetails;
            $backToBackDetails['scheduled_at'] = $backToBackStart;
            $backToBack = $service->create($workspace, $branch, $owner, [
                'record_type' => $recordType,
                ...($profileId === 'commercial.medical_practice' ? [] : ['title' => 'رزرو بعدی']),
                'idempotency_key' => 'industry-workflow.schedule-back-to-back.'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                'details' => $backToBackDetails,
            ]);

            $this->assertNotSame((int) $first->getKey(), (int) $backToBack->getKey());

            try {
                $service->updateDetails(
                    $workspace,
                    $branch,
                    $first,
                    $owner,
                    ['scheduled_at' => $firstDetails['scheduled_at']],
                    1,
                    'industry-workflow.schedule-noop.'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                );
                $this->fail('A schedule update with no changed details must not increment the revision.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('details', $exception->errors());
            }

            try {
                $service->updateDetails(
                    $workspace,
                    $branch,
                    $first,
                    $owner,
                    ['scheduled_at' => $overlappingDetails['scheduled_at']],
                    1,
                    'industry-workflow.schedule-reschedule-overlap.'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                );
                $this->fail('Editing an appointment must not create a resource collision.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('details.scheduled_at', $exception->errors());
            }

            $cancelled = $service->transition(
                $workspace,
                $branch,
                $first,
                $owner,
                'cancelled',
                1,
                'industry-workflow.schedule-cancel.'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
            );
            $this->assertSame('cancelled', $cancelled->status);

            $reusedSlotDetails = $firstDetails;
            $reusedSlot = $service->create($workspace, $branch, $owner, [
                'record_type' => $recordType,
                ...($profileId === 'commercial.medical_practice' ? [] : ['title' => 'رزرو جایگزین']),
                'idempotency_key' => 'industry-workflow.schedule-reused-slot.'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                'details' => $reusedSlotDetails,
            ]);
            $this->assertSame($firstDetails['scheduled_at'], $reusedSlot->details['scheduled_at']);

            $expectedTotal += 3;
            $expectedEvents += 4;
            $this->assertDatabaseCount('industry_workflow_items', $expectedTotal);
            $this->assertDatabaseCount('industry_workflow_events', $expectedEvents);
        }
    }

    public function test_auto_service_schedule_creation_and_rescheduling_enforce_branch_scoped_resource_conflicts(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.auto_service');
        app(CurrentTenant::class)->set($tenant);
        $service = app(WorkspaceIndustryWorkflowService::class);

        $showRoute = app('router')->getRoutes()->getByName('workspaces.industry-workflows.show');
        $storeRoute = app('router')->getRoutes()->getByName('workspaces.industry-workflows.items.store');
        $updateRoute = app('router')->getRoutes()->getByName('workspaces.industry-workflows.items.update-details');

        $this->assertNotNull($showRoute);
        $this->assertNotNull($storeRoute);
        $this->assertNotNull($updateRoute);
        $this->assertContains('GET', $showRoute->methods());
        $this->assertContains('POST', $storeRoute->methods());
        $this->assertContains('PATCH', $updateRoute->methods());
        $this->assertSame(
            WorkspaceIndustryWorkflowController::class.'@store',
            $storeRoute->getAction('uses'),
        );
        $this->assertSame(
            WorkspaceIndustryWorkflowController::class.'@updateDetails',
            $updateRoute->getAction('uses'),
        );

        $pageData = $service->pageData($workspace, $branch, $owner);
        $this->assertSame('auto_service', $pageData['definition']['key']);
        $serviceOrderFields = collect($pageData['definition']['recordTypes'][0]['fields'])
            ->pluck('key')
            ->all();
        $this->assertContains('service_bay_name', $serviceOrderFields);
        $this->assertContains('scheduled_at', $serviceOrderFields);
        $this->assertContains('duration_minutes', $serviceOrderFields);

        $firstData = $this->autoServiceCaseData('industry-workflow.auto-schedule.first.0001');
        $firstData['details'] = [
            ...$firstData['details'],
            'service_bay_name' => 'باکس یک',
            'technician' => 'تکنسین الف',
            'scheduled_at' => '2027-01-15 10:00:00',
            'duration_minutes' => 120,
        ];

        $item = $service->create($workspace, $branch, $owner, $firstData);
        $this->assertSame('2027-01-15 10:00:00', $item->scheduled_at?->format('Y-m-d H:i:s'));
        $this->assertSame('باکس یک', $item->details['service_bay_name']);

        $conflictingBay = $this->autoServiceCaseData('industry-workflow.auto-schedule.bay-conflict.0001');
        $conflictingBay['details'] = [
            ...$conflictingBay['details'],
            'service_bay_name' => 'باکس یک',
            'technician' => 'تکنسین ب',
            'scheduled_at' => '2027-01-15 11:00:00',
            'duration_minutes' => 30,
        ];

        try {
            $service->create($workspace, $branch, $owner, $conflictingBay);
            $this->fail('The same service bay cannot be double-booked within the selected branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.scheduled_at', $exception->errors());
        }

        $this->assertDatabaseCount('industry_workflow_items', 1);
        $this->assertDatabaseCount('industry_workflow_events', 1);

        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم خدمات خودرو',
            'code' => 'AUTOSCHHTTP02',
        ]);
        $otherBranchData = $this->autoServiceCaseData('industry-workflow.auto-schedule.other-branch.0001');
        $otherBranchData['details'] = [
            ...$otherBranchData['details'],
            'service_bay_name' => 'باکس یک',
            'technician' => 'تکنسین الف',
            'scheduled_at' => '2027-01-15 10:00:00',
            'duration_minutes' => 120,
        ];
        $otherBranchItem = $service->create($workspace, $otherBranch, $owner, $otherBranchData);

        $this->assertSame('2027-01-15 10:00:00', $otherBranchItem->scheduled_at?->format('Y-m-d H:i:s'));
        $this->assertDatabaseCount('industry_workflow_items', 2);
        $this->assertDatabaseCount('industry_workflow_events', 2);

        $updated = $service->updateDetails(
            $workspace,
            $branch,
            $item,
            $owner,
            ['scheduled_at' => '2027-01-15 13:00:00'],
            1,
            'industry-workflow.auto-schedule.reschedule.0001',
        );

        $this->assertSame('2027-01-15 13:00:00', $updated->scheduled_at?->format('Y-m-d H:i:s'));
        $this->assertSame(2, (int) $updated->revision);

        $conflictingTechnician = $this->autoServiceCaseData('industry-workflow.auto-schedule.technician-conflict.0001');
        $conflictingTechnician['details'] = [
            ...$conflictingTechnician['details'],
            'service_bay_name' => 'باکس دو',
            'technician' => 'تکنسین الف',
            'scheduled_at' => '2027-01-15 13:30:00',
            'duration_minutes' => 30,
        ];

        try {
            $service->create($workspace, $branch, $owner, $conflictingTechnician);
            $this->fail('A technician cannot be double-booked across different service bays.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.scheduled_at', $exception->errors());
        }

        $this->assertDatabaseCount('industry_workflow_items', 2);
        $this->assertDatabaseCount('industry_workflow_events', 3);
    }

    public function test_auto_service_planned_orders_require_a_complete_slot_and_an_assigned_resource(): void
    {
        [$owner, , $workspace, $branch] = $this->industryWorkspace('commercial.auto_service');
        $service = app(WorkspaceIndustryWorkflowService::class);
        $data = $this->autoServiceCaseData('industry-workflow.auto-schedule.required-fields.0001');
        $data['details']['scheduled_at'] = '2027-01-15 10:00:00';

        try {
            $service->create($workspace, $branch, $owner, $data);
            $this->fail('A planned Auto Service order must provide its duration together with its start time.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.scheduled_at', $exception->errors());
            $this->assertArrayHasKey('details.duration_minutes', $exception->errors());
        }

        $data['details']['duration_minutes'] = 60;

        try {
            $service->create($workspace, $branch, $owner, $data);
            $this->fail('A planned Auto Service order must reserve a bay or an assigned technician.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.service_bay_name', $exception->errors());
        }

        $data['details']['technician'] = 'تکنسین برنامه‌ریزی‌شده';
        $planned = $service->create($workspace, $branch, $owner, $data);

        $this->assertSame('received', $planned->status);
        $this->assertSame('2027-01-15 10:00:00', $planned->scheduled_at?->format('Y-m-d H:i:s'));
        $this->assertSame('تکنسین برنامه‌ریزی‌شده', $planned->details['technician']);
    }

    public function test_insurance_claim_requires_a_same_branch_policy_and_an_in_period_report_date(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.insurance_agency');
        $service = app(WorkspaceIndustryWorkflowService::class);
        $claim = [
            'record_type' => 'claim_case',
            'title' => 'پرونده اداری خسارت',
            'idempotency_key' => 'industry-workflow.claim-missing-policy.0001',
            'details' => [
                'claim_reference' => 'CLAIM-TEST-001',
                'policy_reference' => 'POLICY-MISSING',
                'reported_on' => '2027-06-01',
                'claim_category' => 'property',
            ],
        ];

        try {
            $service->create($workspace, $branch, $owner, $claim);
            $this->fail('A claim must reference a policy record in the same branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.policy_reference', $exception->errors());
        }

        $policy = $service->create($workspace, $branch, $owner, [
            'record_type' => 'policy_record',
            'title' => 'بیمه‌نامه مرجع',
            'idempotency_key' => 'industry-workflow.claim-policy.0001',
            'details' => [
                'insurer_name' => 'بیمه‌گر نمونه',
                'policy_type' => 'مسئولیت',
                'policy_reference' => 'POLICY-VALID-001',
                'effective_date' => '2027-01-01',
                'expires_on' => '2027-12-31',
            ],
        ]);

        $inactivePolicyClaim = $claim;
        $inactivePolicyClaim['idempotency_key'] = 'industry-workflow.claim-inactive-policy.0001';
        $inactivePolicyClaim['details']['policy_reference'] = 'POLICY-VALID-001';

        try {
            $service->create($workspace, $branch, $owner, $inactivePolicyClaim);
            $this->fail('A claim cannot be attached to a policy that has not been issued and activated.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.policy_reference', $exception->errors());
        }

        $quotedPolicy = $service->transition(
            $workspace,
            $branch,
            $policy,
            $owner,
            'quoted',
            1,
            'industry-workflow.claim-policy-quoted.0001',
        );
        $issuedPolicy = $service->transition(
            $workspace,
            $branch,
            $quotedPolicy,
            $owner,
            'issued',
            2,
            'industry-workflow.claim-policy-issued.0001',
        );
        $activePolicy = $service->transition(
            $workspace,
            $branch,
            $issuedPolicy,
            $owner,
            'active',
            3,
            'industry-workflow.claim-policy-active.0001',
        );

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'policy_record',
                'title' => 'بیمه‌نامه تکراری',
                'idempotency_key' => 'industry-workflow.claim-policy-duplicate.0001',
                'details' => [
                    'insurer_name' => 'بیمه‌گر نمونه',
                    'policy_type' => 'مسئولیت',
                    'policy_reference' => 'POLICY-VALID-001',
                    'effective_date' => '2027-01-01',
                    'expires_on' => '2027-12-31',
                ],
            ]);
            $this->fail('A policy reference must be unique within its branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.policy_reference', $exception->errors());
        }

        $outOfPeriod = $claim;
        $outOfPeriod['idempotency_key'] = 'industry-workflow.claim-out-of-period.0001';
        $outOfPeriod['details']['policy_reference'] = 'POLICY-VALID-001';
        $outOfPeriod['details']['reported_on'] = '2028-01-01';

        try {
            $service->create($workspace, $branch, $owner, $outOfPeriod);
            $this->fail('A claim report date outside policy validity must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.reported_on', $exception->errors());
        }

        $validClaim = $claim;
        $validClaim['idempotency_key'] = 'industry-workflow.claim-valid.0001';
        $validClaim['details']['policy_reference'] = 'POLICY-VALID-001';
        $validClaim['details']['reported_on'] = '2027-06-01';
        $created = $service->create($workspace, $branch, $owner, $validClaim);

        $this->assertSame('claim_case', $created->record_type);
        $this->assertSame('reported', $created->status);

        $expiredPolicy = $service->transition(
            $workspace,
            $branch,
            $activePolicy,
            $owner,
            'expired',
            4,
            'industry-workflow.claim-policy-expired-after-claim.0001',
        );
        $this->assertSame('expired', $expiredPolicy->status);

        try {
            $service->transition(
                $workspace,
                $branch,
                $created,
                $owner,
                'submitted_to_insurer',
                1,
                'industry-workflow.claim-submit-without-docs.0001',
            );
            $this->fail('A claim cannot be submitted to the insurer without a documentation reference.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $documentedClaim = $service->updateDetails(
            $workspace,
            $branch,
            $created,
            $owner,
            ['documentation_reference' => 'CLAIM-DOCUMENTS-001'],
            1,
            'industry-workflow.claim-documents.0001',
        );
        $submittedClaim = $service->transition(
            $workspace,
            $branch,
            $documentedClaim,
            $owner,
            'submitted_to_insurer',
            2,
            'industry-workflow.claim-submitted.0001',
        );

        try {
            $service->transition(
                $workspace,
                $branch,
                $submittedClaim,
                $owner,
                'under_review',
                3,
                'industry-workflow.claim-review-without-reference.0001',
            );
            $this->fail('The insurer review stage requires the insurer case reference.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $referencedClaim = $service->updateDetails(
            $workspace,
            $branch,
            $created,
            $owner,
            ['insurer_case_reference' => 'INSURER-CASE-VALID-001'],
            3,
            'industry-workflow.claim-insurer-reference.0001',
        );
        $underReviewClaim = $service->transition(
            $workspace,
            $branch,
            $referencedClaim,
            $owner,
            'under_review',
            4,
            'industry-workflow.claim-under-review.0001',
        );

        try {
            $service->transition(
                $workspace,
                $branch,
                $underReviewClaim,
                $owner,
                'decision_recorded',
                5,
                'industry-workflow.claim-decision-without-reference.0001',
            );
            $this->fail('The insurer decision stage requires an official decision reference.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $decisionDetails = $service->updateDetails(
            $workspace,
            $branch,
            $created,
            $owner,
            ['insurer_decision_reference' => 'INSURER-DECISION-VALID-001'],
            5,
            'industry-workflow.claim-decision-reference.0001',
        );
        $decisionRecorded = $service->transition(
            $workspace,
            $branch,
            $decisionDetails,
            $owner,
            'decision_recorded',
            6,
            'industry-workflow.claim-decision-recorded.0001',
        );
        $closedClaim = $service->transition(
            $workspace,
            $branch,
            $decisionRecorded,
            $owner,
            'closed',
            7,
            'industry-workflow.claim-closed.0001',
        );
        $this->assertSame('closed', $closedClaim->status);
        $this->assertSame(8, (int) $closedClaim->revision);

        $duplicateClaim = $validClaim;
        $duplicateClaim['idempotency_key'] = 'industry-workflow.claim-duplicate-reference.0001';

        try {
            $service->create($workspace, $branch, $owner, $duplicateClaim);
            $this->fail('A claim reference must be unique within its branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.claim_reference', $exception->errors());
        }

        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم',
            'code' => 'INSBRANCH02',
        ]);
        $foreignBranchClaim = $validClaim;
        $foreignBranchClaim['idempotency_key'] = 'industry-workflow.claim-other-branch.0001';

        try {
            $service->create($workspace, $otherBranch, $owner, $foreignBranchClaim);
            $this->fail('A claim must not reference a policy from another branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.policy_reference', $exception->errors());
        }

        $this->assertDatabaseCount('industry_workflow_items', 2);
        $this->assertDatabaseCount('industry_workflow_events', 13);
    }

    public function test_distribution_order_link_requires_store_view_permission_in_addition_to_workflow_management(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.distribution');
        $postedOrderId = $this->createDistributionSalesOrder(
            $tenant,
            $workspace,
            $branch,
            $owner,
            'ORDER-STORE-PERMISSION-001',
        );
        $receivableJournalId = (int) DB::table('ledger_entries')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'type' => 'journal',
            'amount' => '1000.0000',
            'currency' => 'EUR',
            'description' => 'سند دفترکل آزمون وصول سفارش',
            'occurred_at' => now(),
            'created_by' => $owner->getKey(),
            'reversal_of_id' => null,
            'idempotency_key' => 'distribution-collection-journal-0001',
            'idempotency_hash' => hash('sha256', 'distribution-collection-journal-fixture'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $receivableId = (int) DB::table('financial_receivables')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'customer_party_id' => null,
            'sale_order_id' => $postedOrderId,
            'journal_entry_id' => $receivableJournalId,
            'document_number' => 'AR-DIST-COLLECTION-001',
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'currency' => 'EUR',
            'exchange_rate' => '1.0000',
            'total_amount' => '1000.0000',
            'base_total' => '1000.0000',
            'received_amount' => '250.0000',
            'status' => 'partially_paid',
            'idempotency_key' => 'distribution-collection-receivable-0001',
            'payload_hash' => hash('sha256', 'distribution-collection-fixture'),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(WorkspaceIndustryWorkflowService::class);
        $run = $service->create($workspace, $branch, $owner, [
            'record_type' => 'delivery_run',
            'title' => 'سری ارسال محدود دسترسی',
            'idempotency_key' => 'industry-workflow.distribution-store-permission.run.0001',
            'details' => [
                'route_name' => 'مسیر دسترسی',
                'driver_name' => 'راننده نمونه',
                'dispatch_date' => '2027-01-15',
                'stop_count' => 1,
                'order_references' => 'ORDER-STORE-PERMISSION-001',
            ],
        ]);

        $roleKey = 'distribution.workflow.only';
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $roleKey,
            'name' => 'مدیر گردش‌کار بدون دسترسی فروش',
            'permissions' => json_encode([
                'workspace.view',
                'branches.view',
                'industry_workflows.view',
                'industry_workflows.manage',
            ], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->update([
                'role' => $roleKey,
                'updated_at' => now(),
            ]);
        $this->grantBranchScopedIndustryWorkflowAccess($tenant, $workspace, $branch, $owner);

        $workflowReport = $service->reportData($workspace, $branch, $owner);
        $this->assertSame(1, $workflowReport['summary']['total']);
        $this->assertArrayNotHasKey('linkedOrderReferences', $workflowReport['summary']);
        $workflowReportJson = json_encode($workflowReport, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('ORDER-STORE-PERMISSION-001', $workflowReportJson);
        $this->assertStringNotContainsString('CUSTOMER-STORE-PERMISSION-VALID', $workflowReportJson);
        $this->assertStringNotContainsString('راننده نمونه', $workflowReportJson);

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'delivery_stop',
                'title' => 'توقف بدون مجوز مشاهده فروش',
                'idempotency_key' => 'industry-workflow.distribution-store-permission.stop.0001',
                'details' => [
                    'run_reference' => $run->reference,
                    'stop_sequence' => 1,
                    'customer_reference' => 'CUSTOMER-STORE-PERMISSION',
                    'order_reference' => 'ORDER-STORE-PERMISSION-001',
                ],
            ]);
            $this->fail('Workflow management alone must not grant access to Store sales order records.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('industry_workflow_items', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'record_type' => 'delivery_stop',
            ]);
        }

        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['role' => 'owner', 'updated_at' => now()]);

        $stop = $service->create($workspace, $branch, $owner, [
            'record_type' => 'delivery_stop',
            'title' => 'توقف معتبر برای آزمون اعزام',
            'idempotency_key' => 'industry-workflow.distribution-store-permission.stop-valid.0001',
            'details' => [
                'run_reference' => $run->reference,
                'stop_sequence' => 1,
                'customer_reference' => 'CUSTOMER-STORE-PERMISSION-VALID',
                'order_reference' => 'ORDER-STORE-PERMISSION-001',
            ],
        ]);
        $authorizedPage = $service->pageData($workspace, $branch, $owner);
        $authorizedStopRow = collect($authorizedPage['items'])->firstWhere('id', (int) $stop->getKey());
        $this->assertSame('1000.0000', $authorizedStopRow['collectionSummary']['totalAmount']);
        $this->assertSame('250.0000', $authorizedStopRow['collectionSummary']['receivedAmount']);
        $this->assertSame('750.0000', $authorizedStopRow['collectionSummary']['remainingAmount']);
        $this->assertSame('EUR', $authorizedStopRow['collectionSummary']['currency']);
        $this->assertSame('partially_paid', $authorizedStopRow['collectionSummary']['status']);

        // Collection figures are displayed only for a journal-backed, same-branch
        // receivable whose monetary balance and status agree with one another.
        DB::table('financial_receivables')->where('id', $receivableId)->update([
            'journal_entry_id' => null,
        ]);
        $withoutJournal = $service->pageData($workspace, $branch, $owner);
        $withoutJournalStop = collect($withoutJournal['items'])->firstWhere('id', (int) $stop->getKey());
        $this->assertNull($withoutJournalStop['collectionSummary']);

        $wrongBranchJournalId = (int) DB::table('ledger_entries')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => null,
            'type' => 'journal',
            'amount' => '1000.0000',
            'currency' => 'EUR',
            'description' => 'سند دفترکل بدون شعبه برای آزمون تطبیق',
            'occurred_at' => now(),
            'created_by' => $owner->getKey(),
            'reversal_of_id' => null,
            'idempotency_key' => 'distribution-collection-journal-workspace-wide-0001',
            'idempotency_hash' => hash('sha256', 'distribution-collection-workspace-wide-fixture'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('financial_receivables')->where('id', $receivableId)->update([
            'journal_entry_id' => $wrongBranchJournalId,
        ]);
        $wrongBranchJournal = $service->pageData($workspace, $branch, $owner);
        $wrongBranchJournalStop = collect($wrongBranchJournal['items'])->firstWhere('id', (int) $stop->getKey());
        $this->assertNull($wrongBranchJournalStop['collectionSummary']);

        DB::table('financial_receivables')->where('id', $receivableId)->update([
            'journal_entry_id' => $receivableJournalId,
        ]);
        DB::table('financial_receivables')->where('id', $receivableId)->update([
            'received_amount' => '1001.0000',
        ]);
        $overReceived = $service->pageData($workspace, $branch, $owner);
        $overReceivedStop = collect($overReceived['items'])->firstWhere('id', (int) $stop->getKey());
        $this->assertNull($overReceivedStop['collectionSummary']);

        DB::table('financial_receivables')->where('id', $receivableId)->update([
            'received_amount' => '250.0000',
            'status' => 'open',
        ]);
        $inconsistentStatus = $service->pageData($workspace, $branch, $owner);
        $inconsistentStatusStop = collect($inconsistentStatus['items'])->firstWhere('id', (int) $stop->getKey());
        $this->assertNull($inconsistentStatusStop['collectionSummary']);

        DB::table('financial_receivables')->where('id', $receivableId)->update([
            'status' => 'partially_paid',
        ]);

        $planned = $service->transition(
            $workspace,
            $branch,
            $run,
            $owner,
            'planned',
            1,
            'industry-workflow.distribution-store-permission.run-planned.0001',
        );

        $authorizedWorkflowCsv = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-workflows.reports.export', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]));
        $authorizedWorkflowCsv->assertOk();
        $authorizedWorkflowCsvContent = $authorizedWorkflowCsv->streamedContent();
        $this->assertStringContainsString('ORDER-STORE-PERMISSION-001', $authorizedWorkflowCsvContent);
        app(CurrentTenant::class)->set($tenant);

        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['role' => $roleKey, 'updated_at' => now()]);
        $this->grantBranchScopedIndustryWorkflowAccess($tenant, $workspace, $branch, $owner);

        $visibleDefinition = $service->definition($workspace, $branch, $owner);
        $this->assertArrayNotHasKey(
            'order_reference',
            $visibleDefinition['record_types']['delivery_stop']['fields'],
        );
        $this->assertArrayNotHasKey(
            'order_references',
            $visibleDefinition['record_types']['delivery_run']['fields'],
        );

        $workflowPage = $service->pageData($workspace, $branch, $owner);
        $workflowReport = $service->reportData($workspace, $branch, $owner);
        $this->assertFalse($workflowReport['distributionFulfilment']['canViewStoreOrders']);
        $this->assertNull($workflowReport['distributionFulfilment']['linkedStopCount']);
        $this->assertNull($workflowReport['distributionFulfilment']['unlinkedStopCount']);
        $recentRun = collect($workflowReport['distributionFulfilment']['recentRuns'])->firstWhere('reference', $run->reference);
        $this->assertNotNull($recentRun);
        $this->assertNull($recentRun['linkedOrderCount']);
        $this->assertNull($recentRun['unlinkedStopCount']);
        $this->assertNull($recentRun['manifestConfigured']);
        $this->assertNull($recentRun['manifestOrderCount']);
        $this->assertNull($recentRun['manifestComplete']);
        $runRow = collect($workflowPage['items'])->firstWhere('id', (int) $run->getKey());
        $this->assertNotNull($runRow);
        $this->assertFalse(collect($runRow['details'])->contains(
            static fn (array $detail): bool => $detail['key'] === 'order_references',
        ));
        $stopRow = collect($workflowPage['items'])->firstWhere('id', (int) $stop->getKey());
        $this->assertNotNull($stopRow);
        $this->assertFalse(collect($stopRow['details'])->contains(
            static fn (array $detail): bool => $detail['key'] === 'order_reference',
        ));
        $this->assertArrayNotHasKey('order_reference', $stopRow['editableDetails']);
        $this->assertNull($stopRow['deliveryLines']);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.industry-workflows.items.update-delivery-lines', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
                'item' => $stop->getKey(),
            ]), [
                'revision' => (int) $stop->revision,
                'idempotency_key' => 'distribution-no-store-view-lines-0001',
                'items' => [[
                    'order_item_id' => 1,
                    'quantity_delivered' => '0.0000',
                ]],
            ])
            ->assertForbidden();
        app(CurrentTenant::class)->set($tenant);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-workflows.distribution-delivery-lines.export', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]))
            ->assertForbidden();
        app(CurrentTenant::class)->set($tenant);

        $export = $service->reportExportData($workspace, $branch, $owner);
        $this->assertArrayNotHasKey(
            'order_reference',
            $export['recordTypes']['delivery_stop']['fields'],
        );
        $selectedColumns = $export['query']->getQuery()->columns ?? [];
        $this->assertNotContains('details', $selectedColumns);
        $this->assertNotContains('details->order_reference as detail_order_reference', $selectedColumns);
        $this->assertNotContains('details->order_references as detail_order_references', $selectedColumns);
        $this->assertContains('details->run_reference as detail_run_reference', $selectedColumns);
        $this->assertArrayNotHasKey(
            'order_references',
            $export['recordTypes']['delivery_run']['fields'],
        );

        $restrictedWorkflowCsvResponse = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-workflows.reports.export', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]));
        $restrictedWorkflowCsvResponse->assertOk();
        $restrictedWorkflowCsvResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $restrictedWorkflowCsv = $restrictedWorkflowCsvResponse->streamedContent();
        app(CurrentTenant::class)->set($tenant);
        $this->assertStringNotContainsString('ORDER-STORE-PERMISSION-001', $restrictedWorkflowCsv);

        $restrictedCsvResponse = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-workflows.distribution-fulfilment.export', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]));
        $restrictedCsvResponse->assertOk();
        $restrictedCsv = $restrictedCsvResponse->streamedContent();
        app(CurrentTenant::class)->set($tenant);
        $this->assertStringNotContainsString('ORDER-STORE-PERMISSION-001', $restrictedCsv);
        $csvLines = preg_split('/\\r\\n|\\n|\\r/', trim($restrictedCsv)) ?: [];
        $csvDataRow = str_getcsv((string) end($csvLines));
        $this->assertSame('', $csvDataRow[5] ?? null);
        $this->assertSame('', $csvDataRow[6] ?? null);
        $this->assertSame('نامشخص', $csvDataRow[11] ?? null);
        $this->assertSame('نامشخص', $csvDataRow[12] ?? null);
        $this->assertSame('نامشخص', $csvDataRow[13] ?? null);

        try {
            $service->transition(
                $workspace,
                $branch,
                $planned,
                $owner,
                'dispatched',
                2,
                'industry-workflow.distribution-store-permission.dispatch-denied.0001',
            );
            $this->fail('Dispatch must recheck Store order visibility before reconciling its manifest.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('industry_workflow_items', [
                'id' => $run->getKey(),
                'status' => 'planned',
            ]);
            $this->assertDatabaseHas('industry_workflow_items', [
                'id' => $stop->getKey(),
                'linked_sales_order_id' => DB::table('operations_sales_orders')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('number', 'ORDER-STORE-PERMISSION-001')
                    ->value('id'),
            ]);
        }

        $storeOnlyRole = 'distribution.store.view.only';
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $storeOnlyRole,
            'name' => 'مشاهده سفارش بدون مجوز مالی',
            'permissions' => json_encode([
                'workspace.view',
                'branches.view',
                'industry_workflows.view',
                'store.view',
            ], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['role' => $storeOnlyRole, 'updated_at' => now()]);

        $storeOnlyPage = $service->pageData($workspace, $branch, $owner);
        $storeOnlyStopRow = collect($storeOnlyPage['items'])->firstWhere('id', (int) $stop->getKey());
        $this->assertNotNull($storeOnlyStopRow);
        $this->assertNotNull($storeOnlyStopRow['deliveryLines']);
        $this->assertNull($storeOnlyStopRow['collectionSummary']);

        $financeOnlyRole = 'distribution.finance.view.only';
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $financeOnlyRole,
            'name' => 'مشاهده مالی بدون دسترسی سفارش',
            'permissions' => json_encode([
                'workspace.view',
                'branches.view',
                'industry_workflows.view',
                'finance.view',
            ], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['role' => $financeOnlyRole, 'updated_at' => now()]);

        $financeOnlyPage = $service->pageData($workspace, $branch, $owner);
        $financeOnlyStopRow = collect($financeOnlyPage['items'])->firstWhere('id', (int) $stop->getKey());
        $this->assertNotNull($financeOnlyStopRow);
        $this->assertNull($financeOnlyStopRow['deliveryLines']);
        $this->assertNull($financeOnlyStopRow['collectionSummary']);
        $this->assertFalse(collect($financeOnlyStopRow['details'])->contains(
            static fn (array $detail): bool => $detail['key'] === 'order_reference',
        ));
    }

    public function test_distribution_stop_payment_replay_is_idempotent_after_receivable_is_fully_paid(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.distribution');
        $orderNumber = 'ORDER-DISTRIBUTION-COLLECTION-REPLAY-001';
        $orderId = $this->createDistributionSalesOrder($tenant, $workspace, $branch, $owner, $orderNumber);
        DB::table('operations_sales_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $orderId)
            ->update(['total_amount' => '1000.0000']);

        $productId = (int) DB::table('operations_products')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'category_id' => null,
            'sku' => 'DIST-COLLECTION-REPLAY-001',
            'name' => 'کالای قابل وصول در مقصد',
            'type' => 'product',
            'unit' => 'عدد',
            'unit_id' => null,
            'track_inventory' => true,
            'tracking_mode' => 'none',
            'requires_expiry_date' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $orderItemId = (int) DB::table('operations_sales_order_items')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'sale_order_id' => $orderId,
            'product_id' => $productId,
            'quantity' => '2.0000',
            'unit_price' => '500.0000',
            'returned_quantity' => '0.0000',
            'entered_quantity' => '2.0000',
            'entered_unit_id' => null,
            'unit_conversion_factor' => '1.0000000000',
            'entered_unit_price' => '500.0000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $receivableJournalId = (int) DB::table('ledger_entries')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'type' => 'journal',
            'amount' => '1000.0000',
            'currency' => 'EUR',
            'description' => 'سند دریافتنی سفارش تحویل در مقصد',
            'occurred_at' => now(),
            'created_by' => $owner->getKey(),
            'reversal_of_id' => null,
            'idempotency_key' => 'distribution-collection-replay-opening-0001',
            'idempotency_hash' => hash('sha256', 'distribution-collection-replay-opening'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $receivableId = (int) DB::table('financial_receivables')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'customer_party_id' => null,
            'sale_order_id' => $orderId,
            'journal_entry_id' => $receivableJournalId,
            'document_number' => 'AR-DIST-REPLAY-001',
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'currency' => 'EUR',
            'exchange_rate' => '1.0000',
            'total_amount' => '1000.0000',
            'base_total' => '1000.0000',
            'received_amount' => '0.0000',
            'status' => 'open',
            'idempotency_key' => 'distribution-collection-replay-receivable-0001',
            'payload_hash' => hash('sha256', 'distribution-collection-replay-receivable'),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $financialAccountId = (int) DB::table('financial_accounts')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'name' => 'صندوق تحویل شعبه',
            'type' => 'cash',
            'currency' => 'EUR',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(WorkspaceIndustryWorkflowService::class);
        $run = $service->create($workspace, $branch, $owner, [
            'record_type' => 'delivery_run',
            'title' => 'سری ارسال وصول در مقصد',
            'idempotency_key' => 'industry-distribution-collection-replay-run-0001',
            'details' => [
                'route_name' => 'مسیر وصول',
                'driver_name' => 'راننده شعبه',
                'dispatch_date' => '2027-01-15',
                'stop_count' => 1,
            ],
        ]);
        $stop = $service->create($workspace, $branch, $owner, [
            'record_type' => 'delivery_stop',
            'title' => 'توقف سفارش قابل وصول',
            'idempotency_key' => 'industry-distribution-collection-replay-stop-0001',
            'details' => [
                'run_reference' => $run->reference,
                'stop_sequence' => 1,
                'customer_reference' => 'CUSTOMER-DIST-COLLECTION-001',
                'order_reference' => $orderNumber,
            ],
        ]);
        $plannedRun = $service->transition(
            $workspace,
            $branch,
            $run,
            $owner,
            'planned',
            1,
            'industry-distribution-collection-replay-planned-0001',
        );
        $service->transition(
            $workspace,
            $branch,
            $plannedRun,
            $owner,
            'dispatched',
            2,
            'industry-distribution-collection-replay-dispatched-0001',
        );
        $arrivedStop = $service->transition(
            $workspace,
            $branch,
            $stop,
            $owner,
            'arrived',
            1,
            'industry-distribution-collection-replay-arrived-0001',
        );
        $service->updateDistributionDeliveryLines($workspace, $branch, $arrivedStop, $owner, [
            'revision' => 2,
            'idempotency_key' => 'industry-distribution-collection-replay-lines-0001',
            'items' => [[
                'order_item_id' => $orderItemId,
                'quantity_delivered' => '1.0000',
            ]],
        ]);
        $partiallyDeliveredStop = $service->transition(
            $workspace,
            $branch,
            $arrivedStop,
            $owner,
            'partially_delivered',
            3,
            'industry-distribution-collection-replay-partial-0001',
        );

        $beforeReceipts = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('receivable_id', $receivableId)
            ->count();
        $paymentPayload = [
            'amount' => '1000.0000',
            'financial_account_id' => $financialAccountId,
            'exchange_rate' => '1.0000',
            'note' => 'وصول کامل در مقصد',
            'idempotency_key' => 'distribution-stop-payment-replay-fully-paid-0001',
        ];

        $revisionBeforeCollection = (int) $partiallyDeliveredStop->revision;
        $paymentId = $service->collectDistributionStopPayment(
            $workspace,
            $branch,
            $partiallyDeliveredStop,
            $owner,
            $paymentPayload,
        );
        $this->assertGreaterThan(0, $paymentId);

        $paymentEvent = IndustryWorkflowEvent::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('item_id', $partiallyDeliveredStop->getKey())
            ->where('event_type', 'payment_collected')
            ->firstOrFail();
        $revisionAfterCollection = $revisionBeforeCollection + 1;
        $this->assertSame($revisionAfterCollection, (int) $paymentEvent->revision);
        $this->assertSame(
            $revisionAfterCollection,
            (int) $partiallyDeliveredStop->fresh()->revision,
            'A payment collection must advance the workflow revision for its immutable event.',
        );
        $this->assertDatabaseHas('financial_receivables', [
            'id' => $receivableId,
            'received_amount' => '1000.0000',
            'status' => 'paid',
        ]);

        $eventCount = IndustryWorkflowEvent::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('item_id', $partiallyDeliveredStop->getKey())
            ->where('event_type', 'payment_collected')
            ->count();
        $ledgerCount = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $replayedPaymentId = $service->collectDistributionStopPayment(
            $workspace,
            $branch,
            $partiallyDeliveredStop,
            $owner,
            $paymentPayload,
        );
        $this->assertSame($paymentId, $replayedPaymentId);
        $this->assertSame(
            $revisionAfterCollection,
            (int) $partiallyDeliveredStop->fresh()->revision,
            'An exact payment replay must not consume another workflow revision.',
        );

        try {
            $service->collectDistributionStopPayment(
                $workspace,
                $branch,
                $partiallyDeliveredStop,
                $owner,
                [...$paymentPayload, 'amount' => '999.0000'],
            );
            $this->fail('A conflicting payment payload must not reuse a completed collection idempotency key.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $this->assertSame($beforeReceipts + 1, DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('receivable_id', $receivableId)
            ->count());
        $this->assertSame($eventCount, IndustryWorkflowEvent::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('item_id', $partiallyDeliveredStop->getKey())
            ->where('event_type', 'payment_collected')
            ->count());
        $this->assertSame($ledgerCount, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertContains('distribution.delivery_stop.updated', SmsService::EVENT_KEYS);
        $this->assertContains('distribution.delivery_stop.updated', WebhookService::EVENTS);
    }

    public function test_distribution_run_manifest_accepts_only_its_posted_branch_orders_before_dispatch(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.distribution');
        $orderOneId = $this->createDistributionSalesOrder(
            $tenant,
            $workspace,
            $branch,
            $owner,
            'ORDER-MANIFEST-001',
        );
        $orderTwoId = $this->createDistributionSalesOrder(
            $tenant,
            $workspace,
            $branch,
            $owner,
            'ORDER-MANIFEST-002',
        );
        $this->createDistributionSalesOrder(
            $tenant,
            $workspace,
            $branch,
            $owner,
            'ORDER-MANIFEST-003',
        );

        $service = app(WorkspaceIndustryWorkflowService::class);
        $run = $service->create($workspace, $branch, $owner, [
            'record_type' => 'delivery_run',
            'title' => 'سری ارسال با مانیفست سفارش',
            'idempotency_key' => 'industry-workflow.distribution-manifest.run.0001',
            'details' => [
                'route_name' => 'مسیر مانیفست',
                'driver_name' => 'راننده نمونه',
                'dispatch_date' => '2027-01-15',
                'stop_count' => 2,
                'order_references' => 'ORDER-MANIFEST-001; ORDER-MANIFEST-002',
            ],
        ]);

        $makeStop = static fn (int $sequence, string $orderReference, string $key): array => [
            'record_type' => 'delivery_stop',
            'title' => 'توقف مانیفست '.$sequence,
            'idempotency_key' => $key,
            'details' => [
                'run_reference' => $run->reference,
                'stop_sequence' => $sequence,
                'customer_reference' => 'MANIFEST-CUSTOMER-'.$sequence,
                'order_reference' => $orderReference,
            ],
        ];

        $firstStop = $service->create(
            $workspace,
            $branch,
            $owner,
            $makeStop(1, 'ORDER-MANIFEST-001', 'industry-workflow.distribution-manifest.stop.0001'),
        );
        $this->assertSame($orderOneId, (int) $firstStop->linked_sales_order_id);

        try {
            $service->create(
                $workspace,
                $branch,
                $owner,
                $makeStop(2, 'ORDER-MANIFEST-001', 'industry-workflow.distribution-manifest.stop-duplicate-order.0001'),
            );
            $this->fail('One posted sales order cannot be assigned to two stops in the same delivery run.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.order_reference', $exception->errors());
        }

        try {
            $service->create(
                $workspace,
                $branch,
                $owner,
                $makeStop(2, 'ORDER-MANIFEST-003', 'industry-workflow.distribution-manifest.stop-wrong-order.0001'),
            );
            $this->fail('A stop cannot use a same-branch sales order that is absent from the run manifest.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.order_reference', $exception->errors());
        }

        $secondStop = $service->create(
            $workspace,
            $branch,
            $owner,
            $makeStop(2, 'order-manifest-002', 'industry-workflow.distribution-manifest.stop.0002'),
        );
        $this->assertSame($orderTwoId, (int) $secondStop->linked_sales_order_id);

        $planned = $service->transition(
            $workspace,
            $branch,
            $run,
            $owner,
            'planned',
            1,
            'industry-workflow.distribution-manifest.plan.0001',
        );
        $dispatched = $service->transition(
            $workspace,
            $branch,
            $planned,
            $owner,
            'dispatched',
            2,
            'industry-workflow.distribution-manifest.dispatch.0001',
        );

        $this->assertSame('dispatched', $dispatched->status);
        $this->assertDatabaseHas('industry_workflow_items', [
            'id' => $firstStop->getKey(),
            'linked_sales_order_id' => $orderOneId,
        ]);
        $this->assertDatabaseHas('industry_workflow_items', [
            'id' => $secondStop->getKey(),
            'linked_sales_order_id' => $orderTwoId,
        ]);
    }

    public function test_distribution_delivery_line_allocations_reconcile_posted_order_items_without_posting_stock_or_finance(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.distribution');
        $service = app(WorkspaceIndustryWorkflowService::class);
        $orderId = $this->createDistributionSalesOrder(
            $tenant,
            $workspace,
            $branch,
            $owner,
            'ORDER-LINE-FULFILMENT-001',
        );

        $productId = (int) DB::table('operations_products')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'category_id' => null,
            'sku' => 'DIST-LINE-001',
            'name' => 'کالای قابل تحویل',
            'type' => 'product',
            'unit' => 'عدد',
            'unit_id' => null,
            'track_inventory' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $orderItemId = (int) DB::table('operations_sales_order_items')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'sale_order_id' => $orderId,
            'product_id' => $productId,
            'quantity' => '6.0000',
            'unit_price' => '3.0000',
            'returned_quantity' => '1.0000',
            'entered_quantity' => '5.0000',
            'entered_unit_id' => null,
            'unit_conversion_factor' => '1.0000000000',
            'entered_unit_price' => '3.0000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $createArrivedStop = function (string $suffix) use (
            $service,
            $workspace,
            $branch,
            $owner,
        ): IndustryWorkflowItem {
            $run = $service->create($workspace, $branch, $owner, [
                'record_type' => 'delivery_run',
                'title' => 'سری ارسال '.$suffix,
                'idempotency_key' => 'industry-delivery-line-run-'.$suffix.'-0001',
                'details' => [
                    'route_name' => 'مسیر آزمون',
                    'driver_name' => 'راننده آزمون',
                    'dispatch_date' => '2027-01-15',
                    'stop_count' => 1,
                ],
            ]);
            $stop = $service->create($workspace, $branch, $owner, [
                'record_type' => 'delivery_stop',
                'title' => 'توقف سفارش '.$suffix,
                'idempotency_key' => 'industry-delivery-line-stop-'.$suffix.'-0001',
                'details' => [
                    'run_reference' => $run->reference,
                    'stop_sequence' => 1,
                    'customer_reference' => 'CUSTOMER-'.$suffix,
                    'order_reference' => 'ORDER-LINE-FULFILMENT-001',
                ],
            ]);
            $planned = $service->transition(
                $workspace,
                $branch,
                $run,
                $owner,
                'planned',
                1,
                'industry-delivery-line-run-'.$suffix.'-planned-0001',
            );
            $dispatched = $service->transition(
                $workspace,
                $branch,
                $planned,
                $owner,
                'dispatched',
                2,
                'industry-delivery-line-run-'.$suffix.'-dispatch-0001',
            );

            return $service->transition(
                $workspace,
                $branch,
                $stop,
                $owner,
                'arrived',
                1,
                'industry-delivery-line-stop-'.$suffix.'-arrived-0001',
            );
        };

        $firstStop = $createArrivedStop('FIRST');
        $secondStop = $createArrivedStop('SECOND');

        $movementCountBefore = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        $returnCountBefore = DB::table('operations_sales_returns')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        $ledgerCountBefore = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $firstPayload = [
            'revision' => 2,
            'idempotency_key' => 'distribution-delivery-line-first-0001',
            'items' => [[
                'order_item_id' => $orderItemId,
                'quantity_delivered' => '2.5000',
            ]],
        ];

        DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $orderItemId)
            ->update(['returned_quantity' => '7.0000']);
        try {
            $service->updateDistributionDeliveryLines(
                $workspace,
                $branch,
                $firstStop,
                $owner,
                $firstPayload,
            );
            $this->fail('Corrupt Sales returns above the ordered quantity must block new allocations.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }
        DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $orderItemId)
            ->update(['returned_quantity' => '1.0000']);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.industry-workflows.items.update-delivery-lines', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
                'item' => $firstStop->getKey(),
            ]), $firstPayload)
            ->assertRedirect()
            ->assertSessionHas('status', 'distribution-delivery-lines-updated')
            ->assertSessionHasNoErrors();
        app(CurrentTenant::class)->set($tenant);

        $firstStop->refresh();
        $this->assertSame(3, (int) $firstStop->revision);
        $this->assertSame('2.5000', $firstStop->details['quantity_delivered']);
        $this->assertDatabaseHas('industry_delivery_stop_lines', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'delivery_stop_id' => $firstStop->getKey(),
            'sales_order_id' => $orderId,
            'sales_order_item_id' => $orderItemId,
            'base_unit_name' => 'عدد',
            'quantity_delivered' => '2.5000',
        ]);

        $eventsAfterFirstSave = IndustryWorkflowEvent::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('item_id', $firstStop->getKey())
            ->count();
        $replayed = $service->updateDistributionDeliveryLines(
            $workspace,
            $branch,
            $firstStop,
            $owner,
            $firstPayload,
        );
        $this->assertSame(3, (int) $replayed->revision);
        $this->assertSame(
            $eventsAfterFirstSave,
            IndustryWorkflowEvent::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('item_id', $firstStop->getKey())
                ->count(),
        );

        $pageData = $service->pageData($workspace, $branch, $owner);
        $firstStopPayload = collect($pageData['items'])->firstWhere('id', (int) $firstStop->getKey());
        $this->assertSame(1, count($firstStopPayload['deliveryLines']));
        $this->assertSame('6.0000', $firstStopPayload['deliveryLines'][0]['orderedQuantity']);
        $this->assertSame('1.0000', $firstStopPayload['deliveryLines'][0]['returnedQuantity']);
        $this->assertSame('2.5000', $firstStopPayload['deliveryLines'][0]['remainingQuantity']);
        $this->assertSame('2.5000', $firstStopPayload['deliveryLines'][0]['deliveredQuantity']);
        $this->assertSame('5.0000', $firstStopPayload['deliveryLines'][0]['maximumQuantity']);

        try {
            $service->updateDetails(
                $workspace,
                $branch,
                $firstStop,
                $owner,
                ['quantity_delivered' => '4.0000'],
                3,
                'distribution-delivery-line-manual-total-0001',
            );
            $this->fail('The aggregate delivery quantity must remain derived from its order-line allocations.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.quantity_delivered', $exception->errors());
        }

        $secondPayload = [
            'revision' => 2,
            'idempotency_key' => 'distribution-delivery-line-second-over-0001',
            'items' => [[
                'order_item_id' => $orderItemId,
                'quantity_delivered' => '3.0000',
            ]],
        ];

        try {
            $service->updateDistributionDeliveryLines(
                $workspace,
                $branch,
                $secondStop,
                $owner,
                $secondPayload,
            );
            $this->fail('A second stop must not over-deliver the remaining sales order line quantity.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }

        $secondPayload['idempotency_key'] = 'distribution-delivery-line-second-valid-0001';
        $secondPayload['items'][0]['quantity_delivered'] = '2.5000';
        $savedSecondStop = $service->updateDistributionDeliveryLines(
            $workspace,
            $branch,
            $secondStop,
            $owner,
            $secondPayload,
        );
        $this->assertSame(3, (int) $savedSecondStop->revision);
        $this->assertSame('2.5000', $savedSecondStop->details['quantity_delivered']);

        $updatedPageData = $service->pageData($workspace, $branch, $owner);
        $updatedFirstStopPayload = collect($updatedPageData['items'])->firstWhere('id', (int) $firstStop->getKey());
        $this->assertSame('2.5000', $updatedFirstStopPayload['deliveryLines'][0]['deliveredElsewhereQuantity']);
        $this->assertSame('2.5000', $updatedFirstStopPayload['deliveryLines'][0]['maximumQuantity']);

        DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $orderItemId)
            ->update(['returned_quantity' => '7.0000']);
        try {
            $service->transition(
                $workspace,
                $branch,
                $savedSecondStop,
                $owner,
                'delivered',
                3,
                'distribution-delivery-line-second-delivered-0001',
            );
            $this->fail('A delivered transition must reject Sales returns above the ordered line quantity.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }
        DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $orderItemId)
            ->update(['returned_quantity' => '1.0000']);

        $partiallyDelivered = $service->transition(
            $workspace,
            $branch,
            $firstStop,
            $owner,
            'partially_delivered',
            3,
            'distribution-delivery-line-first-partial-0001',
        );
        $this->assertSame('partially_delivered', $partiallyDelivered->status);

        $fullyDelivered = $service->transition(
            $workspace,
            $branch,
            $savedSecondStop,
            $owner,
            'delivered',
            3,
            'distribution-delivery-line-second-delivered-0001',
        );
        $this->assertSame('delivered', $fullyDelivered->status);

        $eventsBeforeTerminalReplay = IndustryWorkflowEvent::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('item_id', $savedSecondStop->getKey())
            ->count();
        $replayedAfterDelivery = $service->updateDistributionDeliveryLines(
            $workspace,
            $branch,
            $savedSecondStop,
            $owner,
            $secondPayload,
        );
        $this->assertSame('delivered', $replayedAfterDelivery->status);
        $this->assertSame(4, (int) $replayedAfterDelivery->revision);
        $this->assertSame(
            $eventsBeforeTerminalReplay,
            IndustryWorkflowEvent::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('item_id', $savedSecondStop->getKey())
                ->count(),
        );

        $deliveryLinesCsvResponse = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-workflows.distribution-delivery-lines.export', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]));
        $deliveryLinesCsvResponse->assertOk();
        $this->assertPrivateNoStoreHeaders($deliveryLinesCsvResponse);
        $deliveryLinesCsv = $deliveryLinesCsvResponse->streamedContent();
        $this->assertStringContainsString('ORDER-LINE-FULFILMENT-001', $deliveryLinesCsv);
        $this->assertStringContainsString('DIST-LINE-001', $deliveryLinesCsv);
        $this->assertStringContainsString('6.0000', $deliveryLinesCsv);
        $this->assertStringContainsString('2.5000', $deliveryLinesCsv);
        $this->assertStringContainsString('5.0000', $deliveryLinesCsv);
        $this->assertStringContainsString('1.0000', $deliveryLinesCsv);
        $this->assertStringContainsString('0.0000', $deliveryLinesCsv);
        $this->assertStringNotContainsString('3.0000', $deliveryLinesCsv);
        $this->assertStringNotContainsString('CUSTOMER-FIRST', $deliveryLinesCsv);
        $this->assertStringNotContainsString('راننده آزمون', $deliveryLinesCsv);

        $this->assertSame(
            $movementCountBefore,
            DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
        );
        $this->assertSame(
            $returnCountBefore,
            DB::table('operations_sales_returns')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
        );
        $this->assertSame(
            $ledgerCountBefore,
            DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
        );
    }

    public function test_distribution_delivery_line_database_scope_matches_the_parent_stop_branch(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.distribution');
        $orderId = $this->createDistributionSalesOrder(
            $tenant,
            $workspace,
            $branch,
            $owner,
            'ORDER-BRANCH-LINE-SCOPE-001',
        );

        $productId = (int) DB::table('operations_products')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'category_id' => null,
            'sku' => 'DIST-BRANCH-SCOPE-001',
            'name' => 'کالای آزمون محدوده شعبه',
            'type' => 'product',
            'unit' => 'عدد',
            'unit_id' => null,
            'track_inventory' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $orderItemId = (int) DB::table('operations_sales_order_items')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'sale_order_id' => $orderId,
            'product_id' => $productId,
            'quantity' => '2.0000',
            'unit_price' => '1.0000',
            'returned_quantity' => '0.0000',
            'entered_quantity' => '2.0000',
            'entered_unit_id' => null,
            'unit_conversion_factor' => '1.0000000000',
            'entered_unit_price' => '1.0000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(WorkspaceIndustryWorkflowService::class);
        $run = $service->create($workspace, $branch, $owner, [
            'record_type' => 'delivery_run',
            'title' => 'سری ارسال شعبه اصلی',
            'idempotency_key' => 'industry-delivery-branch-scope.run.0001',
            'details' => [
                'route_name' => 'مسیر شعبه اصلی',
                'driver_name' => 'راننده آزمون',
                'dispatch_date' => '2027-01-15',
                'stop_count' => 1,
            ],
        ]);
        $stop = $service->create($workspace, $branch, $owner, [
            'record_type' => 'delivery_stop',
            'title' => 'توقف شعبه اصلی',
            'idempotency_key' => 'industry-delivery-branch-scope.stop.0001',
            'details' => [
                'run_reference' => $run->reference,
                'stop_sequence' => 1,
                'customer_reference' => 'CUSTOMER-BRANCH-SCOPE-001',
                'order_reference' => 'ORDER-BRANCH-LINE-SCOPE-001',
            ],
        ]);

        $supplierId = (int) DB::table('operations_parties')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'FOOD-SUPPLIER-001',
            'name' => 'تأمین‌کننده محصولات تازه',
            'type' => 'supplier',
            'phone' => null,
            'email' => null,
            'status' => 'active',
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('operations_parties')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'FOOD-CUSTOMER-001',
            'name' => 'طرف تجاری غیرتأمین‌کننده',
            'type' => 'customer',
            'phone' => null,
            'email' => null,
            'status' => 'active',
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دیگر',
            'code' => 'DISTLINESCOPE02',
        ]);

        try {
            DB::table('industry_delivery_stop_lines')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $otherBranch->getKey(),
                'delivery_stop_id' => $stop->getKey(),
                'sales_order_id' => $orderId,
                'sales_order_item_id' => $orderItemId,
                'base_unit_name' => 'عدد',
                'base_unit_symbol' => null,
                'quantity_delivered' => '1.0000',
                'created_by' => $owner->getKey(),
                'updated_by' => $owner->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('A delivery line cannot declare a branch different from its parent stop.');
        } catch (QueryException) {
            $this->assertDatabaseMissing('industry_delivery_stop_lines', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'delivery_stop_id' => $stop->getKey(),
                'sales_order_item_id' => $orderItemId,
            ]);
        }
    }

    public function test_distribution_stop_quantities_use_exact_precision_and_return_cannot_exceed_delivery(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.distribution');
        $service = app(WorkspaceIndustryWorkflowService::class);

        $this->createDistributionSalesOrder($tenant, $workspace, $branch, $owner, 'ORDER-QTY-001');
        $this->createDistributionSalesOrder($tenant, $workspace, $branch, $owner, 'ORDER-QTY-002');
        $this->createDistributionSalesOrder($tenant, $workspace, $branch, $owner, 'ORDER-QTY-003');

        $run = $service->create($workspace, $branch, $owner, [
            'record_type' => 'delivery_run',
            'title' => 'سری ارسال آزمون دقت مقادیر',
            'idempotency_key' => 'industry-workflow.distribution-quantity.run.0001',
            'details' => [
                'route_name' => 'مسیر آزمون دقت',
                'driver_name' => 'راننده نمونه',
                'dispatch_date' => '2027-01-15',
                'stop_count' => 3,
            ],
        ]);

        $baseStop = [
            'record_type' => 'delivery_stop',
            'title' => 'توقف آزمون دقت',
            'details' => [
                'run_reference' => $run->reference,
                'stop_sequence' => 1,
                'customer_reference' => 'CUSTOMER-QTY-001',
                'order_reference' => 'ORDER-QTY-001',
                'quantity_delivered' => '0.0001',
            ],
        ];

        $stop = $service->create($workspace, $branch, $owner, [
            ...$baseStop,
            'idempotency_key' => 'industry-workflow.distribution-quantity.stop.0001',
        ]);
        $this->assertSame('0.0001', $stop->details['quantity_delivered']);

        try {
            $service->updateDetails(
                $workspace,
                $branch,
                $stop,
                $owner,
                ['quantity_returned' => '0.0002'],
                1,
                'industry-workflow.distribution-quantity.update-over-return.0001',
            );
            $this->fail('Returned quantity must not exceed the delivered quantity.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.quantity_returned', $exception->errors());
        }

        $this->assertSame(1, (int) $stop->fresh()->revision);
        $this->assertSame('0.0001', $stop->fresh()->details['quantity_delivered']);

        try {
            $service->create($workspace, $branch, $owner, [
                ...$baseStop,
                'idempotency_key' => 'industry-workflow.distribution-quantity.precision.0001',
                'details' => [
                    ...$baseStop['details'],
                    'stop_sequence' => 2,
                    'customer_reference' => 'CUSTOMER-QTY-002',
                    'order_reference' => 'ORDER-QTY-002',
                    'quantity_delivered' => '0.00001',
                ],
            ]);
            $this->fail('Delivery quantities with more than four decimal places must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.quantity_delivered', $exception->errors());
        }

        try {
            $service->create($workspace, $branch, $owner, [
                ...$baseStop,
                'idempotency_key' => 'industry-workflow.distribution-quantity.return-only.0001',
                'details' => [
                    ...$baseStop['details'],
                    'stop_sequence' => 2,
                    'customer_reference' => 'CUSTOMER-QTY-003',
                    'order_reference' => 'ORDER-QTY-003',
                    'quantity_delivered' => null,
                    'quantity_returned' => '0.0001',
                ],
            ]);
            $this->fail('A positive return quantity cannot be recorded without a delivered quantity.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.quantity_delivered', $exception->errors());
        }

        $this->assertDatabaseCount('industry_workflow_items', 2);
        $this->assertSame(1, (int) $stop->fresh()->revision);
    }

    public function test_distribution_stops_require_an_open_run_and_unique_in_range_sequences(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.distribution');
        $service = app(WorkspaceIndustryWorkflowService::class);
        $postedOrderId = $this->createDistributionSalesOrder($tenant, $workspace, $branch, $owner, 'ORDER-001');
        $replacementOrderId = $this->createDistributionSalesOrder($tenant, $workspace, $branch, $owner, 'ORDER-002');
        $run = $service->create($workspace, $branch, $owner, [
            'record_type' => 'delivery_run',
            'title' => 'سری ارسال محدود',
            'idempotency_key' => 'industry-workflow.delivery-run.0001',
            'details' => [
                'route_name' => 'مسیر مرکزی',
                'driver_name' => 'راننده نمونه',
                'dispatch_date' => '2027-01-15',
                'stop_count' => 1,
            ],
        ]);
        $stop = [
            'record_type' => 'delivery_stop',
            'title' => 'توقف تحویل',
            'idempotency_key' => 'industry-workflow.delivery-stop.0001',
            'details' => [
                'run_reference' => $run->reference,
                'stop_sequence' => 1,
                'customer_reference' => 'CUSTOMER-001',
                'order_reference' => 'ORDER-001',
                'quantity_delivered' => 5,
            ],
        ];

        $unknownRun = $stop;
        $unknownRun['idempotency_key'] = 'industry-workflow.delivery-stop-unknown-run.0001';
        $unknownRun['details']['run_reference'] = 'RUN-DOES-NOT-EXIST';

        try {
            $service->create($workspace, $branch, $owner, $unknownRun);
            $this->fail('A delivery stop must reference a registered run in the same branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.run_reference', $exception->errors());
        }

        $missingOrder = $stop;
        $missingOrder['idempotency_key'] = 'industry-workflow.delivery-stop-missing-order.0001';
        $missingOrder['details']['order_reference'] = 'ORDER-DOES-NOT-EXIST';

        try {
            $service->create($workspace, $branch, $owner, $missingOrder);
            $this->fail('A delivery stop must link to a real sales order.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.order_reference', $exception->errors());
        }

        $this->createDistributionSalesOrder($tenant, $workspace, $branch, $owner, 'ORDER-DRAFT-001', 'draft');
        $draftOrder = $stop;
        $draftOrder['idempotency_key'] = 'industry-workflow.delivery-stop-draft-order.0001';
        $draftOrder['details']['order_reference'] = 'ORDER-DRAFT-001';

        try {
            $service->create($workspace, $branch, $owner, $draftOrder);
            $this->fail('A delivery stop cannot link to a draft sales order.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.order_reference', $exception->errors());
        }

        $linkedOtherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه سفارش دیگر',
            'code' => 'DISTORDERBR02',
        ]);
        $this->createDistributionSalesOrder($tenant, $workspace, $linkedOtherBranch, $owner, 'ORDER-OTHER-BRANCH-001');
        $foreignOrder = $stop;
        $foreignOrder['idempotency_key'] = 'industry-workflow.delivery-stop-other-branch-order.0001';
        $foreignOrder['details']['order_reference'] = 'ORDER-OTHER-BRANCH-001';

        try {
            $service->create($workspace, $branch, $owner, $foreignOrder);
            $this->fail('A delivery stop cannot disclose or link to a sales order owned by another branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.order_reference', $exception->errors());
        }

        $outOfRange = $stop;
        $outOfRange['idempotency_key'] = 'industry-workflow.delivery-stop-out-of-range.0001';
        $outOfRange['details']['stop_sequence'] = 2;

        try {
            $service->create($workspace, $branch, $owner, $outOfRange);
            $this->fail('A delivery stop sequence cannot exceed the run stop count.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.stop_sequence', $exception->errors());
        }

        $createdStop = $service->create($workspace, $branch, $owner, $stop);
        $this->assertSame('pending', $createdStop->status);
        $this->assertSame($postedOrderId, (int) $createdStop->linked_sales_order_id);

        $relinkedStop = $service->updateDetails(
            $workspace,
            $branch,
            $createdStop,
            $owner,
            ['order_reference' => 'ORDER-002'],
            1,
            'industry-workflow.delivery-stop-relink.0001',
        );
        $this->assertSame($replacementOrderId, (int) $relinkedStop->linked_sales_order_id);

        $duplicate = $stop;
        $duplicate['idempotency_key'] = 'industry-workflow.delivery-stop-duplicate.0001';

        try {
            $service->create($workspace, $branch, $owner, $duplicate);
            $this->fail('A delivery run cannot contain two stops with the same sequence.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.stop_sequence', $exception->errors());
        }

        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم',
            'code' => 'DISTBRANCH02',
        ]);
        $foreignRunStop = $stop;
        $foreignRunStop['idempotency_key'] = 'industry-workflow.delivery-stop-other-branch.0001';

        try {
            $service->create($workspace, $otherBranch, $owner, $foreignRunStop);
            $this->fail('A delivery stop cannot reference a run from another branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.run_reference', $exception->errors());
        }

        $this->assertDatabaseCount('industry_workflow_items', 2);
        $this->assertDatabaseCount('industry_workflow_events', 3);
    }

    public function test_distribution_run_requires_complete_stop_set_before_dispatch_and_resolution_before_close(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.distribution');
        $service = app(WorkspaceIndustryWorkflowService::class);
        $salesOrderIds = [];
        foreach ([1, 2, 3] as $sequence) {
            $salesOrderIds[$sequence] = $this->createDistributionSalesOrder($tenant, $workspace, $branch, $owner, 'ORDER-'.$sequence);
        }
        $run = $service->create($workspace, $branch, $owner, [
            'record_type' => 'delivery_run',
            'title' => 'سری ارسال سه توقف',
            'idempotency_key' => 'industry-workflow.delivery-lifecycle.run.0001',
            'details' => [
                'route_name' => 'مسیر جنوب',
                'driver_name' => 'راننده نمونه',
                'dispatch_date' => '2027-01-15',
                'stop_count' => 3,
            ],
        ]);

        $makeStop = static fn (int $sequence, string $key): array => [
            'record_type' => 'delivery_stop',
            'title' => 'توقف '.$sequence,
            'idempotency_key' => $key,
            'details' => [
                'run_reference' => $run->reference,
                'stop_sequence' => $sequence,
                'customer_reference' => 'CUSTOMER-'.$sequence,
                'order_reference' => 'ORDER-'.$sequence,
            ],
        ];

        $firstStop = $service->create(
            $workspace,
            $branch,
            $owner,
            $makeStop(1, 'industry-workflow.delivery-lifecycle.stop.0001'),
        );
        $this->assertSame($salesOrderIds[1], (int) $firstStop->linked_sales_order_id);
        $plannedRun = $service->transition(
            $workspace,
            $branch,
            $run,
            $owner,
            'planned',
            1,
            'industry-workflow.delivery-lifecycle.run-planned.0001',
        );

        try {
            $service->transition(
                $workspace,
                $branch,
                $firstStop,
                $owner,
                'arrived',
                1,
                'industry-workflow.delivery-lifecycle.stop-early.0001',
            );
            $this->fail('A delivery stop cannot progress before its parent run is dispatched.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        try {
            $service->transition(
                $workspace,
                $branch,
                $plannedRun,
                $owner,
                'dispatched',
                2,
                'industry-workflow.delivery-lifecycle.run-incomplete.0001',
            );
            $this->fail('A delivery run cannot be dispatched before every declared stop is registered.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $secondStop = $service->create(
            $workspace,
            $branch,
            $owner,
            $makeStop(2, 'industry-workflow.delivery-lifecycle.stop.0002'),
        );
        $thirdStop = $service->create(
            $workspace,
            $branch,
            $owner,
            $makeStop(3, 'industry-workflow.delivery-lifecycle.stop.0003'),
        );
        $cancelledStop = $service->transition(
            $workspace,
            $branch,
            $thirdStop,
            $owner,
            'cancelled',
            1,
            'industry-workflow.delivery-lifecycle.stop-cancelled-before-dispatch.0001',
        );
        $this->assertSame('cancelled', $cancelledStop->status);

        $dispatchedRun = $service->transition(
            $workspace,
            $branch,
            $plannedRun,
            $owner,
            'dispatched',
            2,
            'industry-workflow.delivery-lifecycle.run-dispatched.0001',
        );

        $inTransitRun = $service->transition(
            $workspace,
            $branch,
            $dispatchedRun,
            $owner,
            'in_transit',
            3,
            'industry-workflow.delivery-lifecycle.run-in-transit.0001',
        );

        // Simulate an existing pre-link migration row. Its first successful
        // transition re-establishes the same branch-scoped relationship.
        DB::table('industry_workflow_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $firstStop->getKey())
            ->update(['linked_sales_order_id' => null]);

        $arrivedStop = $service->transition(
            $workspace,
            $branch,
            $firstStop,
            $owner,
            'arrived',
            1,
            'industry-workflow.delivery-lifecycle.stop-arrived.0001',
        );
        $deliveredStop = $service->transition(
            $workspace,
            $branch,
            $arrivedStop,
            $owner,
            'delivered',
            2,
            'industry-workflow.delivery-lifecycle.stop-delivered.0001',
        );
        $failedStop = $service->transition(
            $workspace,
            $branch,
            $secondStop,
            $owner,
            'failed',
            1,
            'industry-workflow.delivery-lifecycle.stop-failed.0001',
        );

        try {
            $service->transition(
                $workspace,
                $branch,
                $inTransitRun,
                $owner,
                'delivered',
                4,
                'industry-workflow.delivery-lifecycle.run-premature-close.0001',
            );
            $this->fail('A delivery run cannot be closed while any stop remains unresolved.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $returnedStop = $service->transition(
            $workspace,
            $branch,
            $failedStop,
            $owner,
            'returned',
            2,
            'industry-workflow.delivery-lifecycle.stop-returned.0001',
        );
        $closedRun = $service->transition(
            $workspace,
            $branch,
            $inTransitRun,
            $owner,
            'delivered',
            4,
            'industry-workflow.delivery-lifecycle.run-delivered.0001',
        );

        $this->assertSame($salesOrderIds[1], (int) $arrivedStop->linked_sales_order_id);
        $this->assertSame('delivered', $deliveredStop->status);
        $this->assertSame('returned', $returnedStop->status);
        $this->assertSame('cancelled', $cancelledStop->status);
        $this->assertSame('delivered', $closedRun->status);
        $this->assertSame(5, (int) $closedRun->revision);

        $lateStop = $makeStop(1, 'industry-workflow.delivery-lifecycle.stop-after-close.0001');

        try {
            $service->create($workspace, $branch, $owner, $lateStop);
            $this->fail('A closed delivery run must not accept new child stops.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.run_reference', $exception->errors());
        }

        $this->assertDatabaseCount('industry_workflow_items', 4);
        $this->assertDatabaseCount('industry_workflow_events', 13);
    }

    public function test_delivery_run_cancellation_requires_each_registered_stop_to_be_cancelled_first(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.distribution');
        $service = app(WorkspaceIndustryWorkflowService::class);
        $this->createDistributionSalesOrder($tenant, $workspace, $branch, $owner, 'ORDER-CANCEL-001');
        $run = $service->create($workspace, $branch, $owner, [
            'record_type' => 'delivery_run',
            'title' => 'سری ارسال لغوشدنی',
            'idempotency_key' => 'industry-workflow.delivery-cancel.run.0001',
            'details' => [
                'route_name' => 'مسیر غرب',
                'driver_name' => 'راننده نمونه',
                'dispatch_date' => '2027-01-15',
                'stop_count' => 1,
            ],
        ]);
        $stop = $service->create($workspace, $branch, $owner, [
            'record_type' => 'delivery_stop',
            'title' => 'توقف قابل لغو',
            'idempotency_key' => 'industry-workflow.delivery-cancel.stop.0001',
            'details' => [
                'run_reference' => $run->reference,
                'stop_sequence' => 1,
                'customer_reference' => 'CUSTOMER-CANCEL-001',
                'order_reference' => 'ORDER-CANCEL-001',
            ],
        ]);
        $plannedRun = $service->transition(
            $workspace,
            $branch,
            $run,
            $owner,
            'planned',
            1,
            'industry-workflow.delivery-cancel.run-planned.0001',
        );

        try {
            $service->transition(
                $workspace,
                $branch,
                $plannedRun,
                $owner,
                'cancelled',
                2,
                'industry-workflow.delivery-cancel.run-early-cancel.0001',
            );
            $this->fail('A delivery run cannot be cancelled while a registered stop remains active.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $cancelledStop = $service->transition(
            $workspace,
            $branch,
            $stop,
            $owner,
            'cancelled',
            1,
            'industry-workflow.delivery-cancel.stop-cancelled.0001',
        );

        try {
            $service->transition(
                $workspace,
                $branch,
                $plannedRun,
                $owner,
                'dispatched',
                2,
                'industry-workflow.delivery-cancel.run-no-active-stops.0001',
            );
            $this->fail('A delivery run with no active pending stops must not be dispatched.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $cancelledRun = $service->transition(
            $workspace,
            $branch,
            $plannedRun,
            $owner,
            'cancelled',
            2,
            'industry-workflow.delivery-cancel.run-cancelled.0001',
        );

        $this->assertSame('cancelled', $cancelledStop->status);
        $this->assertSame('cancelled', $cancelledRun->status);
        $this->assertSame(3, (int) $cancelledRun->revision);
        $this->assertDatabaseCount('industry_workflow_items', 2);
        $this->assertDatabaseCount('industry_workflow_events', 5);
    }

    public function test_bakery_output_store_link_is_read_only_branch_scoped_and_permission_gated(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('industrial.bakery_grains');

        $productId = (int) DB::table('operations_products')->insertGetId([
            'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(), 'category_id' => null,
            'sku' => 'BAKERY-FG-STORE-001', 'name' => 'نان روزانه', 'type' => 'product',
            'unit' => 'kg', 'unit_id' => null, 'track_inventory' => true, 'tracking_mode' => 'lot',
            'requires_expiry_date' => true, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دیگر نانوایی', 'code' => 'BAKERYOUTPUT02',
        ]);
        $warehouseId = (int) DB::table('operations_warehouses')->insertGetId([
            'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(), 'code' => 'BAKERY-OUTPUT-WH-01',
            'name' => 'انبار محصول نهایی نانوایی', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $otherWarehouseId = (int) DB::table('operations_warehouses')->insertGetId([
            'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
            'branch_id' => $otherBranch->getKey(), 'code' => 'BAKERY-OTHER-WH-01',
            'name' => 'انبار شعبه دیگر نانوایی', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('operations_stock_balances')->insert([
            [
                'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
                'warehouse_id' => $warehouseId, 'product_id' => $productId, 'quantity' => '48.0000',
                'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
                'warehouse_id' => $otherWarehouseId, 'product_id' => $productId, 'quantity' => '90.0000',
                'created_at' => now(), 'updated_at' => now(),
            ],
        ]);
        if (Schema::hasColumn('operations_inventory_traceability_units', 'kind')) {
            $traceUnitId = $this->createIndustryTraceabilityIdentity(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $productId,
                $warehouseId,
                'lot',
                'BAKERY-STORE-LOT-001',
                '2027-01-17',
                $owner,
            );
            $this->recordIndustryTraceabilityMovement(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $warehouseId,
                $productId,
                $traceUnitId,
                '48.0000',
                'bakery-main-receipt',
                $owner,
            );
            $this->recordIndustryTraceabilityMovement(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $warehouseId,
                $productId,
                $traceUnitId,
                '-10.0000',
                'bakery-main-consumption',
                $owner,
            );
            $this->recordIndustryTraceabilityMovement(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $otherWarehouseId,
                $productId,
                $traceUnitId,
                '90.0000',
                'bakery-other-branch-receipt',
                $owner,
            );
        } else {
            $traceUnitId = (int) DB::table('operations_inventory_traceability_units')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'tracking_mode' => 'lot',
                'lot_number' => 'BAKERY-STORE-LOT-001',
                'serial_number' => null,
                'expires_on' => '2027-01-17',
                'received_quantity' => '48.0000',
                'remaining_quantity' => '38.0000',
                'origin_unit_id' => null,
                'source_type' => 'industry-test',
                'source_id' => null,
                'source_item_id' => null,
                'created_by' => $owner->getKey(),
                'received_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('operations_inventory_traceability_units')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'product_id' => $productId,
                'warehouse_id' => $otherWarehouseId,
                'tracking_mode' => 'lot',
                'lot_number' => 'BAKERY-STORE-LOT-001',
                'serial_number' => null,
                'expires_on' => '2027-01-17',
                'received_quantity' => '90.0000',
                'remaining_quantity' => '90.0000',
                'origin_unit_id' => null,
                'source_type' => 'industry-test',
                'source_id' => null,
                'source_item_id' => null,
                'created_by' => $owner->getKey(),
                'received_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $service = app(WorkspaceIndustryWorkflowService::class);
        $batch = $service->create($workspace, $branch, $owner, [
            'record_type' => 'production_batch', 'title' => 'بچ تولید نان روزانه',
            'idempotency_key' => 'industry-workflow.bakery-store-link.batch.0001',
            'details' => [
                'product_name' => 'نان روزانه', 'formula_reference' => 'RECIPE-DAILY-001',
                'production_lot' => 'BAKERY-STORE-LOT-001', 'planned_quantity' => 100,
                'unit' => 'kg', 'store_sku' => 'bakery-fg-store-001',
            ],
        ]);
        $this->assertSame($productId, (int) $batch->linked_product_id);

        $updated = $service->updateDetails(
            $workspace, $branch, $batch, $owner,
            [
                'actual_quantity' => 96, 'waste_quantity' => 4,
                'production_date' => '2027-01-15', 'best_before' => '2027-01-17',
            ],
            1,
            'industry-workflow.bakery-store-link.actuals.0001',
        );
        $this->assertSame($productId, (int) $updated->linked_product_id);

        $page = $service->pageData($workspace, $branch, $owner);
        $row = collect($page['items'])->firstWhere('id', (int) $batch->getKey());
        $this->assertSame($productId, (int) $row['linkedProduct']['id']);
        $this->assertSame('BAKERY-FG-STORE-001', $row['linkedProduct']['sku']);
        $this->assertSame('48.0000', $row['linkedProduct']['branchOnHand']);
        $this->assertTrue($row['linkedInventoryLot']['matched']);
        $this->assertSame('BAKERY-STORE-LOT-001', $row['linkedInventoryLot']['lotNumber']);
        $this->assertSame(1, $row['linkedInventoryLot']['traceUnitCount']);
        $this->assertSame('38.0000', $row['linkedInventoryLot']['physicalRemaining']);
        $this->assertSame('2027-01-17', $row['linkedInventoryLot']['earliestExpiry']);
        $this->assertFalse($row['linkedInventoryLot']['expiryMismatch']);

        $report = $service->reportExportData($workspace, $branch, $owner);
        $selectedColumns = $report['query']->getQuery()->columns ?? [];
        $this->assertNotContains('details->store_sku as detail_store_sku', $selectedColumns);

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'production_batch', 'title' => 'بچ با واحد ناسازگار',
                'idempotency_key' => 'industry-workflow.bakery-store-link.unit-mismatch.0001',
                'details' => [
                    'product_name' => 'محصول ناسازگار', 'formula_reference' => 'RECIPE-MISMATCH-001',
                    'planned_quantity' => 2, 'unit' => 'piece', 'store_sku' => 'BAKERY-FG-STORE-001',
                ],
            ]);
            $this->fail('A Bakery output SKU must have the same unit as its production batch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.unit', $exception->errors());
        }

        DB::table('operations_products')->insert([
            'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(), 'category_id' => null,
            'sku' => 'BAKERY-NONLOT-001', 'name' => 'محصول بدون رهگیری بچ', 'type' => 'product',
            'unit' => 'kg', 'unit_id' => null, 'track_inventory' => false, 'tracking_mode' => 'none',
            'requires_expiry_date' => false, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'production_batch', 'title' => 'بچ با محصول بدون رهگیری',
                'idempotency_key' => 'industry-workflow.bakery-store-link.nonlot.0001',
                'details' => [
                    'product_name' => 'محصول بدون رهگیری', 'formula_reference' => 'RECIPE-NONLOT-001',
                    'production_lot' => 'BAKERY-NONTRACKED-LOT-001', 'planned_quantity' => 2,
                    'unit' => 'kg', 'store_sku' => 'BAKERY-NONLOT-001',
                ],
            ]);
            $this->fail('A production lot cannot link to a Store product without lot tracking.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.production_lot', $exception->errors());
        }

        $ownerRole = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())->value('role');
        $this->assertNotEmpty($ownerRole);
        $restrictedRole = 'bakery.workflow.without.operations.view';
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
            'role_key' => $restrictedRole, 'name' => 'مدیر گردش‌کار نانوایی بدون مشاهده عملیات',
            'permissions' => json_encode([
                'workspace.view', 'branches.view', 'industry_workflows.view', 'industry_workflows.manage',
            ], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['role' => $restrictedRole, 'updated_at' => now()]);
        $this->grantBranchScopedIndustryWorkflowAccess($tenant, $workspace, $branch, $owner);

        $restrictedDefinition = $service->definition($workspace, $branch, $owner);
        $this->assertArrayNotHasKey('store_sku', $restrictedDefinition['record_types']['production_batch']['fields']);
        $restrictedPage = $service->pageData($workspace, $branch, $owner);
        $restrictedRow = collect($restrictedPage['items'])->firstWhere('id', (int) $batch->getKey());
        $this->assertNull($restrictedRow['linkedProduct']);
        $this->assertNull($restrictedRow['linkedInventoryLot']);
        $this->assertArrayNotHasKey('store_sku', $restrictedRow['editableDetails']);
        $this->assertFalse(collect($restrictedRow['details'])->contains(
            static fn (array $detail): bool => $detail['key'] === 'store_sku',
        ));

        $safeEdit = $service->updateDetails(
            $workspace, $branch, $updated, $owner,
            ['input_material_reference' => 'BAKERY-INGREDIENT-REF-001'],
            2,
            'industry-workflow.bakery-store-link.hidden-link-preserved.0001',
        );
        $this->assertSame($productId, (int) $safeEdit->linked_product_id);
        $this->assertSame('bakery-fg-store-001', $safeEdit->details['store_sku']);

        try {
            $service->updateDetails(
                $workspace, $branch, $safeEdit, $owner, ['store_sku' => ''], 3,
                'industry-workflow.bakery-store-link.unlink-denied.0001',
            );
            $this->fail('Clearing a canonical Store output link requires operations.view.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('industry_workflow_items', [
                'id' => $batch->getKey(), 'linked_product_id' => $productId, 'revision' => 3,
            ]);
        }
        try {
            $service->updateDetails(
                $workspace, $branch, $safeEdit, $owner, ['store_sku' => 'UNKNOWN-OUTPUT-SKU'], 3,
                'industry-workflow.bakery-store-link.replace-denied.0001',
            );
            $this->fail('Replacing a canonical Store output link requires operations.view.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('industry_workflow_items', [
                'id' => $batch->getKey(), 'linked_product_id' => $productId, 'revision' => 3,
            ]);
        }

        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['role' => $ownerRole, 'updated_at' => now()]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(), 'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId, 'product_id' => $productId, 'quantity' => '48.0000',
        ]);
        $traceabilityTable = 'operations_inventory_traceability_units';
        $lotIdentityColumn = Schema::hasColumn($traceabilityTable, 'lot_code')
            ? 'lot_code'
            : (Schema::hasColumn($traceabilityTable, 'identifier') ? 'identifier' : 'lot_number');

        $this->assertDatabaseHas($traceabilityTable, [
            'id' => $traceUnitId,
            $lotIdentityColumn => 'BAKERY-STORE-LOT-001',
        ]);

        if (Schema::hasColumn($traceabilityTable, 'remaining_quantity')) {
            $this->assertDatabaseHas($traceabilityTable, [
                'id' => $traceUnitId,
                'remaining_quantity' => '38.0000',
            ]);
        }
    }

    public function test_bakery_and_recycling_records_require_operational_evidence_before_release_or_settlement(): void
    {
        [$bakeryOwner, $bakeryTenant, $bakeryWorkspace, $bakeryBranch] = $this->industryWorkspace('industrial.bakery_grains');
        $service = app(WorkspaceIndustryWorkflowService::class);
        $batch = $service->create($bakeryWorkspace, $bakeryBranch, $bakeryOwner, [
            'record_type' => 'production_batch',
            'title' => 'بچ تولید نان روزانه',
            'idempotency_key' => 'industry-workflow.bakery-evidence.batch.0001',
            'details' => [
                'product_name' => 'نان روزانه',
                'planned_quantity' => 100,
                'unit' => 'kg',
            ],
        ]);
        $preparing = $service->transition(
            $bakeryWorkspace,
            $bakeryBranch,
            $batch,
            $bakeryOwner,
            'preparing',
            1,
            'industry-workflow.bakery-evidence.preparing.0001',
        );

        try {
            $service->transition(
                $bakeryWorkspace,
                $bakeryBranch,
                $preparing,
                $bakeryOwner,
                'produced',
                2,
                'industry-workflow.bakery-evidence.produced-missing.0001',
            );
            $this->fail('A bakery batch cannot be marked produced without actual output, waste, lot and production date.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $producedDetails = $service->updateDetails(
            $bakeryWorkspace,
            $bakeryBranch,
            $batch,
            $bakeryOwner,
            [
                'actual_quantity' => 96,
                'waste_quantity' => 4,
                'production_lot' => 'BAKERY-LOT-001',
                'production_date' => '2027-01-15',
                'best_before' => '2027-01-17',
            ],
            2,
            'industry-workflow.bakery-evidence.production-details.0001',
        );
        $produced = $service->transition(
            $bakeryWorkspace,
            $bakeryBranch,
            $producedDetails,
            $bakeryOwner,
            'produced',
            3,
            'industry-workflow.bakery-evidence.produced.0001',
        );
        $qualityHold = $service->transition(
            $bakeryWorkspace,
            $bakeryBranch,
            $produced,
            $bakeryOwner,
            'quality_hold',
            4,
            'industry-workflow.bakery-evidence.quality-hold.0001',
        );

        try {
            $service->transition(
                $bakeryWorkspace,
                $bakeryBranch,
                $qualityHold,
                $bakeryOwner,
                'released',
                5,
                'industry-workflow.bakery-evidence.release-missing-qc.0001',
            );
            $this->fail('A bakery batch cannot be released without a quality-check reference.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $qualityDetails = $service->updateDetails(
            $bakeryWorkspace,
            $bakeryBranch,
            $batch,
            $bakeryOwner,
            ['quality_check_reference' => 'BAKERY-QC-001'],
            5,
            'industry-workflow.bakery-evidence.quality-details.0001',
        );
        $released = $service->transition(
            $bakeryWorkspace,
            $bakeryBranch,
            $qualityDetails,
            $bakeryOwner,
            'released',
            6,
            'industry-workflow.bakery-evidence.released.0001',
        );

        try {
            $service->transition(
                $bakeryWorkspace,
                $bakeryBranch,
                $released,
                $bakeryOwner,
                'sold',
                7,
                'industry-workflow.bakery-evidence.sold-missing.0001',
            );
            $this->fail('A bakery batch cannot be marked sold without a Store sales reference.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $saleDetails = $service->updateDetails(
            $bakeryWorkspace,
            $bakeryBranch,
            $batch,
            $bakeryOwner,
            ['sale_reference' => 'STORE-SALE-BAKERY-001'],
            7,
            'industry-workflow.bakery-evidence.sale-details.0001',
        );
        $sold = $service->transition(
            $bakeryWorkspace,
            $bakeryBranch,
            $saleDetails,
            $bakeryOwner,
            'sold',
            8,
            'industry-workflow.bakery-evidence.sold.0001',
        );
        $this->assertSame('sold', $sold->status);

        try {
            $service->updateDetails(
                $bakeryWorkspace,
                $bakeryBranch,
                $batch,
                $bakeryOwner,
                ['quality_check_reference' => 'POST-SALE-MUTATION'],
                9,
                'industry-workflow.bakery-evidence.after-sale.0001',
            );
            $this->fail('A sold production batch is terminal and must not accept detail changes.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        [$recyclingOwner, $recyclingTenant, $recyclingWorkspace, $recyclingBranch] = $this->industryWorkspace('industrial.recycling');
        $lot = $service->create($recyclingWorkspace, $recyclingBranch, $recyclingOwner, [
            'record_type' => 'material_lot',
            'title' => 'محموله کاغذ قابل‌بازیافت',
            'idempotency_key' => 'industry-workflow.recycling-evidence.lot.0001',
            'details' => [
                'material_group' => 'paper',
                'net_weight' => 250,
                'weight_unit' => 'kg',
            ],
        ]);

        try {
            $service->transition(
                $recyclingWorkspace,
                $recyclingBranch,
                $lot,
                $recyclingOwner,
                'weighed',
                1,
                'industry-workflow.recycling-evidence.weighed-missing.0001',
            );
            $this->fail('A recycling lot needs a weigh-ticket reference before weighing can be confirmed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $weighDetails = $service->updateDetails(
            $recyclingWorkspace,
            $recyclingBranch,
            $lot,
            $recyclingOwner,
            ['weigh_ticket_reference' => 'WEIGH-TICKET-001'],
            1,
            'industry-workflow.recycling-evidence.weigh-details.0001',
        );
        $weighed = $service->transition(
            $recyclingWorkspace,
            $recyclingBranch,
            $weighDetails,
            $recyclingOwner,
            'weighed',
            2,
            'industry-workflow.recycling-evidence.weighed.0001',
        );

        try {
            $service->transition(
                $recyclingWorkspace,
                $recyclingBranch,
                $weighed,
                $recyclingOwner,
                'graded',
                3,
                'industry-workflow.recycling-evidence.graded-missing.0001',
            );
            $this->fail('A recycling lot needs a quality grade before pricing.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $gradeDetails = $service->updateDetails(
            $recyclingWorkspace,
            $recyclingBranch,
            $lot,
            $recyclingOwner,
            ['quality_grade' => 'A'],
            3,
            'industry-workflow.recycling-evidence.grade-details.0001',
        );
        $graded = $service->transition(
            $recyclingWorkspace,
            $recyclingBranch,
            $gradeDetails,
            $recyclingOwner,
            'graded',
            4,
            'industry-workflow.recycling-evidence.graded.0001',
        );

        try {
            $service->transition(
                $recyclingWorkspace,
                $recyclingBranch,
                $graded,
                $recyclingOwner,
                'priced',
                5,
                'industry-workflow.recycling-evidence.priced-missing.0001',
            );
            $this->fail('A recycling lot needs an agreed rate before pricing is confirmed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $rateDetails = $service->updateDetails(
            $recyclingWorkspace,
            $recyclingBranch,
            $lot,
            $recyclingOwner,
            ['agreed_rate' => 3.2],
            5,
            'industry-workflow.recycling-evidence.rate-details.0001',
        );
        $priced = $service->transition(
            $recyclingWorkspace,
            $recyclingBranch,
            $rateDetails,
            $recyclingOwner,
            'priced',
            6,
            'industry-workflow.recycling-evidence.priced.0001',
        );

        try {
            $service->transition(
                $recyclingWorkspace,
                $recyclingBranch,
                $priced,
                $recyclingOwner,
                'settled',
                7,
                'industry-workflow.recycling-evidence.settled-missing.0001',
            );
            $this->fail('A recycling lot requires an external settlement reference and date before closure.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $settlementDetails = $service->updateDetails(
            $recyclingWorkspace,
            $recyclingBranch,
            $lot,
            $recyclingOwner,
            [
                'settlement_reference' => 'EXTERNAL-SETTLEMENT-001',
                'settled_on' => '2027-01-20',
            ],
            7,
            'industry-workflow.recycling-evidence.settlement-details.0001',
        );
        $settled = $service->transition(
            $recyclingWorkspace,
            $recyclingBranch,
            $settlementDetails,
            $recyclingOwner,
            'settled',
            8,
            'industry-workflow.recycling-evidence.settled.0001',
        );
        $this->assertSame('settled', $settled->status);

        try {
            $service->updateDetails(
                $recyclingWorkspace,
                $recyclingBranch,
                $lot,
                $recyclingOwner,
                ['agreed_rate' => 4.5],
                9,
                'industry-workflow.recycling-evidence.after-settlement.0001',
            );
            $this->fail('A settled recycling lot is terminal and must not accept detail changes.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $this->assertDatabaseCount('industry_workflow_items', 2);
        $this->assertDatabaseCount('industry_workflow_events', 18);
    }

    public function test_wood_mdf_store_board_reference_is_branch_scoped_read_only_and_permission_gated(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('industrial.wood_mdf');

        $productId = (int) DB::table('operations_products')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'category_id' => null,
            'sku' => 'WOOD-MDF-BOARD-STORE-001',
            'name' => 'MDF سفید ۱۸ میلی‌متر',
            'type' => 'product',
            'unit' => 'sheet',
            'unit_id' => null,
            'track_inventory' => true,
            'tracking_mode' => 'none',
            'requires_expiry_date' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دیگر کارگاه',
            'code' => 'WOODMDFBR02',
        ]);
        $warehouseId = (int) DB::table('operations_warehouses')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'code' => 'WOOD-MDF-WH-01',
            'name' => 'انبار ورق شعبه',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherWarehouseId = (int) DB::table('operations_warehouses')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $otherBranch->getKey(),
            'code' => 'WOOD-MDF-WH-02',
            'name' => 'انبار ورق شعبه دوم',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('operations_stock_balances')->insert([
            [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'warehouse_id' => $warehouseId,
                'product_id' => $productId,
                'quantity' => '24.0000',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'warehouse_id' => $otherWarehouseId,
                'product_id' => $productId,
                'quantity' => '100.0000',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $service = app(WorkspaceIndustryWorkflowService::class);
        $job = $service->create($workspace, $branch, $owner, [
            'record_type' => 'production_job',
            'title' => 'سفارش کابینت با ورق MDF',
            'idempotency_key' => 'industry-workflow.wood-mdf.store-reference.create.0001',
            'details' => [
                'board_material' => 'MDF سفید ۱۸ میلی‌متر',
                'thickness_mm' => 18,
                'length_mm' => 2440,
                'width_mm' => 1220,
                'sheet_count' => 12,
                'store_sku' => 'wood-mdf-board-store-001',
            ],
        ]);
        $this->assertSame($productId, (int) $job->linked_product_id);

        $page = $service->pageData($workspace, $branch, $owner);
        $row = collect($page['items'])->firstWhere('id', (int) $job->getKey());
        $this->assertSame($productId, (int) $row['linkedProduct']['id']);
        $this->assertSame('WOOD-MDF-BOARD-STORE-001', $row['linkedProduct']['sku']);
        $this->assertSame('sheet', $row['linkedProduct']['unit']);
        $this->assertSame('24.0000', $row['linkedProduct']['branchOnHand']);

        $report = $service->reportExportData($workspace, $branch, $owner);
        $selectedColumns = $report['query']->getQuery()->columns ?? [];
        $this->assertNotContains('details->store_sku as detail_store_sku', $selectedColumns);

        $ownerRole = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->value('role');
        $this->assertNotEmpty($ownerRole);
        $restrictedRole = 'wood.mdf.workflow.without.operations.view';
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $restrictedRole,
            'name' => 'مدیر کارگاه بدون مشاهده عملیات',
            'permissions' => json_encode([
                'workspace.view',
                'branches.view',
                'industry_workflows.view',
                'industry_workflows.manage',
            ], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['role' => $restrictedRole, 'updated_at' => now()]);
        $this->grantBranchScopedIndustryWorkflowAccess($tenant, $workspace, $branch, $owner);

        $restrictedDefinition = $service->definition($workspace, $branch, $owner);
        $this->assertArrayNotHasKey('store_sku', $restrictedDefinition['record_types']['production_job']['fields']);
        $restrictedPage = $service->pageData($workspace, $branch, $owner);
        $restrictedRow = collect($restrictedPage['items'])->firstWhere('id', (int) $job->getKey());
        $this->assertNull($restrictedRow['linkedProduct']);
        $this->assertArrayNotHasKey('store_sku', $restrictedRow['editableDetails']);
        $this->assertFalse(collect($restrictedRow['details'])->contains(
            static fn (array $detail): bool => $detail['key'] === 'store_sku',
        ));

        $safeEdit = $service->updateDetails(
            $workspace,
            $branch,
            $job,
            $owner,
            ['assembly_notes' => 'ملاحظات مونتاژ مستقل از مرجع Store'],
            1,
            'industry-workflow.wood-mdf.store-reference.hidden-preserved.0001',
        );
        $this->assertSame($productId, (int) $safeEdit->linked_product_id);
        $this->assertSame('wood-mdf-board-store-001', $safeEdit->details['store_sku']);

        try {
            $service->updateDetails(
                $workspace,
                $branch,
                $safeEdit,
                $owner,
                ['store_sku' => ''],
                2,
                'industry-workflow.wood-mdf.store-reference.unlink-denied.0001',
            );
            $this->fail('Clearing a canonical Store material link requires operations.view.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('industry_workflow_items', [
                'id' => $job->getKey(),
                'linked_product_id' => $productId,
                'revision' => 2,
            ]);
        }

        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['role' => $ownerRole, 'updated_at' => now()]);

        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '24.0000',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $otherWarehouseId,
            'product_id' => $productId,
            'quantity' => '100.0000',
        ]);
    }

    public function test_wood_mdf_job_requires_order_approval_material_and_quality_evidence_through_delivery(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('industrial.wood_mdf');
        $service = app(WorkspaceIndustryWorkflowService::class);
        $job = $service->create($workspace, $branch, $owner, [
            'record_type' => 'production_job',
            'title' => 'سفارش ساخت کابینت',
            'idempotency_key' => 'industry-workflow.wood-mdf.lifecycle.create.0001',
            'details' => [
                'board_material' => 'MDF',
                'thickness_mm' => 18,
                'length_mm' => 2440,
                'width_mm' => 1220,
                'sheet_count' => 12,
                'material_grade' => 'MR',
            ],
        ]);

        try {
            $service->transition(
                $workspace,
                $branch,
                $job,
                $owner,
                'measured',
                1,
                'industry-workflow.wood-mdf.measured-missing.0001',
            );
            $this->fail('A measured MDF job requires an external work-order reference.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $workOrder = $service->updateDetails(
            $workspace,
            $branch,
            $job,
            $owner,
            ['work_order_reference' => 'WOOD-WORK-ORDER-001'],
            1,
            'industry-workflow.wood-mdf.work-order.0001',
        );
        $measured = $service->transition(
            $workspace,
            $branch,
            $workOrder,
            $owner,
            'measured',
            2,
            'industry-workflow.wood-mdf.measured.0001',
        );

        try {
            $service->transition(
                $workspace,
                $branch,
                $measured,
                $owner,
                'planned',
                3,
                'industry-workflow.wood-mdf.planned-missing.0001',
            );
            $this->fail('Production planning requires a formula reference and estimated waste percentage.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $plannedDetails = $service->updateDetails(
            $workspace,
            $branch,
            $job,
            $owner,
            ['formula_reference' => 'WOOD-FORMULA-001', 'waste_percent' => 8],
            3,
            'industry-workflow.wood-mdf.planning-evidence.0001',
        );
        $planned = $service->transition(
            $workspace,
            $branch,
            $plannedDetails,
            $owner,
            'planned',
            4,
            'industry-workflow.wood-mdf.planned.0001',
        );

        try {
            $service->transition(
                $workspace,
                $branch,
                $planned,
                $owner,
                'quoted',
                5,
                'industry-workflow.wood-mdf.quoted-missing.0001',
            );
            $this->fail('A customer quotation must have a traceable reference.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $quotation = $service->updateDetails(
            $workspace,
            $branch,
            $job,
            $owner,
            ['quotation_reference' => 'WOOD-QUOTE-001'],
            5,
            'industry-workflow.wood-mdf.quotation.0001',
        );
        $quoted = $service->transition(
            $workspace,
            $branch,
            $quotation,
            $owner,
            'quoted',
            6,
            'industry-workflow.wood-mdf.quoted.0001',
        );

        try {
            $service->transition(
                $workspace,
                $branch,
                $quoted,
                $owner,
                'approved',
                7,
                'industry-workflow.wood-mdf.approved-missing.0001',
            );
            $this->fail('Production cannot be approved without customer approval evidence.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $approval = $service->updateDetails(
            $workspace,
            $branch,
            $job,
            $owner,
            ['customer_approval_reference' => 'WOOD-APPROVAL-001'],
            7,
            'industry-workflow.wood-mdf.customer-approval.0001',
        );
        $approved = $service->transition(
            $workspace,
            $branch,
            $approval,
            $owner,
            'approved',
            8,
            'industry-workflow.wood-mdf.approved.0001',
        );

        try {
            $service->transition(
                $workspace,
                $branch,
                $approved,
                $owner,
                'in_production',
                9,
                'industry-workflow.wood-mdf.production-missing.0001',
            );
            $this->fail('Starting production requires a material issue reference from the inventory process.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $materialIssue = $service->updateDetails(
            $workspace,
            $branch,
            $job,
            $owner,
            ['material_issue_reference' => 'INVENTORY-ISSUE-001'],
            9,
            'industry-workflow.wood-mdf.material-issue.0001',
        );
        $inProduction = $service->transition(
            $workspace,
            $branch,
            $materialIssue,
            $owner,
            'in_production',
            10,
            'industry-workflow.wood-mdf.in-production.0001',
        );

        try {
            $service->transition(
                $workspace,
                $branch,
                $inProduction,
                $owner,
                'assembled',
                11,
                'industry-workflow.wood-mdf.assembled-missing.0001',
            );
            $this->fail('Assembly completion requires assembly notes and quality-check evidence.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $assembly = $service->updateDetails(
            $workspace,
            $branch,
            $job,
            $owner,
            [
                'assembly_notes' => 'مونتاژ مطابق سفارش انجام شد',
                'quality_check_reference' => 'WOOD-QC-001',
            ],
            11,
            'industry-workflow.wood-mdf.assembly-evidence.0001',
        );
        $assembled = $service->transition(
            $workspace,
            $branch,
            $assembly,
            $owner,
            'assembled',
            12,
            'industry-workflow.wood-mdf.assembled.0001',
        );

        try {
            $service->transition(
                $workspace,
                $branch,
                $assembled,
                $owner,
                'delivered',
                13,
                'industry-workflow.wood-mdf.delivered-missing.0001',
            );
            $this->fail('Delivery requires a customer handover reference and date.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $handover = $service->updateDetails(
            $workspace,
            $branch,
            $job,
            $owner,
            [
                'delivery_reference' => 'WOOD-HANDOVER-001',
                'delivery_date' => '2027-01-22',
            ],
            13,
            'industry-workflow.wood-mdf.delivery-evidence.0001',
        );
        $delivered = $service->transition(
            $workspace,
            $branch,
            $handover,
            $owner,
            'delivered',
            14,
            'industry-workflow.wood-mdf.delivered.0001',
        );

        $this->assertSame('delivered', $delivered->status);
        $this->assertSame(15, (int) $delivered->revision);
        $this->assertDatabaseCount('industry_workflow_items', 1);
        $this->assertDatabaseCount('industry_workflow_events', 15);

        try {
            $service->updateDetails(
                $workspace,
                $branch,
                $job,
                $owner,
                ['assembly_notes' => 'تغییر پس از تحویل'],
                15,
                'industry-workflow.wood-mdf.after-delivery.0001',
            );
            $this->fail('A delivered MDF job is terminal and must not accept detail changes.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }
    }

    public function test_sports_member_attendance_is_branch_booking_and_membership_scoped_and_privacy_safe(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.sports_facility');
        $service = app(WorkspaceIndustryWorkflowService::class);

        $priorMembership = $service->create($workspace, $branch, $owner, [
            'record_type' => 'membership',
            'title' => 'عضویت فصل گذشته',
            'idempotency_key' => 'industry.sports-attendance.member-prior.0001',
            'details' => [
                'plan_name' => 'عضویت ورزشی',
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
                'member_reference' => 'SPORT-ATTENDANCE-MEMBER-PRIOR-001',
            ],
        ]);
        $priorMembership = $service->transition(
            $workspace,
            $branch,
            $priorMembership,
            $owner,
            'active',
            1,
            'industry.sports-attendance.member-prior-active.0001',
        );
        $priorMembership = $service->transition(
            $workspace,
            $branch,
            $priorMembership,
            $owner,
            'expired',
            2,
            'industry.sports-attendance.member-prior-expired.0001',
        );
        $this->assertSame('expired', $priorMembership->status);

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'membership',
                'title' => 'عضویت با شناسه تکراری',
                'idempotency_key' => 'industry.sports-attendance.member-duplicate-prior.0001',
                'details' => [
                    'plan_name' => 'عضویت ورزشی',
                    'start_date' => '2027-01-01',
                    'end_date' => '2027-12-31',
                    'member_reference' => 'SPORT-ATTENDANCE-MEMBER-PRIOR-001',
                ],
            ]);
            $this->fail('A renewed membership must use a new branch-unique membership reference.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.member_reference', $exception->errors());
        }

        $membership = $service->create($workspace, $branch, $owner, [
            'record_type' => 'membership',
            'title' => 'عضویت سالانه',
            'idempotency_key' => 'industry.sports-attendance.member.0001',
            'details' => [
                'plan_name' => 'عضویت ورزشی',
                'start_date' => '2027-01-01',
                'end_date' => '2027-12-31',
                'member_reference' => 'SPORT-ATTENDANCE-MEMBER-001',
            ],
        ]);
        $activeMembership = $service->transition(
            $workspace,
            $branch,
            $membership,
            $owner,
            'active',
            1,
            'industry.sports-attendance.member-active.0001',
        );
        $this->assertSame('active', $activeMembership->status);

        $booking = $service->create($workspace, $branch, $owner, [
            'record_type' => 'facility_booking',
            'title' => 'رزرو کلاس ورزشی',
            'idempotency_key' => 'industry.sports-attendance.booking.0001',
            'details' => [
                'facility_name' => 'سالن اصلی',
                'instructor_name' => 'مربی نمونه',
                'capacity' => 2,
                'scheduled_at' => '2027-01-20 10:00:00',
                'duration_minutes' => 60,
                'booking_reference' => 'SPORT-ATTENDANCE-BOOKING-001',
                'attendance_reference' => 'SPORT-ATTENDANCE-SESSION-001',
            ],
        ]);
        $confirmed = $service->transition(
            $workspace,
            $branch,
            $booking,
            $owner,
            'confirmed',
            1,
            'industry.sports-attendance.booking-confirmed.0001',
        );
        $checkedIn = $service->transition(
            $workspace,
            $branch,
            $confirmed,
            $owner,
            'checked_in',
            2,
            'industry.sports-attendance.booking-checked-in.0001',
        );
        $this->assertSame('checked_in', $checkedIn->status);

        $attendanceData = [
            'record_type' => 'attendance_entry',
            'idempotency_key' => 'industry.sports-attendance.entry.0001',
            'details' => [
                'booking_reference' => 'SPORT-ATTENDANCE-BOOKING-001',
                'member_reference' => 'SPORT-ATTENDANCE-MEMBER-001',
                'attendance_date' => '2027-01-20',
                'attendance_result' => 'present',
            ],
        ];
        $membershipCreateLookupCount = 0;
        $membershipCreateLookupSql = '';
        $membershipCreateLookupBindings = [];
        $observeMembershipCreateLookup = true;
        DB::listen(static function ($query) use (
            &$membershipCreateLookupCount,
            &$membershipCreateLookupSql,
            &$membershipCreateLookupBindings,
            &$observeMembershipCreateLookup,
        ): void {
            if (
                ! $observeMembershipCreateLookup
                || ! str_contains($query->sql, 'industry_workflow_items')
                || ! in_array('sports_facility', $query->bindings, true)
                || ! in_array('membership', $query->bindings, true)
            ) {
                return;
            }

            $membershipCreateLookupCount++;
            $membershipCreateLookupSql = $query->sql;
            $membershipCreateLookupBindings = $query->bindings;
        });
        $attendance = $service->create($workspace, $branch, $owner, $attendanceData);
        $observeMembershipCreateLookup = false;

        $this->assertSame(1, $membershipCreateLookupCount, 'Attendance capture should perform one member lookup.');
        $this->assertStringContainsString('member_reference', $membershipCreateLookupSql);
        $this->assertContains('sport-attendance-member-001', $membershipCreateLookupBindings);

        $this->assertSame('attendance_entry', $attendance->record_type);
        $this->assertSame('recorded', $attendance->status);
        $this->assertSame('ثبت حضور ورزشی', $attendance->title);
        $this->assertNull($attendance->contact_name);
        $this->assertNull($attendance->contact_phone);
        $this->assertSame('SPORT-ATTENDANCE-MEMBER-001', $attendance->details['member_reference']);

        $secondMembership = $service->create($workspace, $branch, $owner, [
            'record_type' => 'membership',
            'title' => 'عضویت دوم',
            'idempotency_key' => 'industry.sports-attendance.member-second.0001',
            'details' => [
                'plan_name' => 'عضویت ورزشی',
                'start_date' => '2027-01-01',
                'end_date' => '2027-12-31',
                'member_reference' => 'SPORT-ATTENDANCE-MEMBER-003',
            ],
        ]);
        $secondActiveMembership = $service->transition(
            $workspace,
            $branch,
            $secondMembership,
            $owner,
            'active',
            1,
            'industry.sports-attendance.member-second-active.0001',
        );
        $this->assertSame('active', $secondActiveMembership->status);

        $secondAttendance = $service->create($workspace, $branch, $owner, [
            'record_type' => 'attendance_entry',
            'idempotency_key' => 'industry.sports-attendance.entry-second.0001',
            'details' => [
                ...$attendanceData['details'],
                'member_reference' => 'SPORT-ATTENDANCE-MEMBER-003',
                'attendance_result' => 'late',
            ],
        ]);
        $this->assertSame('recorded', $secondAttendance->status);

        try {
            $service->create($workspace, $branch, $owner, [
                ...$attendanceData,
                'idempotency_key' => 'industry.sports-attendance.entry-duplicate.0001',
            ]);
            $this->fail('The same member must not be checked in twice for one booking.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.member_reference', $exception->errors());
        }

        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه ورزشی دوم',
            'code' => 'SPORT-ATTENDANCE-BR02',
        ]);
        $otherBranchBooking = $service->create($workspace, $otherBranch, $owner, [
            'record_type' => 'facility_booking',
            'title' => 'رزرو شعبه دوم',
            'idempotency_key' => 'industry.sports-attendance.other-branch-booking.0001',
            'details' => [
                'facility_name' => 'سالن شعبه دوم',
                'scheduled_at' => '2027-01-20 10:00:00',
                'duration_minutes' => 60,
                'booking_reference' => 'SPORT-ATTENDANCE-OTHER-BRANCH-BOOKING',
                'attendance_reference' => 'SPORT-ATTENDANCE-OTHER-BRANCH-SESSION',
            ],
        ]);
        $otherBranchConfirmed = $service->transition(
            $workspace,
            $otherBranch,
            $otherBranchBooking,
            $owner,
            'confirmed',
            1,
            'industry.sports-attendance.other-branch-confirmed.0001',
        );
        $service->transition(
            $workspace,
            $otherBranch,
            $otherBranchConfirmed,
            $owner,
            'checked_in',
            2,
            'industry.sports-attendance.other-branch-checked-in.0001',
        );

        try {
            $service->create($workspace, $branch, $owner, [
                ...$attendanceData,
                'idempotency_key' => 'industry.sports-attendance.entry-other-branch-booking.0001',
                'details' => [
                    ...$attendanceData['details'],
                    'booking_reference' => 'SPORT-ATTENDANCE-OTHER-BRANCH-BOOKING',
                ],
            ]);
            $this->fail('An attendance entry must not link to a booking from another branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.booking_reference', $exception->errors());
        }

        $outOfRangeMembership = $service->create($workspace, $branch, $owner, [
            'record_type' => 'membership',
            'title' => 'عضویت با شروع دیرتر',
            'idempotency_key' => 'industry.sports-attendance.member-late-start.0001',
            'details' => [
                'plan_name' => 'عضویت ورزشی',
                'start_date' => '2027-01-21',
                'end_date' => '2027-12-31',
                'member_reference' => 'SPORT-ATTENDANCE-MEMBER-002',
            ],
        ]);
        $service->transition(
            $workspace,
            $branch,
            $outOfRangeMembership,
            $owner,
            'active',
            1,
            'industry.sports-attendance.member-late-start-active.0001',
        );

        try {
            $service->create($workspace, $branch, $owner, [
                ...$attendanceData,
                'idempotency_key' => 'industry.sports-attendance.entry-before-membership.0001',
                'details' => [
                    ...$attendanceData['details'],
                    'member_reference' => 'SPORT-ATTENDANCE-MEMBER-002',
                ],
            ]);
            $this->fail('Attendance cannot be recorded outside the membership validity dates.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.attendance_date', $exception->errors());
        }

        try {
            $service->create($workspace, $branch, $owner, [
                ...$attendanceData,
                'idempotency_key' => 'industry.sports-attendance.entry-spoofed-contact.0001',
                'title' => 'نام عضو',
                'contact_name' => 'نام واقعی',
                'contact_phone' => '+989120000000',
            ]);
            $this->fail('Attendance entries must not accept personal names, phone numbers or user-supplied titles.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('title', $exception->errors());
            $this->assertArrayHasKey('contact_name', $exception->errors());
            $this->assertArrayHasKey('contact_phone', $exception->errors());
        }

        $exportFields = IndustryWorkflowCatalog::reportExportFields('sports_facility', 'attendance_entry');
        $this->assertArrayHasKey('booking_reference', $exportFields);
        $this->assertArrayHasKey('attendance_date', $exportFields);
        $this->assertArrayHasKey('attendance_result', $exportFields);
        $this->assertArrayNotHasKey('member_reference', $exportFields);

        $csvResponse = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-workflows.reports.export', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]));
        $csvResponse->assertOk();
        $this->assertPrivateNoStoreHeaders($csvResponse);
        $csv = $csvResponse->streamedContent();
        app(CurrentTenant::class)->set($tenant);
        $this->assertStringContainsString('SPORT-ATTENDANCE-BOOKING-001', $csv);
        $this->assertStringContainsString('2027-01-20', $csv);
        $this->assertStringContainsString('present', $csv);
        $this->assertStringContainsString('late', $csv);
        $this->assertStringNotContainsString('SPORT-ATTENDANCE-MEMBER-001', $csv);
        $this->assertStringNotContainsString('SPORT-ATTENDANCE-MEMBER-003', $csv);
        $this->assertStringNotContainsString('+989120000000', $csv);

        $suspendedMembership = $service->transition(
            $workspace,
            $branch,
            $activeMembership,
            $owner,
            'suspended',
            2,
            'industry.sports-attendance.member-suspended-after-checkin.0001',
        );

        try {
            $service->transition(
                $workspace,
                $branch,
                $checkedIn,
                $owner,
                'completed',
                3,
                'industry.sports-attendance.booking-completed-while-suspended.0001',
            );
            $this->fail('A checked-in booking must not complete while its attendance membership is suspended.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $reactivatedMembership = $service->transition(
            $workspace,
            $branch,
            $suspendedMembership,
            $owner,
            'active',
            3,
            'industry.sports-attendance.member-reactivated-before-completion.0001',
        );
        $this->assertSame('active', $reactivatedMembership->status);

        $membershipLookupCount = 0;
        $membershipLookupBindings = [];
        $observeMembershipLookups = true;
        DB::listen(static function ($query) use (&$membershipLookupCount, &$membershipLookupBindings, &$observeMembershipLookups): void {
            if (
                ! $observeMembershipLookups
                || ! str_contains($query->sql, 'industry_workflow_items')
                || ! in_array('sports_facility', $query->bindings, true)
                || ! in_array('membership', $query->bindings, true)
            ) {
                return;
            }

            $membershipLookupCount++;
            $membershipLookupBindings = $query->bindings;
        });

        $completedBooking = $service->transition(
            $workspace,
            $branch,
            $checkedIn,
            $owner,
            'completed',
            3,
            'industry.sports-attendance.booking-completed.0001',
        );
        $observeMembershipLookups = false;
        $this->assertSame(1, $membershipLookupCount, 'Membership records should be loaded once per booking completion.');
        $this->assertContains('sport-attendance-member-001', $membershipLookupBindings);
        $this->assertContains('sport-attendance-member-003', $membershipLookupBindings);
        $this->assertNotContains('sport-attendance-member-002', $membershipLookupBindings, 'Unrelated branch memberships must not be loaded.');
        $this->assertSame('completed', $completedBooking->status);
    }

    public function test_sports_medical_and_beauty_workflows_require_their_operational_evidence(): void
    {
        $service = app(WorkspaceIndustryWorkflowService::class);

        [$sportOwner, $sportTenant, $sportWorkspace, $sportBranch] = $this->industryWorkspace('commercial.sports_facility');
        $membership = $service->create($sportWorkspace, $sportBranch, $sportOwner, [
            'record_type' => 'membership',
            'title' => 'عضویت فصل جدید',
            'idempotency_key' => 'industry-workflow.sport-evidence.membership.0001',
            'details' => [
                'plan_name' => 'عضویت سالانه',
                'start_date' => '2027-01-01',
                'end_date' => '2027-12-31',
                'sessions_included' => 24,
            ],
        ]);

        try {
            $service->transition(
                $sportWorkspace,
                $sportBranch,
                $membership,
                $sportOwner,
                'active',
                1,
                'industry-workflow.sport-evidence.membership-active-missing.0001',
            );
            $this->fail('A sports membership cannot be activated without a member reference.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $membershipDetails = $service->updateDetails(
            $sportWorkspace,
            $sportBranch,
            $membership,
            $sportOwner,
            ['member_reference' => 'SPORT-MEMBER-001'],
            1,
            'industry-workflow.sport-evidence.member-reference.0001',
        );
        $activeMembership = $service->transition(
            $sportWorkspace,
            $sportBranch,
            $membershipDetails,
            $sportOwner,
            'active',
            2,
            'industry-workflow.sport-evidence.membership-active.0001',
        );
        $this->assertSame('active', $activeMembership->status);

        try {
            $service->create($sportWorkspace, $sportBranch, $sportOwner, [
                'record_type' => 'membership',
                'title' => 'شناسه عضویت تکراری',
                'idempotency_key' => 'industry-workflow.sport-evidence.membership-duplicate-case.0001',
                'details' => [
                    'plan_name' => 'عضویت تکراری',
                    'start_date' => '2027-01-01',
                    'end_date' => '2027-12-31',
                    'member_reference' => 'sport-member-001',
                ],
            ]);
            $this->fail('Sports membership references must be unique without regard to letter case.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.member_reference', $exception->errors());
        }

        $booking = $service->create($sportWorkspace, $sportBranch, $sportOwner, [
            'record_type' => 'facility_booking',
            'title' => 'رزرو کلاس گروهی',
            'idempotency_key' => 'industry-workflow.sport-evidence.booking.0001',
            'details' => [
                'facility_name' => 'سالن شماره یک',
                'instructor_name' => 'مربی نمونه',
                'capacity' => 1,
                'scheduled_at' => '2027-01-20 10:00:00',
                'duration_minutes' => 60,
            ],
        ]);

        try {
            $service->transition(
                $sportWorkspace,
                $sportBranch,
                $booking,
                $sportOwner,
                'confirmed',
                1,
                'industry-workflow.sport-evidence.booking-confirm-missing.0001',
            );
            $this->fail('A facility booking requires a booking reference before confirmation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $bookingDetails = $service->updateDetails(
            $sportWorkspace,
            $sportBranch,
            $booking,
            $sportOwner,
            ['booking_reference' => 'SPORT-BOOKING-001'],
            1,
            'industry-workflow.sport-evidence.booking-reference.0001',
        );
        $confirmedBooking = $service->transition(
            $sportWorkspace,
            $sportBranch,
            $bookingDetails,
            $sportOwner,
            'confirmed',
            2,
            'industry-workflow.sport-evidence.booking-confirmed.0001',
        );

        try {
            $service->create($sportWorkspace, $sportBranch, $sportOwner, [
                'record_type' => 'facility_booking',
                'title' => 'رزرو با مرجع تکراری',
                'idempotency_key' => 'industry-workflow.sport-evidence.booking-duplicate-case.0001',
                'details' => [
                    'facility_name' => 'سالن شماره دو',
                    'instructor_name' => 'مربی دوم',
                    'capacity' => 1,
                    'scheduled_at' => '2027-01-20 12:00:00',
                    'duration_minutes' => 60,
                    'booking_reference' => 'sport-booking-001',
                ],
            ]);
            $this->fail('Sports booking references must be unique without regard to letter case.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.booking_reference', $exception->errors());
        }

        $checkedInBooking = $service->transition(
            $sportWorkspace,
            $sportBranch,
            $confirmedBooking,
            $sportOwner,
            'checked_in',
            3,
            'industry-workflow.sport-evidence.booking-checked-in.0001',
        );

        try {
            $service->transition(
                $sportWorkspace,
                $sportBranch,
                $checkedInBooking,
                $sportOwner,
                'completed',
                4,
                'industry-workflow.sport-evidence.booking-complete-without-entries.0001',
            );
            $this->fail('A checked-in sports booking cannot be completed before actual attendance is recorded.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $attendance = $service->create($sportWorkspace, $sportBranch, $sportOwner, [
            'record_type' => 'attendance_entry',
            'idempotency_key' => 'industry-workflow.sport-evidence.attendance-entry.0001',
            'details' => [
                'booking_reference' => 'SPORT-BOOKING-001',
                'member_reference' => 'SPORT-MEMBER-001',
                'attendance_date' => '2027-01-20',
                'attendance_result' => 'present',
            ],
        ]);
        $this->assertSame('ثبت حضور ورزشی', $attendance->title);
        $this->assertSame('recorded', $attendance->status);

        try {
            $service->create($sportWorkspace, $sportBranch, $sportOwner, [
                'record_type' => 'attendance_entry',
                'idempotency_key' => 'industry-workflow.sport-evidence.attendance-entry-duplicate.0001',
                'details' => [
                    'booking_reference' => 'sport-booking-001',
                    'member_reference' => 'sport-member-001',
                    'attendance_date' => '2027-01-20',
                    'attendance_result' => 'late',
                ],
            ]);
            $this->fail('A member may have only one attendance entry for the same booking.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.member_reference', $exception->errors());
        }

        $secondMembership = $service->create($sportWorkspace, $sportBranch, $sportOwner, [
            'record_type' => 'membership',
            'title' => 'عضویت دوم',
            'idempotency_key' => 'industry-workflow.sport-evidence.membership.0002',
            'details' => [
                'plan_name' => 'عضویت روزانه',
                'start_date' => '2027-01-01',
                'end_date' => '2027-12-31',
                'member_reference' => 'SPORT-MEMBER-002',
            ],
        ]);
        $secondActiveMembership = $service->transition(
            $sportWorkspace,
            $sportBranch,
            $secondMembership,
            $sportOwner,
            'active',
            1,
            'industry-workflow.sport-evidence.membership-second-active.0001',
        );
        $this->assertSame('active', $secondActiveMembership->status);

        try {
            $service->create($sportWorkspace, $sportBranch, $sportOwner, [
                'record_type' => 'attendance_entry',
                'idempotency_key' => 'industry-workflow.sport-evidence.attendance-entry-over-capacity.0001',
                'details' => [
                    'booking_reference' => 'SPORT-BOOKING-001',
                    'member_reference' => 'SPORT-MEMBER-002',
                    'attendance_date' => '2027-01-20',
                    'attendance_result' => 'present',
                ],
            ]);
            $this->fail('Attendance entries cannot exceed the booking capacity.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.booking_reference', $exception->errors());
        }

        $unrelatedBooking = $service->create($sportWorkspace, $sportBranch, $sportOwner, [
            'record_type' => 'facility_booking',
            'title' => 'رزرو خارج از فیلتر گزارش',
            'idempotency_key' => 'industry-workflow.sport-evidence.booking-unrelated.0001',
            'details' => [
                'facility_name' => 'سالن مستقل',
                'instructor_name' => 'مربی مستقل',
                'capacity' => 1,
                'scheduled_at' => '2027-01-21 10:00:00',
                'duration_minutes' => 60,
            ],
        ]);
        $unrelatedBooking = $service->updateDetails(
            $sportWorkspace,
            $sportBranch,
            $unrelatedBooking,
            $sportOwner,
            ['booking_reference' => 'SPORT-BOOKING-UNRELATED-001'],
            1,
            'industry-workflow.sport-evidence.booking-unrelated-reference.0001',
        );
        $unrelatedBooking = $service->transition(
            $sportWorkspace,
            $sportBranch,
            $unrelatedBooking,
            $sportOwner,
            'confirmed',
            2,
            'industry-workflow.sport-evidence.booking-unrelated-confirmed.0001',
        );
        $unrelatedBooking = $service->transition(
            $sportWorkspace,
            $sportBranch,
            $unrelatedBooking,
            $sportOwner,
            'checked_in',
            3,
            'industry-workflow.sport-evidence.booking-unrelated-checked-in.0001',
        );
        $service->create($sportWorkspace, $sportBranch, $sportOwner, [
            'record_type' => 'attendance_entry',
            'idempotency_key' => 'industry-workflow.sport-evidence.attendance-unrelated.0001',
            'details' => [
                'booking_reference' => 'SPORT-BOOKING-UNRELATED-001',
                'member_reference' => 'SPORT-MEMBER-002',
                'attendance_date' => '2027-01-21',
                'attendance_result' => 'late',
            ],
        ]);

        $attendanceSummaryQueryCount = 0;
        $attendanceSummarySql = '';
        $attendanceSummaryBindings = [];
        $captureAttendanceSummary = true;
        DB::listen(static function ($query) use (
            &$attendanceSummaryQueryCount,
            &$attendanceSummarySql,
            &$attendanceSummaryBindings,
            &$captureAttendanceSummary,
        ): void {
            if (
                ! $captureAttendanceSummary
                || ! str_contains($query->sql, 'industry_workflow_items')
                || ! str_contains($query->sql, 'booking_reference')
                || ! in_array('attendance_entry', $query->bindings, true)
                || ! in_array('recorded', $query->bindings, true)
            ) {
                return;
            }

            $attendanceSummaryQueryCount++;
            $attendanceSummarySql = $query->sql;
            $attendanceSummaryBindings = $query->bindings;
        });

        $attendancePage = $service->pageData($sportWorkspace, $sportBranch, $sportOwner, [
            'q' => 'رزرو کلاس گروهی',
        ]);
        $captureAttendanceSummary = false;

        $this->assertSame(1, $attendanceSummaryQueryCount);
        $this->assertContains('sport-booking-001', $attendanceSummaryBindings);
        $this->assertNotContains('sport-booking-unrelated-001', $attendanceSummaryBindings);
        $this->assertStringContainsString(
            DB::connection()->getDriverName() === 'mysql' ? 'JSON_EXTRACT' : 'json_extract',
            $attendanceSummarySql,
        );
        $this->assertStringContainsString(' IN ', strtoupper($attendanceSummarySql));
        $this->assertStringNotContainsString('member_reference', $attendanceSummarySql);
        $this->assertStringNotContainsString('contact_phone', $attendanceSummarySql);

        $bookingRow = collect($attendancePage['items'])->firstWhere('id', (int) $confirmedBooking->getKey());
        $this->assertNotNull($bookingRow);
        $this->assertFalse($bookingRow['attendanceSummary']['limited']);
        $this->assertSame(1, $bookingRow['attendanceSummary']['total']);
        $this->assertSame(1, $bookingRow['attendanceSummary']['present']);
        $this->assertSame(0, $bookingRow['attendanceSummary']['late']);
        $this->assertSame(1, $bookingRow['attendanceSummary']['capacity']);
        $this->assertSame(0, $bookingRow['attendanceSummary']['remainingCapacity']);
        $this->assertFalse($bookingRow['attendanceSummary']['overCapacity']);
        $this->assertStringNotContainsString(
            'SPORT-MEMBER-001',
            json_encode($bookingRow['attendanceSummary'], JSON_THROW_ON_ERROR),
        );

        try {
            $service->updateDetails(
                $sportWorkspace,
                $sportBranch,
                $checkedInBooking,
                $sportOwner,
                ['instructor_name' => 'مربی جایگزین'],
                4,
                'industry-workflow.sport-evidence.booking-edit-after-attendance.0001',
            );
            $this->fail('Booking details cannot change after member attendance has been recorded.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        try {
            $service->updateDetails(
                $sportWorkspace,
                $sportBranch,
                $activeMembership,
                $sportOwner,
                ['end_date' => '2027-01-19'],
                3,
                'industry-workflow.sport-evidence.membership-shorten-after-attendance.0001',
            );
            $this->fail('Membership validity cannot be shortened to invalidate recorded attendance.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $expiredMembership = $service->transition(
            $sportWorkspace,
            $sportBranch,
            $activeMembership,
            $sportOwner,
            'expired',
            3,
            'industry-workflow.sport-evidence.membership-expired-after-attendance.0001',
        );
        $this->assertSame('expired', $expiredMembership->status);

        $completedBooking = $service->transition(
            $sportWorkspace,
            $sportBranch,
            $checkedInBooking,
            $sportOwner,
            'completed',
            4,
            'industry-workflow.sport-evidence.booking-completed.0001',
        );
        $this->assertSame('completed', $completedBooking->status);

        [$medicalOwner, $medicalTenant, $medicalWorkspace, $medicalBranch] = $this->industryWorkspace('commercial.medical_practice');
        $appointment = $service->create($medicalWorkspace, $medicalBranch, $medicalOwner, [
            'record_type' => 'appointment',
            'idempotency_key' => 'industry-workflow.medical-evidence.appointment.0001',
            'details' => [
                'patient_reference' => '1f48be8e-6b13-4f90-bd65-bb20750c8f11',
                'practitioner' => 'ارائه‌دهنده نمونه',
                'appointment_type' => 'اداری',
                'scheduled_at' => '2027-01-20 11:00:00',
                'duration_minutes' => 20,
            ],
        ]);

        try {
            $service->transition(
                $medicalWorkspace,
                $medicalBranch,
                $appointment,
                $medicalOwner,
                'confirmed',
                1,
                'industry-workflow.medical-evidence.confirm-missing.0001',
            );
            $this->fail('A medical administrative appointment requires a confirmation reference.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $medicalConfirmation = $service->updateDetails(
            $medicalWorkspace,
            $medicalBranch,
            $appointment,
            $medicalOwner,
            ['confirmation_reference' => 'MEDICAL-CONFIRM-001'],
            1,
            'industry-workflow.medical-evidence.confirmation.0001',
        );
        $confirmedAppointment = $service->transition(
            $medicalWorkspace,
            $medicalBranch,
            $medicalConfirmation,
            $medicalOwner,
            'confirmed',
            2,
            'industry-workflow.medical-evidence.confirmed.0001',
        );

        try {
            $service->transition(
                $medicalWorkspace,
                $medicalBranch,
                $confirmedAppointment,
                $medicalOwner,
                'checked_in',
                3,
                'industry-workflow.medical-evidence.checkin-missing.0001',
            );
            $this->fail('Medical appointment check-in requires an administrative attendance reference.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $medicalAttendance = $service->updateDetails(
            $medicalWorkspace,
            $medicalBranch,
            $appointment,
            $medicalOwner,
            ['attendance_reference' => 'MEDICAL-ATTENDANCE-001'],
            3,
            'industry-workflow.medical-evidence.attendance.0001',
        );
        $checkedInAppointment = $service->transition(
            $medicalWorkspace,
            $medicalBranch,
            $medicalAttendance,
            $medicalOwner,
            'checked_in',
            4,
            'industry-workflow.medical-evidence.checked-in.0001',
        );
        $completedAppointment = $service->transition(
            $medicalWorkspace,
            $medicalBranch,
            $checkedInAppointment,
            $medicalOwner,
            'completed',
            5,
            'industry-workflow.medical-evidence.completed.0001',
        );
        $this->assertSame('completed', $completedAppointment->status);
        $this->assertSame('نوبت اداری', $completedAppointment->title);
        $this->assertNull($completedAppointment->contact_name);
        $this->assertNull($completedAppointment->contact_phone);

        [$beautyOwner, $beautyTenant, $beautyWorkspace, $beautyBranch] = $this->industryWorkspace('commercial.beauty_clinic');
        $beautyAppointment = $service->create($beautyWorkspace, $beautyBranch, $beautyOwner, [
            'record_type' => 'appointment',
            'title' => 'رزرو خدمت زیبایی',
            'idempotency_key' => 'industry-workflow.beauty-evidence.appointment.0001',
            'details' => [
                'service_name' => 'خدمت نمونه',
                'specialist_name' => 'کارشناس نمونه',
                'room_name' => 'اتاق شماره یک',
                'scheduled_at' => '2027-01-20 12:00:00',
                'duration_minutes' => 45,
            ],
        ]);
        $beautyConfirmed = $service->transition(
            $beautyWorkspace,
            $beautyBranch,
            $beautyAppointment,
            $beautyOwner,
            'confirmed',
            1,
            'industry-workflow.beauty-evidence.confirmed.0001',
        );
        $beautyCheckedIn = $service->transition(
            $beautyWorkspace,
            $beautyBranch,
            $beautyConfirmed,
            $beautyOwner,
            'checked_in',
            2,
            'industry-workflow.beauty-evidence.checked-in.0001',
        );

        try {
            $service->transition(
                $beautyWorkspace,
                $beautyBranch,
                $beautyCheckedIn,
                $beautyOwner,
                'in_service',
                3,
                'industry-workflow.beauty-evidence.in-service-missing.0001',
            );
            $this->fail('A beauty-clinic service cannot start without a consent reference.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $consent = $service->updateDetails(
            $beautyWorkspace,
            $beautyBranch,
            $beautyAppointment,
            $beautyOwner,
            ['consent_reference' => 'BEAUTY-CONSENT-001'],
            3,
            'industry-workflow.beauty-evidence.consent.0001',
        );
        $inService = $service->transition(
            $beautyWorkspace,
            $beautyBranch,
            $consent,
            $beautyOwner,
            'in_service',
            4,
            'industry-workflow.beauty-evidence.in-service.0001',
        );

        try {
            $service->transition(
                $beautyWorkspace,
                $beautyBranch,
                $inService,
                $beautyOwner,
                'completed',
                5,
                'industry-workflow.beauty-evidence.completed-missing.0001',
            );
            $this->fail('A beauty-clinic service requires completion evidence.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $completion = $service->updateDetails(
            $beautyWorkspace,
            $beautyBranch,
            $beautyAppointment,
            $beautyOwner,
            ['service_completion_reference' => 'BEAUTY-COMPLETION-001'],
            5,
            'industry-workflow.beauty-evidence.completion.0001',
        );
        $completedBeauty = $service->transition(
            $beautyWorkspace,
            $beautyBranch,
            $completion,
            $beautyOwner,
            'completed',
            6,
            'industry-workflow.beauty-evidence.completed.0001',
        );
        $this->assertSame('completed', $completedBeauty->status);
        $this->assertDatabaseCount('industry_workflow_items', 8);
        $this->assertDatabaseCount('industry_workflow_events', 30);
    }

    public function test_specialist_workflow_read_model_filters_and_paginates_without_searching_private_details(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.auto_service');
        $service = app(WorkspaceIndustryWorkflowService::class);

        for ($index = 1; $index <= 26; $index++) {
            $data = $this->autoServiceCaseData(
                'industry-workflow.read-model-pagination.'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
            );
            $data['title'] = 'Searchable service order '.str_pad((string) $index, 4, '0', STR_PAD_LEFT);
            $data['details']['service_summary'] = 'Private detail token '.str_pad((string) $index, 4, '0', STR_PAD_LEFT);
            $service->create($workspace, $branch, $owner, $data);
        }

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-workflows.show', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
                'q' => 'Searchable service order',
                'record_type' => 'service_order',
                'status' => 'received',
                'page' => 2,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/industry-workflows/index')
                ->where('filters.q', 'Searchable service order')
                ->where('filters.record_type', 'service_order')
                ->where('filters.status', 'received')
                ->where('pagination.currentPage', 2)
                ->where('pagination.lastPage', 2)
                ->where('pagination.perPage', 25)
                ->where('pagination.total', 26)
                ->where('pagination.from', 26)
                ->where('pagination.to', 26)
                ->has('items', 1)
                ->where('items.0.title', 'Searchable service order 0001')
            );

        app(CurrentTenant::class)->set($tenant);

        $firstRecord = IndustryWorkflowItem::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('title', 'Searchable service order 0001')
            ->firstOrFail();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-workflows.show', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
                'q' => $firstRecord->reference,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('pagination.total', 1)
                ->has('items', 1)
                ->where('items.0.reference', $firstRecord->reference)
            );

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-workflows.show', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
                'q' => 'Private detail token 0001',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('pagination.total', 0)
                ->has('items', 0)
            );

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-workflows.show', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
                'record_type' => 'policy_record',
            ]))
            ->assertRedirect()
            ->assertSessionHasErrors('record_type');
    }

    public function test_creation_idempotency_key_cannot_replay_an_item_across_branches(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.auto_service');
        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم',
            'code' => 'BRANCH-SECOND',
            'is_main' => false,
        ]);

        $data = $this->autoServiceCaseData('industry-workflow.cross-branch-idempotency.0001');
        $first = app(WorkspaceIndustryWorkflowService::class)->create(
            $workspace,
            $branch,
            $owner,
            $data,
        );

        try {
            app(WorkspaceIndustryWorkflowService::class)->create(
                $workspace,
                $otherBranch,
                $owner,
                $data,
            );
            $this->fail('A create idempotency key must be bound to the branch where the first record was created.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $this->assertDatabaseCount('industry_workflow_items', 1);
        $this->assertDatabaseCount('industry_workflow_events', 1);
        $this->assertDatabaseHas('industry_workflow_items', [
            'id' => $first->getKey(),
            'branch_id' => $branch->getKey(),
            'status' => 'received',
        ]);
    }

    public function test_transition_idempotency_key_cannot_replay_against_another_item(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.auto_service');
        $service = app(WorkspaceIndustryWorkflowService::class);
        $first = $service->create(
            $workspace,
            $branch,
            $owner,
            $this->autoServiceCaseData('industry-workflow.first-item.0001'),
        );
        $secondData = $this->autoServiceCaseData('industry-workflow.second-item.0001');
        $secondData['title'] = 'سرویس دوم';
        $second = $service->create($workspace, $branch, $owner, $secondData);

        $key = 'industry-workflow.transition.cross-item.0001';
        $service->transition($workspace, $branch, $first, $owner, 'inspection', 1, $key, 'بازبینی');
        try {
            $service->transition($workspace, $branch, $second, $owner, 'inspection', 1, $key, 'بازبینی');
            $this->fail('A transition idempotency key must be bound to its workflow item.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $this->assertDatabaseHas('industry_workflow_items', [
            'id' => $first->getKey(),
            'status' => 'inspection',
            'revision' => 2,
        ]);
        $this->assertDatabaseHas('industry_workflow_items', [
            'id' => $second->getKey(),
            'status' => 'received',
            'revision' => 1,
        ]);
        $this->assertDatabaseCount('industry_workflow_items', 2);
        $this->assertDatabaseCount('industry_workflow_events', 3);
    }

    public function test_workspace_member_can_view_but_cannot_create_specialist_workflow_items(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.auto_service');
        $member = User::factory()->create();

        $tenant->users()->attach($member->getKey(), ['role' => 'member', 'status' => 'active']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        app(CurrentTenant::class)->set($tenant);
        app(ManageBranchMembers::class)->add($branch, $owner, (int) $member->getKey(), 'employee');
        $item = app(WorkspaceIndustryWorkflowService::class)->create(
            $workspace,
            $branch,
            $owner,
            $this->autoServiceCaseData('industry-workflow.read-only-owner-item.0001'),
        );

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-workflows.show', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/industry-workflows/index')
                ->where('canManage', false)
                ->where('items.0.editableDetails', [])
            );

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('workspaces.industry-workflows.items.update-details', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
                'item' => $item->getKey(),
            ]), [
                'revision' => 1,
                'idempotency_key' => 'industry-workflow.read-only-member.update.0001',
                'details' => ['inspection_summary' => 'تغییر غیرمجاز'],
            ])
            ->assertForbidden();

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.industry-workflows.items.store', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]), $this->autoServiceCaseData('industry-workflow.read-only-member.0001'))
            ->assertForbidden();

        $this->assertDatabaseCount('industry_workflow_items', 1);
        $this->assertDatabaseCount('industry_workflow_events', 1);
    }

    public function test_custom_workspace_roles_authorize_industry_workflow_service_with_branch_scope(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.auto_service');
        app(CurrentTenant::class)->set($tenant);

        $roles = app(ManageWorkspaceRoles::class);
        $roles->create(
            $workspace,
            $tenant,
            $owner,
            'مدیر گردش‌کار شعبه',
            ['industry_workflows.view', 'industry_workflows.manage'],
        );
        $roles->create(
            $workspace,
            $tenant,
            $owner,
            'مشاهده‌گر گردش‌کار شعبه',
            ['industry_workflows.view'],
        );

        $managerRole = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'مدیر گردش‌کار شعبه')
            ->first();
        $readerRole = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'مشاهده‌گر گردش‌کار شعبه')
            ->first();

        $this->assertNotNull($managerRole);
        $this->assertNotNull($readerRole);

        $manager = User::factory()->create();
        $tenant->users()->attach($manager->getKey(), [
            'role' => 'member',
            'status' => 'active',
        ]);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => $managerRole->role_key,
            'status' => 'active',
        ]);
        app(ManageBranchMembers::class)->add(
            $branch,
            $owner,
            (int) $manager->getKey(),
            'branch_manager',
        );

        $reader = User::factory()->create();
        $tenant->users()->attach($reader->getKey(), [
            'role' => 'member',
            'status' => 'active',
        ]);
        $workspace->users()->attach($reader->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => $readerRole->role_key,
            'status' => 'active',
        ]);
        app(ManageBranchMembers::class)->add(
            $branch,
            $owner,
            (int) $reader->getKey(),
            'employee',
        );

        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه خارج از دسترسی نقش سفارشی',
            'code' => 'CUSTOM-ROLE-OTHER',
        ]);

        $service = app(WorkspaceIndustryWorkflowService::class);
        $item = $service->create(
            $workspace,
            $branch,
            $manager,
            $this->autoServiceCaseData('industry-workflow.custom-role-manager.0001'),
        );

        $managerPage = $service->pageData($workspace, $branch, $manager);
        $this->assertTrue($managerPage['canManage']);
        $this->assertCount(1, $managerPage['items']);
        $this->assertSame((int) $item->getKey(), (int) $managerPage['items'][0]['id']);

        $readerPage = $service->pageData($workspace, $branch, $reader);
        $this->assertFalse($readerPage['canManage']);
        $this->assertCount(1, $readerPage['items']);

        try {
            $service->create(
                $workspace,
                $branch,
                $reader,
                $this->autoServiceCaseData('industry-workflow.custom-role-reader.denied.0001'),
            );
            $this->fail('A custom role with view-only grants must not create industry workflow records.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('industry_workflow_items', 1);
            $this->assertDatabaseCount('industry_workflow_events', 1);
        }

        try {
            $service->pageData($workspace, $otherBranch, $manager);
            $this->fail('A custom role with branch membership must not read another branch.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('industry_workflow_items', 1);
            $this->assertDatabaseCount('industry_workflow_events', 1);
        }
    }

    public function test_workspace_member_without_active_branch_membership_cannot_read_workflow(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.auto_service');
        $unassignedMember = User::factory()->create();

        $tenant->users()->attach($unassignedMember->getKey(), [
            'role' => 'member',
            'status' => 'active',
        ]);
        $workspace->users()->attach($unassignedMember->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->actingAs($unassignedMember)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-workflows.show', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]))
            ->assertForbidden();

        $this->assertDatabaseCount('industry_workflow_items', 0);
        $this->assertDatabaseCount('industry_workflow_events', 0);
    }

    public function test_branch_viewer_cannot_mutate_even_with_workspace_manager_role(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.auto_service');
        $viewer = User::factory()->create();

        $tenant->users()->attach($viewer->getKey(), ['role' => 'member', 'status' => 'active']);
        $workspace->users()->attach($viewer->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);
        app(CurrentTenant::class)->set($tenant);
        app(ManageBranchMembers::class)->add($branch, $owner, (int) $viewer->getKey(), 'viewer');
        $item = app(WorkspaceIndustryWorkflowService::class)->create(
            $workspace,
            $branch,
            $owner,
            $this->autoServiceCaseData('industry-workflow.branch-viewer.owner-item.0001'),
        );

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-workflows.show', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/industry-workflows/index')
                ->where('canManage', false)
                ->where('items.0.editableDetails', [])
            );
        app(CurrentTenant::class)->set($tenant);

        try {
            app(WorkspaceIndustryWorkflowService::class)->updateDetails(
                $workspace,
                $branch,
                $item,
                $viewer,
                ['inspection_summary' => 'تغییر غیرمجاز'],
                1,
                'industry-workflow.branch-viewer.update.0001',
            );
            $this->fail('A branch viewer must not update workflow details even when its Workspace role is manager.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('industry_workflow_items', [
                'id' => $item->getKey(),
                'revision' => 1,
            ]);
        }

        try {
            app(WorkspaceIndustryWorkflowService::class)->create(
                $workspace,
                $branch,
                $viewer,
                $this->autoServiceCaseData('industry-workflow.branch-viewer.0001'),
            );
            $this->fail('A branch viewer must not create a workflow item even when its Workspace role is manager.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('industry_workflow_items', 1);
            $this->assertDatabaseCount('industry_workflow_events', 1);
        }
    }

    public function test_retail_profile_rejects_record_types_from_another_trade(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.clothing');
        $service = app(WorkspaceIndustryWorkflowService::class);
        $readModel = $service->pageData($workspace, $branch, $owner);

        $this->assertSame(
            ['item_specification', 'special_order'],
            array_column($readModel['definition']['recordTypes'], 'key'),
        );

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'auto_part',
                'title' => 'قطعه خودرو خارج از صنف پوشاک',
                'idempotency_key' => 'industry-workflow.clothing-forbidden-auto-part.0001',
                'details' => [],
            ]);
            $this->fail('A clothing Workspace must not create an automotive-parts workflow record.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('record_type', $exception->errors());
        }

        $this->assertDatabaseCount('industry_workflow_items', 0);
        $this->assertDatabaseCount('industry_workflow_events', 0);
    }

    public function test_retail_and_contracting_profiles_create_their_specialized_records(): void
    {
        [$retailOwner, $retailTenant, $retailWorkspace, $retailBranch] = $this->industryWorkspace('commercial.iron');
        $retailItem = app(WorkspaceIndustryWorkflowService::class)->create(
            $retailWorkspace,
            $retailBranch,
            $retailOwner,
            [
                'record_type' => 'item_specification',
                'title' => 'مشخصات کالای فروشگاهی',
                'idempotency_key' => 'industry-workflow.retail-item.0000001',
                'details' => [
                    'sku_reference' => 'SKU-CAKE-001',
                    'brand' => 'برند نمونه',
                    'variant' => 'بسته‌بندی متوسط',
                    'unit' => 'بسته',
                    'expires_on' => '2027-06-30',
                ],
            ],
        );

        $this->assertSame('retail_trade', $retailItem->domain_key);
        $this->assertSame('item_specification', $retailItem->record_type);
        $this->assertSame('SKU-CAKE-001', $retailItem->details['sku_reference']);

        [$projectOwner, $projectTenant, $projectWorkspace, $projectBranch] = $this->industryWorkspace('contracting.company');
        $contract = app(WorkspaceIndustryWorkflowService::class)->create(
            $projectWorkspace,
            $projectBranch,
            $projectOwner,
            [
                'record_type' => 'contract_record',
                'title' => 'پیمان نمونه',
                'idempotency_key' => 'industry-workflow.contract.0000001',
                'details' => [
                    'contract_reference' => 'CTR-2026-001',
                    'contract_type' => 'پیمان اجرایی',
                    'progress_percent' => 25,
                    'valuation_reference' => 'VAL-001',
                    'approval_reference' => 'APP-001',
                ],
            ],
        );

        $this->assertSame('contracting_projects', $contract->domain_key);
        $this->assertSame('draft', $contract->status);
        $this->assertSame('VAL-001', $contract->details['valuation_reference']);
    }

    public function test_currency_service_rejects_base_amount_currency_and_settlement_fields(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.currency_exchange');

        try {
            app(WorkspaceIndustryWorkflowService::class)->create(
                $workspace,
                $branch,
                $owner,
                [
                    'record_type' => 'exchange_service_case',
                    'title' => 'درخواست بررسی خدمات ارزی',
                    'amount' => '1000.0000',
                    'currency' => 'EUR',
                    'idempotency_key' => 'industry-workflow.currency-prohibited.0001',
                    'details' => [
                        'service_reference' => 'FX-CASE-001',
                        'requested_service' => 'information',
                        'compliance_reference' => 'COMPLIANCE-REVIEW-001',
                    ],
                ],
            );
            $this->fail('Currency exchange administrative cases must not accept transaction amounts or currencies.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
            $this->assertArrayHasKey('currency', $exception->errors());
        }

        $this->assertDatabaseCount('industry_workflow_items', 0);
        $this->assertDatabaseCount('industry_workflow_events', 0);

        $record = app(WorkspaceIndustryWorkflowService::class)->create(
            $workspace,
            $branch,
            $owner,
            [
                'record_type' => 'exchange_service_case',
                'title' => 'پرونده اداری ارجاع به ارائه‌دهنده مجاز',
                'idempotency_key' => 'industry-workflow.currency-admin-only.0002',
                'details' => [
                    'service_reference' => 'FX-CASE-002',
                    'requested_service' => 'licensed_provider_referral',
                    'compliance_reference' => 'COMPLIANCE-REVIEW-002',
                    'provider_reference' => 'LICENSED-PROVIDER-REF-01',
                ],
            ],
        );

        $this->assertNull($record->quantity);
        $this->assertNull($record->unit);
        $this->assertNull($record->amount);
        $this->assertNull($record->currency);
        $this->assertDatabaseCount('industry_workflow_items', 1);
        $this->assertDatabaseCount('industry_workflow_events', 1);
    }

    public function test_food_retail_print_hvac_catering_and_tannery_profiles_create_domain_records(): void
    {
        [$foodOwner, $foodTenant, $foodWorkspace, $foodBranch] = $this->industryWorkspace('commercial.produce_market');
        $food = app(WorkspaceIndustryWorkflowService::class)->create(
            $foodWorkspace,
            $foodBranch,
            $foodOwner,
            [
                'record_type' => 'food_lot',
                'title' => 'محموله میوه فصلی',
                'idempotency_key' => 'industry-workflow.food-lot.0000001',
                'details' => [
                    'product_reference' => 'STORE-PRODUCE-001',
                    'lot_reference' => 'LOT-2026-001',
                    'received_on' => '2026-12-20',
                    'expires_on' => '2026-12-28',
                    'quantity_received' => 80,
                    'unit' => 'kg',
                ],
            ],
        );
        $this->assertSame('food_retail', $food->domain_key);
        $this->assertSame('received', $food->status);

        [$printOwner, $printTenant, $printWorkspace, $printBranch] = $this->industryWorkspace('commercial.print_copy_center');
        $print = app(WorkspaceIndustryWorkflowService::class)->create(
            $printWorkspace,
            $printBranch,
            $printOwner,
            [
                'record_type' => 'print_job',
                'title' => 'سفارش چاپ بروشور',
                'idempotency_key' => 'industry-workflow.print-job.0000001',
                'details' => [
                    'print_product' => 'بروشور',
                    'paper_size' => 'A4',
                    'color_mode' => 'color',
                    'page_count' => 4,
                    'copy_count' => 250,
                ],
            ],
        );
        $this->assertSame('print_service', $print->domain_key);

        [$hvacOwner, $hvacTenant, $hvacWorkspace, $hvacBranch] = $this->industryWorkspace('commercial.heating_cooling');
        $hvac = app(WorkspaceIndustryWorkflowService::class)->create(
            $hvacWorkspace,
            $hvacBranch,
            $hvacOwner,
            [
                'record_type' => 'service_order',
                'title' => 'بازدید دوره‌ای سامانه تهویه',
                'idempotency_key' => 'industry-workflow.hvac.0000001',
                'details' => [
                    'equipment_category' => 'سامانه تهویه',
                    'equipment_reference' => 'HVAC-SITE-001',
                    'service_summary' => 'درخواست بازدید و ثبت گزارش خدمات',
                ],
            ],
        );
        $this->assertSame('hvac_service', $hvac->domain_key);

        [$cateringOwner, $cateringTenant, $cateringWorkspace, $cateringBranch] = $this->industryWorkspace('commercial.catering');
        $catering = app(WorkspaceIndustryWorkflowService::class)->create(
            $cateringWorkspace,
            $cateringBranch,
            $cateringOwner,
            [
                'record_type' => 'catering_order',
                'title' => 'سفارش پذیرایی رویداد',
                'idempotency_key' => 'industry-workflow.catering.0000001',
                'details' => [
                    'event_reference' => 'EVENT-2026-001',
                    'event_date' => '2027-01-15',
                    'guest_count' => 120,
                    'menu_reference' => 'MENU-001',
                ],
            ],
        );
        $this->assertSame('catering_service', $catering->domain_key);

        [$tanneryOwner, $tanneryTenant, $tanneryWorkspace, $tanneryBranch] = $this->industryWorkspace('industrial.tannery');
        $tannery = app(WorkspaceIndustryWorkflowService::class)->create(
            $tanneryWorkspace,
            $tanneryBranch,
            $tanneryOwner,
            [
                'record_type' => 'production_job',
                'title' => 'سفارش تولید سری چرم',
                'idempotency_key' => 'industry-workflow.tannery.0000001',
                'details' => [
                    'product_name' => 'محصول چرمی',
                    'planned_quantity' => 300,
                    'unit' => 'قطعه',
                ],
            ],
        );
        $this->assertSame('general_manufacturing', $tannery->domain_key);
    }

    public function test_medical_workflow_exposes_administration_only_without_clinical_data_fields(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.medical_practice');

        $payload = app(WorkspaceIndustryWorkflowService::class)->pageData($workspace, $branch, $owner);

        $this->assertSame('medical_practice', $payload['definition']['key']);
        $this->assertSame('administrative_only', $payload['definition']['privacyMode']);
        $this->assertSame(['appointment'], array_column($payload['definition']['recordTypes'], 'key'));
        $fieldKeys = array_column($payload['definition']['recordTypes'][0]['fields'], 'key');
        $this->assertContains('practitioner', $fieldKeys);
        $this->assertContains('scheduled_at', $fieldKeys);
        $this->assertNotContains('diagnosis', $fieldKeys);
        $this->assertNotContains('prescription', $fieldKeys);
        $this->assertNotContains('clinical_notes', $fieldKeys);

        try {
            app(WorkspaceIndustryWorkflowService::class)->create(
                $workspace,
                $branch,
                $owner,
                [
                    'record_type' => 'appointment',
                    'title' => 'نوبت اداری',
                    'contact_name' => 'نام مراجعه‌کننده نباید ذخیره شود',
                    'contact_phone' => '+491234567',
                    'idempotency_key' => 'industry-workflow.medical-privacy.0001',
                    'details' => [
                        'practitioner' => 'پزشک نمونه',
                        'appointment_type' => 'پیگیری اداری',
                        'scheduled_at' => '2027-01-15 10:00:00',
                        'duration_minutes' => 20,
                    ],
                ],
            );
            $this->fail('Medical appointment records must not collect direct patient contact fields.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('contact_name', $exception->errors());
            $this->assertArrayHasKey('contact_phone', $exception->errors());
        }

        $this->assertDatabaseCount('industry_workflow_items', 0);
        $this->assertDatabaseCount('industry_workflow_events', 0);
    }

    public function test_medical_appointment_can_be_created_through_the_http_route_without_patient_contact_fields(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.medical_practice');

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.industry-workflows.items.store', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]), [
                'record_type' => 'appointment',
                'idempotency_key' => 'industry-workflow.medical-http.0001',
                'details' => [
                    'patient_reference' => 'e2b2f6d2-8d49-43d9-ae80-4d4fdbe2d631',
                    'practitioner' => 'ارائه‌دهنده نمونه',
                    'appointment_type' => 'مشاوره',
                    'scheduled_at' => '2027-01-15 13:30:00',
                    'duration_minutes' => 20,
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'industry-workflow-created')
            ->assertSessionHasNoErrors();

        app(CurrentTenant::class)->set($tenant);

        $item = IndustryWorkflowItem::query()->firstOrFail();
        $this->assertSame('نوبت اداری', $item->title);
        $this->assertNull($item->contact_name);
        $this->assertNull($item->contact_phone);
        $this->assertSame('e2b2f6d2-8d49-43d9-ae80-4d4fdbe2d631', $item->details['patient_reference']);
        $this->assertSame('مشاوره', $item->details['appointment_type']);
        $this->assertDatabaseCount('industry_workflow_events', 1);
    }

    public function test_medical_appointment_http_route_rejects_unlisted_appointment_types(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.medical_practice');

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.industry-workflows.items.store', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]), [
                'record_type' => 'appointment',
                'idempotency_key' => 'industry-workflow.medical-invalid-kind.0001',
                'details' => [
                    'patient_reference' => 'e2b2f6d2-8d49-43d9-ae80-4d4fdbe2d631',
                    'practitioner' => 'ارائه‌دهنده نمونه',
                    'appointment_type' => 'متن آزاد بالینی',
                    'scheduled_at' => '2027-01-15 14:30:00',
                    'duration_minutes' => 20,
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('details.appointment_type');

        $this->assertDatabaseCount('industry_workflow_items', 0);
        $this->assertDatabaseCount('industry_workflow_events', 0);
    }

    public function test_medical_appointment_transition_rejects_free_form_notes_at_http_and_service_boundaries(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.medical_practice');
        $service = app(WorkspaceIndustryWorkflowService::class);

        $item = $service->create($workspace, $branch, $owner, [
            'record_type' => 'appointment',
            'idempotency_key' => 'industry-workflow.medical-transition-note.0001',
            'details' => [
                'patient_reference' => 'e2b2f6d2-8d49-43d9-ae80-4d4fdbe2d631',
                'practitioner' => 'ارائه‌دهنده نمونه',
                'appointment_type' => 'مشاوره',
                'scheduled_at' => '2027-01-15 10:30:00',
                'duration_minutes' => 20,
            ],
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.industry-workflows.items.transition', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
                'item' => $item->getKey(),
            ]), [
                'to_status' => 'confirmed',
                'revision' => 1,
                'idempotency_key' => 'industry-workflow.medical-http-note.0001',
                'reason' => 'free-form clinical notes are not allowed',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('reason');

        app(CurrentTenant::class)->set($tenant);

        try {
            $service->transition(
                $workspace,
                $branch,
                $item,
                $owner,
                'confirmed',
                1,
                'industry-workflow.medical-service-note.0001',
                'free-form clinical notes are not allowed',
            );
            $this->fail('The service boundary must reject medical appointment transition notes.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('reason', $exception->errors());
        }

        $this->assertDatabaseHas('industry_workflow_items', [
            'id' => $item->getKey(),
            'status' => 'scheduled',
            'revision' => 1,
        ]);
        $this->assertDatabaseCount('industry_workflow_events', 1);
    }

    public function test_medical_appointment_uses_a_generic_title_and_rejects_personal_contact_fields(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.medical_practice');

        $item = app(WorkspaceIndustryWorkflowService::class)->create(
            $workspace,
            $branch,
            $owner,
            [
                'record_type' => 'appointment',
                'idempotency_key' => 'industry-workflow.medical-admin.0001',
                'details' => [
                    'patient_reference' => 'e2b2f6d2-8d49-43d9-ae80-4d4fdbe2d631',
                    'practitioner' => 'ارائه‌دهنده نمونه',
                    'appointment_type' => 'مشاوره',
                    'scheduled_at' => '2027-01-15 10:30:00',
                    'duration_minutes' => 20,
                ],
            ],
        );

        $this->assertSame('نوبت اداری', $item->title);
        $this->assertNull($item->contact_name);
        $this->assertNull($item->contact_phone);
        $this->assertSame('e2b2f6d2-8d49-43d9-ae80-4d4fdbe2d631', $item->details['patient_reference']);
        $this->assertArrayNotHasKey('diagnosis', $item->details);
        $this->assertArrayNotHasKey('prescription', $item->details);
        $this->assertSame(
            ['مشاوره', 'پیگیری', 'اداری', 'سایر'],
            IndustryWorkflowCatalog::forRecordType('medical_practice', 'appointment')['fields']['appointment_type']['options'],
        );

        $readModel = app(WorkspaceIndustryWorkflowService::class)->pageData($workspace, $branch, $owner);
        $this->assertSame('administrative_only', $readModel['definition']['privacyMode']);
        $appointmentOptions = collect($readModel['definition']['recordTypes'][0]['fields'])
            ->firstWhere('key', 'appointment_type')['options'] ?? [];
        $this->assertSame(
            [
                ['value' => 'مشاوره', 'label' => 'مشاوره'],
                ['value' => 'پیگیری', 'label' => 'پیگیری'],
                ['value' => 'اداری', 'label' => 'امور اداری'],
                ['value' => 'سایر', 'label' => 'سایر'],
            ],
            $appointmentOptions,
        );
        $this->assertSame('نوبت اداری', $readModel['items'][0]['title']);
        $this->assertNull($readModel['items'][0]['contactName']);
        $this->assertNull($readModel['items'][0]['contactPhone']);

        try {
            app(WorkspaceIndustryWorkflowService::class)->transition(
                $workspace,
                $branch,
                $item,
                $owner,
                'confirmed',
                1,
                'industry-workflow.medical-free-note.0003',
                'شرح تشخیص و اطلاعات بالینی',
            );
            $this->fail('Free-form transition notes are not allowed in administrative medical workflows.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('reason', $exception->errors());
        }

        $this->assertSame('scheduled', $item->fresh()->status);

        try {
            app(WorkspaceIndustryWorkflowService::class)->create(
                $workspace,
                $branch,
                $owner,
                [
                    'record_type' => 'appointment',
                    'title' => 'تشخیص یا نام مراجعه‌کننده',
                    'contact_name' => 'نام مراجعه‌کننده',
                    'contact_phone' => '+491234567',
                    'idempotency_key' => 'industry-workflow.medical-privacy.0002',
                    'details' => [
                        'practitioner' => 'ارائه‌دهنده نمونه',
                        'appointment_type' => 'مشاوره',
                        'scheduled_at' => '2027-01-15 11:00:00',
                        'duration_minutes' => 20,
                    ],
                ],
            );
            $this->fail('Free-form patient-identifying or clinical titles are prohibited.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('title', $exception->errors());
            $this->assertArrayHasKey('contact_name', $exception->errors());
            $this->assertArrayHasKey('contact_phone', $exception->errors());
        }

        try {
            app(WorkspaceIndustryWorkflowService::class)->create(
                $workspace,
                $branch,
                $owner,
                [
                    'record_type' => 'appointment',
                    'idempotency_key' => 'industry-workflow.medical-opaque-reference.0004',
                    'details' => [
                        'patient_reference' => 'John Smith',
                        'practitioner' => 'ارائه‌دهنده نمونه',
                        'appointment_type' => 'مشاوره',
                        'scheduled_at' => '2027-01-15 12:00:00',
                        'duration_minutes' => 20,
                    ],
                ],
            );
            $this->fail('The patient reference must remain a non-identifying opaque reference.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.patient_reference', $exception->errors());
        }

        $this->assertDatabaseCount('industry_workflow_items', 1);
        $this->assertDatabaseCount('industry_workflow_events', 1);
    }

    public function test_requested_specialist_domains_accept_their_profile_specific_payloads(): void
    {
        $service = app(WorkspaceIndustryWorkflowService::class);
        $cases = [
            [
                'commercial.sports_facility',
                'membership',
                'عضویت فصل جدید',
                [
                    'plan_name' => 'عضویت سالانه',
                    'start_date' => '2027-01-01',
                    'end_date' => '2027-12-31',
                    'sessions_included' => 24,
                ],
                'pending',
            ],
            [
                'commercial.beauty_clinic',
                'appointment',
                'رزرو خدمت زیبایی',
                [
                    'service_name' => 'خدمت نمونه',
                    'specialist_name' => 'کارشناس نمونه',
                    'room_name' => 'اتاق یک',
                    'scheduled_at' => '2027-01-12 10:00:00',
                    'duration_minutes' => 45,
                ],
                'scheduled',
            ],
            [
                'industrial.bakery_grains',
                'production_batch',
                'بچ تولید نان',
                [
                    'product_name' => 'نان روزانه',
                    'planned_quantity' => 100,
                    'actual_quantity' => 96,
                    'waste_quantity' => 4,
                    'unit' => 'kg',
                    'production_date' => '2027-01-12',
                    'best_before' => '2027-01-14',
                ],
                'planned',
            ],
            [
                'industrial.recycling',
                'material_lot',
                'محموله کاغذ',
                [
                    'material_group' => 'paper',
                    'source_reference' => 'SUPPLIER-REF-01',
                    'net_weight' => 250,
                    'weight_unit' => 'kg',
                    'quality_grade' => 'A',
                    'agreed_rate' => 3.2,
                ],
                'received',
            ],
            [
                'commercial.insurance_agency',
                'policy_record',
                'پرونده اداری بیمه',
                [
                    'insurer_name' => 'بیمه نمونه',
                    'policy_type' => 'مسئولیت',
                    'policy_reference' => 'POLICY-REF-01',
                    'effective_date' => '2027-01-01',
                    'expires_on' => '2027-12-31',
                    'premium_amount' => 1200,
                    'commission_amount' => 80,
                    'renewal_due_on' => '2027-12-01',
                ],
                'lead',
            ],
            [
                'industrial.wood_mdf',
                'production_job',
                'سفارش ساخت MDF',
                [
                    'board_material' => 'MDF',
                    'thickness_mm' => 18,
                    'length_mm' => 2440,
                    'width_mm' => 1220,
                    'sheet_count' => 12,
                    'waste_percent' => 8,
                    'material_grade' => 'MR',
                ],
                'draft',
            ],
            [
                'commercial.distribution',
                'delivery_run',
                'سری ارسال منطقه یک',
                [
                    'route_name' => 'مسیر شمال',
                    'driver_name' => 'راننده نمونه',
                    'vehicle_label' => 'VAN-01',
                    'dispatch_date' => '2027-01-12',
                    'stop_count' => 8,
                    'order_references' => 'ORDER-1, ORDER-2',
                    'dispatch_slip_reference' => 'DISPATCH-01',
                    'collection_reference' => 'COLLECTION-01',
                ],
                'draft',
            ],
        ];

        foreach ($cases as $index => [$profileId, $recordType, $title, $details, $initialStatus]) {
            [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace($profileId);

            $item = $service->create($workspace, $branch, $owner, [
                'record_type' => $recordType,
                'title' => $title,
                'idempotency_key' => 'industry-workflow.vertical-smoke.'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                'details' => $details,
            ]);

            $this->assertSame($profileId === 'industrial.bakery_grains' ? 'bakery_grains' : match ($profileId) {
                'commercial.sports_facility' => 'sports_facility',
                'commercial.beauty_clinic' => 'beauty_clinic',
                'industrial.recycling' => 'recycling',
                'commercial.insurance_agency' => 'insurance_agency',
                'industrial.wood_mdf' => 'wood_mdf',
                'commercial.distribution' => 'distribution',
            }, $item->domain_key, $profileId);
            $this->assertSame($recordType, $item->record_type, $profileId);
            $this->assertSame($initialStatus, $item->status, $profileId);
            $this->assertSame((int) $tenant->getKey(), (int) $item->tenant_id, $profileId);
            $this->assertSame((int) $workspace->getKey(), (int) $item->workspace_id, $profileId);
            $this->assertSame((int) $branch->getKey(), (int) $item->branch_id, $profileId);
        }

        $this->assertDatabaseCount('industry_workflow_items', count($cases));
        $this->assertDatabaseCount('industry_workflow_events', count($cases));
    }

    public function test_foreign_branch_cannot_read_or_transition_a_workflow_item(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.auto_service');
        [$foreignOwner, $foreignTenant, $foreignWorkspace, $foreignBranch] = $this->industryWorkspace('commercial.auto_service');

        app(CurrentTenant::class)->set($tenant);

        $item = app(WorkspaceIndustryWorkflowService::class)->create(
            $workspace,
            $branch,
            $owner,
            $this->autoServiceCaseData('industry-workflow.create.auto-service.foreign-branch'),
        );

        try {
            app(WorkspaceIndustryWorkflowService::class)->transition(
                $workspace,
                $foreignBranch,
                $item,
                $owner,
                'inspection',
                1,
                'industry-workflow.transition.foreign-branch.0001',
            );
            $this->fail('A branch from another tenant and Workspace must not access the workflow item.');
        } catch (ModelNotFoundException) {
            $this->assertDatabaseHas('industry_workflow_items', [
                'id' => $item->getKey(),
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'status' => 'received',
            ]);
        }
    }

    public function test_service_rejects_unknown_detail_fields_even_when_called_without_http_validation(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.auto_service');
        $data = $this->autoServiceCaseData('industry-workflow.create.auto-service.unknown-field');
        $data['details']['diagnosis'] = 'این فیلد در الگوی سرویس مجاز نیست';

        try {
            app(WorkspaceIndustryWorkflowService::class)->create($workspace, $branch, $owner, $data);
            $this->fail('Domain services must reject detail keys outside the selected server-owned schema.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $this->assertDatabaseCount('industry_workflow_items', 0);
        $this->assertDatabaseCount('industry_workflow_events', 0);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: Branch}
     */
    public function test_hvac_report_aggregates_branch_visits_and_warranty_completeness(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.heating_cooling');
        $service = app(WorkspaceIndustryWorkflowService::class);
        $today = now()->startOfDay();

        $makeOrder = function (
            string $suffix,
            ?string $scheduledAt,
            ?string $warrantyReference,
        ) use ($service, $workspace, $branch, $owner): IndustryWorkflowItem {
            $data = [
                'record_type' => 'service_order',
                'title' => 'سفارش خدمات گزارش '.$suffix,
                'idempotency_key' => 'industry-workflow.hvac-analytics-'.$suffix.'.0001',
                'details' => [
                    'equipment_category' => 'سامانه تهویه',
                    'equipment_reference' => 'HVAC-EQUIP-'.$suffix,
                    'serial_number' => 'HVAC-SERIAL-'.$suffix,
                    'site_location' => 'محل خصوصی '.$suffix,
                    'service_summary' => 'درخواست بازدید دوره‌ای',
                ],
            ];
            if ($scheduledAt !== null) {
                $data['scheduled_at'] = $scheduledAt;
            }
            if ($warrantyReference !== null) {
                $data['details']['warranty_reference'] = $warrantyReference;
            }

            $item = $service->create($workspace, $branch, $owner, $data);

            return $service->transition(
                $workspace,
                $branch,
                $item,
                $owner,
                'scheduled',
                1,
                'industry-workflow.hvac-analytics-'.$suffix.'-scheduled.0001',
            );
        };

        $makeOrder('PAST', $today->copy()->subDay()->toDateTimeString(), 'HVAC-WARRANTY-PAST-001');
        $makeOrder('WEEK', $today->copy()->addDays(5)->toDateTimeString(), null);
        $makeOrder('NO-SCHEDULE', null, null);

        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دیگر تأسیسات',
            'code' => 'HVACREPORT02',
        ]);
        $otherBranchItem = $service->create($workspace, $otherBranch, $owner, [
            'record_type' => 'service_order',
            'title' => 'بازدید شعبه دیگر',
            'idempotency_key' => 'industry-workflow.hvac-analytics-other-branch.0001',
            'scheduled_at' => $today->copy()->subDays(3)->toDateTimeString(),
            'details' => [
                'equipment_category' => 'چیلر',
                'equipment_reference' => 'HVAC-OTHER-EQUIP',
                'serial_number' => 'HVAC-OTHER-SERIAL',
                'site_location' => 'نشانی شعبه دیگر',
                'service_summary' => 'درخواست بازدید',
                'warranty_reference' => 'HVAC-OTHER-WARRANTY',
            ],
        ]);
        $otherBranchScheduled = $service->transition(
            $workspace,
            $otherBranch,
            $otherBranchItem,
            $owner,
            'scheduled',
            1,
            'industry-workflow.hvac-analytics-other-branch-scheduled.0001',
        );
        $this->assertSame((int) $otherBranch->getKey(), (int) $otherBranchScheduled->branch_id);

        $report = $service->reportData($workspace, $branch, $owner);
        $analytics = $report['hvacAnalytics'];

        $this->assertNotNull($analytics);
        $this->assertSame(3, $analytics['totalOrders']);
        $this->assertSame(1, $analytics['overdueVisits']);
        // Only the scheduled weekly visit has a future date; the missing-date
        // order is counted separately and does not enter the upcoming metric.
        $this->assertSame(1, $analytics['upcoming7Days']);
        $this->assertSame(1, $analytics['missingScheduledAt']);
        $this->assertSame(0, $analytics['invalidScheduledAt']);
        $this->assertSame(2, $analytics['missingWarrantyReference']);

        $analyticsJson = json_encode($analytics, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('HVAC-SERIAL-', $analyticsJson);
        $this->assertStringNotContainsString('محل خصوصی', $analyticsJson);
        $this->assertStringNotContainsString('HVAC-OTHER-EQUIP', $analyticsJson);
    }

    public function test_catering_report_aggregates_events_and_food_safety_by_branch(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.catering');
        $service = app(WorkspaceIndustryWorkflowService::class);
        $today = now()->startOfDay();

        $makeOrder = function (
            string $suffix,
            string $eventDate,
            int $guestCount,
            ?string $foodSafetyReference,
        ) use ($service, $workspace, $branch, $owner): IndustryWorkflowItem {
            $details = [
                'event_reference' => 'CATERING-ANALYTICS-'.$suffix,
                'event_date' => $eventDate,
                'guest_count' => $guestCount,
                'menu_reference' => 'MENU-'.$suffix,
            ];
            if ($foodSafetyReference !== null) {
                $details['food_safety_check_reference'] = $foodSafetyReference;
            }

            return $service->create($workspace, $branch, $owner, [
                'record_type' => 'catering_order',
                'title' => 'سفارش گزارش پذیرایی '.$suffix,
                'idempotency_key' => 'industry-workflow.catering-analytics-'.$suffix.'.0001',
                'details' => $details,
            ]);
        };

        $makeOrder('PAST', $today->copy()->subDay()->toDateString(), 30, null);
        $makeOrder('WEEK', $today->copy()->addDays(5)->toDateString(), 50, 'FOOD-SAFETY-WEEK-001');
        $makeOrder('MONTH', $today->copy()->addDays(20)->toDateString(), 20, null);
        $cancelledOrder = $makeOrder('CANCELLED', $today->copy()->addDays(2)->toDateString(), 400, null);
        $service->transition(
            $workspace,
            $branch,
            $cancelledOrder,
            $owner,
            'cancelled',
            1,
            'industry-workflow.catering-analytics-cancelled.0001',
        );

        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دیگر پذیرایی',
            'code' => 'CATERINGREPORT02',
        ]);
        $otherBranchOrder = $service->create($workspace, $otherBranch, $owner, [
            'record_type' => 'catering_order',
            'title' => 'رویداد شعبه دیگر',
            'idempotency_key' => 'industry-workflow.catering-analytics-other-branch.0001',
            'details' => [
                'event_reference' => 'CATERING-ANALYTICS-OTHER',
                'event_date' => $today->copy()->subDays(2)->toDateString(),
                'guest_count' => 500,
                'service_location' => 'نشانی محرمانه شعبه دیگر',
            ],
        ]);
        $this->assertSame((int) $otherBranch->getKey(), (int) $otherBranchOrder->branch_id);

        DB::table('industry_workflow_items')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'linked_sales_order_id' => null,
            'linked_product_id' => null,
            'linked_supplier_party_id' => null,
            'domain_key' => 'catering_service',
            'record_type' => 'catering_order',
            'reference' => 'CATERING-ANALYTICS-INVALID-001',
            'title' => 'رویداد قدیمی با داده نامعتبر',
            'status' => 'received',
            'details' => json_encode([
                'event_reference' => 'CATERING-ANALYTICS-INVALID',
                'event_date' => 'not-a-date',
                'guest_count' => 'not-a-count',
                'food_safety_check_reference' => '',
                'service_location' => 'نشانی خصوصی نباید در گزارش خوانده شود',
            ], JSON_THROW_ON_ERROR),
            'revision' => 1,
            'created_by' => $owner->getKey(),
            'updated_by' => $owner->getKey(),
            'idempotency_key' => 'industry-workflow.catering-analytics-invalid.0001',
            'payload_hash' => hash('sha256', 'catering-analytics-invalid'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $report = $service->reportData($workspace, $branch, $owner);
        $analytics = $report['cateringAnalytics'];

        $this->assertNotNull($analytics);
        $this->assertSame(5, $analytics['totalOrders']);
        $this->assertSame(1, $analytics['pastIncompleteEvents']);
        $this->assertSame(1, $analytics['upcoming7Days']);
        $this->assertSame(1, $analytics['upcoming8To30Days']);
        $this->assertSame(0, $analytics['missingEventDate']);
        $this->assertSame(1, $analytics['invalidEventDate']);
        $this->assertSame(3, $analytics['missingFoodSafetyReference']);
        $this->assertSame(100, $analytics['guestCountTotal']);
        $this->assertSame(1, $analytics['invalidGuestCount']);

        $analyticsJson = json_encode($analytics, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('CATERING-ANALYTICS-OTHER', $analyticsJson);
        $this->assertStringNotContainsString('نشانی', $analyticsJson);
    }

    public function test_print_service_report_aggregates_branch_output_and_promised_dates(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.print_copy_center');
        $service = app(WorkspaceIndustryWorkflowService::class);
        $today = now()->startOfDay();

        $makeJob = function (
            string $suffix,
            string $colorMode,
            ?int $pageCount,
            int $copyCount,
            ?string $promisedDate,
        ) use ($service, $workspace, $branch, $owner): IndustryWorkflowItem {
            $details = [
                'print_product' => 'بروشور تبلیغاتی',
                'paper_size' => 'A4',
                'color_mode' => $colorMode,
                'copy_count' => $copyCount,
            ];
            if ($pageCount !== null) {
                $details['page_count'] = $pageCount;
            }
            if ($promisedDate !== null) {
                $details['promised_date'] = $promisedDate;
            }

            return $service->create($workspace, $branch, $owner, [
                'record_type' => 'print_job',
                'title' => 'سفارش چاپ '.$suffix,
                'idempotency_key' => 'industry-workflow.print-analytics-'.$suffix.'.0001',
                'details' => $details,
            ]);
        };

        $makeJob('OVERDUE', 'color', 10, 5, $today->copy()->subDay()->toDateString());
        $makeJob('UPCOMING', 'mono', 4, 3, $today->copy()->addDays(5)->toDateString());
        $makeJob('NO-DATE', 'mono', 8, 2, null);
        $makeJob('NO-PAGES', 'mono', null, 2, null);

        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دیگر چاپ',
            'code' => 'PRINTREPORT02',
        ]);
        $otherBranchJob = $service->create($workspace, $otherBranch, $owner, [
            'record_type' => 'print_job',
            'title' => 'سفارش عقب‌افتاده شعبه دیگر',
            'idempotency_key' => 'industry-workflow.print-analytics-other-branch.0001',
            'details' => [
                'print_product' => 'کاتالوگ',
                'color_mode' => 'color',
                'page_count' => 100,
                'copy_count' => 100,
                'promised_date' => $today->copy()->subDays(2)->toDateString(),
            ],
        ]);
        $this->assertSame((int) $otherBranch->getKey(), (int) $otherBranchJob->branch_id);

        DB::table('industry_workflow_items')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'linked_sales_order_id' => null,
            'linked_product_id' => null,
            'linked_supplier_party_id' => null,
            'domain_key' => 'print_service',
            'record_type' => 'print_job',
            'reference' => 'PRINT-ANALYTICS-INVALID-001',
            'title' => 'سفارش چاپ با داده قدیمی نامعتبر',
            'status' => 'received',
            'details' => json_encode([
                'print_product' => 'سفارش قدیمی',
                'color_mode' => 'color',
                'page_count' => 'bad-page-count',
                'copy_count' => 'bad-copy-count',
                'promised_date' => 'not-a-date',
            ], JSON_THROW_ON_ERROR),
            'revision' => 1,
            'created_by' => $owner->getKey(),
            'updated_by' => $owner->getKey(),
            'idempotency_key' => 'industry-workflow.print-analytics-invalid.0001',
            'payload_hash' => hash('sha256', 'print-analytics-invalid'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $report = $service->reportData($workspace, $branch, $owner);
        $analytics = $report['printAnalytics'];

        $this->assertNotNull($analytics);
        $this->assertSame(5, $analytics['totalJobs']);
        $this->assertSame(1, $analytics['overdueJobs']);
        $this->assertSame(1, $analytics['dueWithin7Days']);
        $this->assertSame(2, $analytics['missingPromisedDate']);
        $this->assertSame(1, $analytics['invalidPromisedDate']);
        $this->assertSame(12, $analytics['copiesTotal']);
        $this->assertSame(78, $analytics['pageImpressionsTotal']);
        $this->assertSame(1, $analytics['missingPageCount']);
        $this->assertSame(1, $analytics['invalidNumericCount']);

        $this->assertSame([
            'jobs' => 1,
            'copies' => 5,
            'pageImpressions' => 50,
        ], $analytics['byColorMode']['color']);
        $this->assertSame([
            'jobs' => 3,
            'copies' => 7,
            'pageImpressions' => 28,
        ], $analytics['byColorMode']['mono']);
    }

    public function test_food_lot_links_to_workspace_store_product_and_redacts_it_without_operations_view(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.confectionery');
        $productId = (int) DB::table('operations_products')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'category_id' => null,
            'sku' => 'FOOD-STORE-SKU-001',
            'name' => 'سیب درجه یک',
            'type' => 'product',
            'unit' => 'kg',
            'unit_id' => null,
            'track_inventory' => true,
            'tracking_mode' => 'lot',
            'requires_expiry_date' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دیگر محصولات غذایی',
            'code' => 'FOODLINK02',
        ]);
        $mainWarehouseId = (int) DB::table('operations_warehouses')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'code' => 'FOOD-LINK-MAIN',
            'name' => 'انبار شعبه اصلی',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherWarehouseId = (int) DB::table('operations_warehouses')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $otherBranch->getKey(),
            'code' => 'FOOD-LINK-OTHER',
            'name' => 'انبار شعبه دیگر',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('operations_stock_balances')->insert([
            [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'warehouse_id' => $mainWarehouseId,
                'product_id' => $productId,
                'quantity' => '12.5000',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'warehouse_id' => $otherWarehouseId,
                'product_id' => $productId,
                'quantity' => '90.0000',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        if (Schema::hasColumn('operations_inventory_traceability_units', 'kind')) {
            $foodLotUnitId = $this->createIndustryTraceabilityIdentity(
                (int) $tenant->getKey(), (int) $workspace->getKey(), $productId,
                $mainWarehouseId,
                'lot', 'FOOD-LOT-LINK-001', '2027-02-01', $owner,
            );
            $this->recordIndustryTraceabilityMovement(
                (int) $tenant->getKey(), (int) $workspace->getKey(), $mainWarehouseId, $productId,
                $foodLotUnitId, '12.5000', 'food-main-lot-receipt', $owner,
            );
            $this->recordIndustryTraceabilityMovement(
                (int) $tenant->getKey(), (int) $workspace->getKey(), $otherWarehouseId, $productId,
                $foodLotUnitId, '90.0000', 'food-other-branch-lot-receipt', $owner,
            );

            $foodBatchUnitId = $this->createIndustryTraceabilityIdentity(
                (int) $tenant->getKey(), (int) $workspace->getKey(), $productId,
                $mainWarehouseId,
                'lot', 'FOOD-BATCH-LINK-001', '2027-01-20', $owner,
            );
            $this->recordIndustryTraceabilityMovement(
                (int) $tenant->getKey(), (int) $workspace->getKey(), $mainWarehouseId, $productId,
                $foodBatchUnitId, '6.0000', 'food-main-batch-output', $owner,
            );
            $this->recordIndustryTraceabilityMovement(
                (int) $tenant->getKey(), (int) $workspace->getKey(), $otherWarehouseId, $productId,
                $foodBatchUnitId, '90.0000', 'food-other-branch-batch-output', $owner,
            );
        } else {
            DB::table('operations_inventory_traceability_units')->insert([
                [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'product_id' => $productId,
                    'warehouse_id' => $mainWarehouseId,
                    'tracking_mode' => 'lot',
                    'lot_number' => 'FOOD-LOT-LINK-001',
                    'serial_number' => null,
                    'expires_on' => '2027-02-01',
                    'received_quantity' => '8.0000',
                    'remaining_quantity' => '8.0000',
                    'origin_unit_id' => null,
                    'source_type' => 'purchase_receipt_item',
                    'source_id' => null,
                    'source_item_id' => null,
                    'created_by' => $owner->getKey(),
                    'received_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'product_id' => $productId,
                    'warehouse_id' => $mainWarehouseId,
                    'tracking_mode' => 'lot',
                    'lot_number' => 'FOOD-LOT-LINK-001',
                    'serial_number' => null,
                    'expires_on' => '2027-02-01',
                    'received_quantity' => '4.0000',
                    'remaining_quantity' => '4.0000',
                    'origin_unit_id' => null,
                    'source_type' => 'purchase_receipt_item',
                    'source_id' => null,
                    'source_item_id' => null,
                    'created_by' => $owner->getKey(),
                    'received_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'product_id' => $productId,
                    'warehouse_id' => $mainWarehouseId,
                    'tracking_mode' => 'lot',
                    'lot_number' => 'FOOD-LOT-LINK-001',
                    'serial_number' => null,
                    'expires_on' => '2026-12-20',
                    'received_quantity' => '1.0000',
                    'remaining_quantity' => '0.5000',
                    'origin_unit_id' => null,
                    'source_type' => 'purchase_receipt_item',
                    'source_id' => null,
                    'source_item_id' => null,
                    'created_by' => $owner->getKey(),
                    'received_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'product_id' => $productId,
                    'warehouse_id' => $otherWarehouseId,
                    'tracking_mode' => 'lot',
                    'lot_number' => 'FOOD-LOT-LINK-001',
                    'serial_number' => null,
                    'expires_on' => '2027-02-01',
                    'received_quantity' => '90.0000',
                    'remaining_quantity' => '90.0000',
                    'origin_unit_id' => null,
                    'source_type' => 'purchase_receipt_item',
                    'source_id' => null,
                    'source_item_id' => null,
                    'created_by' => $owner->getKey(),
                    'received_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'product_id' => $productId,
                    'warehouse_id' => $mainWarehouseId,
                    'tracking_mode' => 'lot',
                    'lot_number' => 'FOOD-BATCH-LINK-001',
                    'serial_number' => null,
                    'expires_on' => '2027-01-20',
                    'received_quantity' => '7.0000',
                    'remaining_quantity' => '6.0000',
                    'origin_unit_id' => null,
                    'source_type' => 'production_output',
                    'source_id' => null,
                    'source_item_id' => null,
                    'created_by' => $owner->getKey(),
                    'received_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'product_id' => $productId,
                    'warehouse_id' => $otherWarehouseId,
                    'tracking_mode' => 'lot',
                    'lot_number' => 'FOOD-BATCH-LINK-001',
                    'serial_number' => null,
                    'expires_on' => '2027-01-20',
                    'received_quantity' => '90.0000',
                    'remaining_quantity' => '90.0000',
                    'origin_unit_id' => null,
                    'source_type' => 'production_output',
                    'source_id' => null,
                    'source_item_id' => null,
                    'created_by' => $owner->getKey(),
                    'received_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);

        }

        $supplierId = (int) DB::table('operations_parties')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'FOOD-SUPPLIER-001',
            'name' => 'تأمین‌کننده محصولات تازه',
            'type' => 'supplier',
            'phone' => null,
            'email' => null,
            'status' => 'active',
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(WorkspaceIndustryWorkflowService::class);
        $lot = $service->create($workspace, $branch, $owner, [
            'record_type' => 'food_lot',
            'title' => 'محموله سیب',
            'idempotency_key' => 'industry-workflow.food-lot-linked-product.0001',
            'details' => [
                'product_reference' => 'STORE-FOOD-REF-001',
                'store_sku' => 'FOOD-STORE-SKU-001',
                'supplier_code' => 'food-supplier-001',
                'lot_reference' => 'FOOD-LOT-LINK-001',
                'received_on' => '2027-01-01',
                'expires_on' => '2027-02-01',
                'quantity_received' => 24,
                'unit' => 'kg',
            ],
        ]);

        $this->assertSame($productId, (int) $lot->linked_product_id);
        $this->assertSame($supplierId, (int) $lot->linked_supplier_party_id);
        $this->assertDatabaseHas('industry_workflow_items', [
            'id' => $lot->getKey(),
            'linked_product_id' => $productId,
            'linked_supplier_party_id' => $supplierId,
        ]);

        $unmatchedLot = $service->create($workspace, $branch, $owner, [
            'record_type' => 'food_lot',
            'title' => 'محموله بدون رهگیری انبار',
            'idempotency_key' => 'industry-workflow.food-lot-unmatched-trace.0001',
            'details' => [
                'product_reference' => 'STORE-FOOD-REF-001',
                'store_sku' => 'FOOD-STORE-SKU-001',
                'lot_reference' => 'FOOD-LOT-NO-TRACE-001',
                'received_on' => '2027-01-01',
                'expires_on' => '2027-02-01',
                'quantity_received' => 4,
                'unit' => 'kg',
            ],
        ]);

        $batch = $service->create($workspace, $branch, $owner, [
            'record_type' => 'food_batch',
            'title' => 'بچ آماده‌سازی سیب',
            'idempotency_key' => 'industry-workflow.food-batch-linked-product.0001',
            'details' => [
                'product_reference' => 'STORE-FOOD-REF-001',
                'store_sku' => 'FOOD-STORE-SKU-001',
                'batch_reference' => 'FOOD-BATCH-LINK-001',
                'planned_quantity' => 18,
                'unit' => 'kg',
                'production_date' => '2027-01-01',
                'best_before' => '2027-01-20',
            ],
        ]);
        $this->assertSame($productId, (int) $batch->linked_product_id);

        $ownerPage = $service->pageData($workspace, $branch, $owner);
        $ownerRow = collect($ownerPage['items'])->firstWhere('id', (int) $lot->getKey());
        $this->assertSame([
            'id' => $productId,
            'sku' => 'FOOD-STORE-SKU-001',
            'name' => 'سیب درجه یک',
            'status' => 'active',
            'unit' => 'kg',
            'trackingMode' => 'lot',
            'branchOnHand' => '12.5000',
        ], $ownerRow['linkedProduct']);
        $this->assertSame([
            'id' => $supplierId,
            'code' => 'FOOD-SUPPLIER-001',
            'name' => 'تأمین‌کننده محصولات تازه',
            'status' => 'active',
        ], $ownerRow['linkedSupplier']);
        if (Schema::hasColumn('operations_inventory_traceability_units', 'kind')) {
            $this->assertSame([
                'matched' => true,
                'lotNumber' => 'FOOD-LOT-LINK-001',
                'traceUnitCount' => 1,
                'physicalRemaining' => '12.5000',
                'earliestExpiry' => '2027-02-01',
                'latestExpiry' => '2027-02-01',
                'expiredRemaining' => '0.0000',
                'expiredUnitCount' => 0,
                'expiryMismatch' => false,
            ], $ownerRow['linkedInventoryLot']);
        } else {
            $this->assertSame([
                'matched' => true,
                'lotNumber' => 'FOOD-LOT-LINK-001',
                'traceUnitCount' => 3,
                'physicalRemaining' => '12.5000',
                'earliestExpiry' => '2026-12-20',
                'latestExpiry' => '2027-02-01',
                'expiredRemaining' => '0.5000',
                'expiredUnitCount' => 1,
                'expiryMismatch' => true,
            ], $ownerRow['linkedInventoryLot']);
        }

        $unmatchedRow = collect($ownerPage['items'])->firstWhere('id', (int) $unmatchedLot->getKey());
        $this->assertSame([
            'matched' => false,
            'lotNumber' => 'FOOD-LOT-NO-TRACE-001',
            'traceUnitCount' => 0,
            'physicalRemaining' => '0.0000',
            'earliestExpiry' => null,
            'latestExpiry' => null,
            'expiredRemaining' => '0.0000',
            'expiredUnitCount' => 0,
            'expiryMismatch' => null,
        ], $unmatchedRow['linkedInventoryLot']);

        $ownerBatchRow = collect($ownerPage['items'])->firstWhere('id', (int) $batch->getKey());
        $this->assertSame($ownerRow['linkedProduct'], $ownerBatchRow['linkedProduct']);
        $this->assertSame([
            'matched' => true,
            'lotNumber' => 'FOOD-BATCH-LINK-001',
            'traceUnitCount' => 1,
            'physicalRemaining' => '6.0000',
            'earliestExpiry' => '2027-01-20',
            'latestExpiry' => '2027-01-20',
            'expiredRemaining' => '0.0000',
            'expiredUnitCount' => 0,
            'expiryMismatch' => false,
        ], $ownerBatchRow['linkedInventoryLot']);

        $export = $service->reportExportData($workspace, $branch, $owner);
        $selectedColumns = $export['query']->getQuery()->columns ?? [];
        $this->assertNotContains('details->store_sku as detail_store_sku', $selectedColumns);
        $this->assertNotContains('details->supplier_code as detail_supplier_code', $selectedColumns);

        DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $productId)
            ->update(['status' => 'inactive']);
        DB::table('operations_parties')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $supplierId)
            ->update(['status' => 'inactive']);

        $inactiveProductPage = $service->pageData($workspace, $branch, $owner);
        $inactiveProductRow = collect($inactiveProductPage['items'])->firstWhere('id', (int) $lot->getKey());
        $this->assertSame('inactive', $inactiveProductRow['linkedProduct']['status']);
        $inactiveBatchPage = collect($inactiveProductPage['items'])->firstWhere('id', (int) $batch->getKey());
        $this->assertSame('inactive', $inactiveBatchPage['linkedProduct']['status']);
        $this->assertSame('inactive', $inactiveProductRow['linkedSupplier']['status']);

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'food_lot',
                'title' => 'محموله با تأمین‌کننده غیرفعال',
                'idempotency_key' => 'industry-workflow.food-lot-inactive-linked-supplier.0001',
                'details' => [
                    'product_reference' => 'STORE-FOOD-REF-001',
                    'supplier_code' => 'FOOD-SUPPLIER-001',
                    'lot_reference' => 'FOOD-LOT-INACTIVE-SUPPLIER-002',
                    'received_on' => '2027-01-01',
                    'expires_on' => '2027-02-01',
                    'quantity_received' => 6,
                    'unit' => 'kg',
                ],
            ]);
            $this->fail('A new food lot cannot link to an inactive Operations supplier.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.supplier_code', $exception->errors());
        }

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'food_lot',
                'title' => 'محموله با طرف تجاری نامعتبر',
                'idempotency_key' => 'industry-workflow.food-lot-customer-as-supplier.0001',
                'details' => [
                    'product_reference' => 'STORE-FOOD-REF-001',
                    'supplier_code' => 'FOOD-CUSTOMER-001',
                    'lot_reference' => 'FOOD-LOT-CUSTOMER-SUPPLIER-002',
                    'received_on' => '2027-01-01',
                    'expires_on' => '2027-02-01',
                    'quantity_received' => 6,
                    'unit' => 'kg',
                ],
            ]);
            $this->fail('A customer-only Operations party cannot be linked as a food supplier.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.supplier_code', $exception->errors());
        }

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'food_lot',
                'title' => 'محموله کالای غیرفعال',
                'idempotency_key' => 'industry-workflow.food-lot-inactive-linked-product.0001',
                'details' => [
                    'product_reference' => 'STORE-FOOD-REF-001',
                    'store_sku' => 'FOOD-STORE-SKU-001',
                    'lot_reference' => 'FOOD-LOT-LINK-002',
                    'received_on' => '2027-01-01',
                    'expires_on' => '2027-02-01',
                    'quantity_received' => 12,
                    'unit' => 'kg',
                ],
            ]);
            $this->fail('A new food lot cannot link to an inactive Store product.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.store_sku', $exception->errors());
        }

        $roleKey = 'food.workflow.without.operations.view';
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $roleKey,
            'name' => 'مدیر گردش‌کار بدون مشاهده عملیات',
            'permissions' => json_encode([
                'workspace.view',
                'branches.view',
                'industry_workflows.view',
                'industry_workflows.manage',
            ], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['role' => $roleKey, 'updated_at' => now()]);
        $this->grantBranchScopedIndustryWorkflowAccess($tenant, $workspace, $branch, $owner);

        $restrictedDefinition = $service->definition($workspace, $branch, $owner);
        $this->assertArrayNotHasKey(
            'store_sku',
            $restrictedDefinition['record_types']['food_lot']['fields'],
        );
        $this->assertArrayNotHasKey(
            'supplier_code',
            $restrictedDefinition['record_types']['food_lot']['fields'],
        );
        $this->assertArrayNotHasKey(
            'store_sku',
            $restrictedDefinition['record_types']['food_batch']['fields'],
        );

        $restrictedPage = $service->pageData($workspace, $branch, $owner);
        $restrictedRecordType = collect($restrictedPage['definition']['recordTypes'])
            ->firstWhere('key', 'food_lot');
        $this->assertFalse(collect($restrictedRecordType['fields'])->contains(
            static fn (array $field): bool => in_array($field['key'], ['store_sku', 'supplier_code'], true),
        ));

        $restrictedRow = collect($restrictedPage['items'])->firstWhere('id', (int) $lot->getKey());
        $this->assertNotNull($restrictedRow);
        $this->assertNull($restrictedRow['linkedProduct']);
        $this->assertNull($restrictedRow['linkedSupplier']);
        $this->assertNull($restrictedRow['linkedInventoryLot']);
        $restrictedBatchRow = collect($restrictedPage['items'])->firstWhere('id', (int) $batch->getKey());
        $this->assertNull($restrictedBatchRow['linkedProduct']);
        $this->assertNull($restrictedBatchRow['linkedInventoryLot']);
        $this->assertArrayNotHasKey('store_sku', $restrictedRow['editableDetails']);
        $this->assertArrayNotHasKey('supplier_code', $restrictedRow['editableDetails']);
        $this->assertFalse(collect($restrictedRow['details'])->contains(
            static fn (array $detail): bool => in_array($detail['key'], ['store_sku', 'supplier_code'], true),
        ));

        try {
            $service->updateDetails(
                $workspace,
                $branch,
                $lot,
                $owner,
                ['store_sku' => ''],
                1,
                'industry-workflow.food-lot-unlink-without-operations-view.0001',
            );
            $this->fail('Clearing a canonical Store product link requires operations.view.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('industry_workflow_items', [
                'id' => $lot->getKey(),
                'linked_product_id' => $productId,
                'revision' => 1,
            ]);
        }

        try {
            $service->updateDetails(
                $workspace,
                $branch,
                $lot,
                $owner,
                ['supplier_code' => ''],
                1,
                'industry-workflow.food-lot-unlink-supplier-without-operations-view.0001',
            );
            $this->fail('Clearing a canonical Operations supplier link requires operations.view.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('industry_workflow_items', [
                'id' => $lot->getKey(),
                'linked_supplier_party_id' => $supplierId,
                'revision' => 1,
            ]);
        }

        $updatedWithoutOperationsView = $service->updateDetails(
            $workspace,
            $branch,
            $lot,
            $owner,
            ['quality_reference' => 'FOOD-QC-REVIEW-001'],
            1,
            'industry-workflow.food-lot-edit-without-operations-view.0001',
        );
        $this->assertSame($productId, (int) $updatedWithoutOperationsView->linked_product_id);
        $this->assertSame($supplierId, (int) $updatedWithoutOperationsView->linked_supplier_party_id);
        $this->assertSame('FOOD-QC-REVIEW-001', $updatedWithoutOperationsView->details['quality_reference']);

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'food_lot',
                'title' => 'محموله بدون مجوز مشاهده کالا',
                'idempotency_key' => 'industry-workflow.food-lot-linked-product-denied.0001',
                'details' => [
                    'product_reference' => 'STORE-FOOD-REF-001',
                    'store_sku' => 'FOOD-STORE-SKU-001',
                    'lot_reference' => 'FOOD-LOT-LINK-003',
                    'received_on' => '2027-01-01',
                    'expires_on' => '2027-02-01',
                    'quantity_received' => 8,
                    'unit' => 'kg',
                ],
            ]);
            $this->fail('Linking a Store product requires operations.view.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('industry_workflow_items', [
                'idempotency_key' => 'industry-workflow.food-lot-linked-product-denied.0001',
            ]);
        }

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'food_lot',
                'title' => 'محموله بدون مجوز مشاهده تأمین‌کننده',
                'idempotency_key' => 'industry-workflow.food-lot-supplier-link-denied.0001',
                'details' => [
                    'product_reference' => 'STORE-FOOD-REF-001',
                    'supplier_code' => 'FOOD-SUPPLIER-001',
                    'lot_reference' => 'FOOD-LOT-LINK-DENIED-SUPPLIER-003',
                    'received_on' => '2027-01-01',
                    'expires_on' => '2027-02-01',
                    'quantity_received' => 8,
                    'unit' => 'kg',
                ],
            ]);
            $this->fail('Linking an Operations supplier requires operations.view.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('industry_workflow_items', [
                'idempotency_key' => 'industry-workflow.food-lot-supplier-link-denied.0001',
            ]);
        }
    }

    public function test_food_retail_report_aggregates_expiry_and_batch_yield_only_for_selected_branch(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.confectionery');
        $service = app(WorkspaceIndustryWorkflowService::class);
        $today = now()->startOfDay();

        $makeLot = function (string $suffix, ?string $expiresOn) use (
            $service,
            $workspace,
            $branch,
            $owner,
            $today,
        ): IndustryWorkflowItem {
            $details = [
                'product_reference' => 'STORE-FOOD-ANALYTICS-001',
                'lot_reference' => 'FOOD-ANALYTICS-LOT-'.$suffix,
                'received_on' => $today->copy()->subDays(30)->toDateString(),
                'quantity_received' => 10,
                'unit' => 'kg',
            ];
            if ($expiresOn !== null) {
                $details['expires_on'] = $expiresOn;
            }

            return $service->create($workspace, $branch, $owner, [
                'record_type' => 'food_lot',
                'title' => 'محموله گزارش '.$suffix,
                'idempotency_key' => 'industry-workflow.food-analytics-lot-'.$suffix.'.0001',
                'details' => $details,
            ]);
        };

        $expiredLot = $makeLot('EXPIRED', $today->copy()->subDay()->toDateString());
        $qualityHoldLot = $service->transition(
            $workspace,
            $branch,
            $expiredLot,
            $owner,
            'quality_hold',
            1,
            'industry-workflow.food-analytics-quality-hold.0001',
        );
        $this->assertSame('quality_hold', $qualityHoldLot->status);

        $soonLot = $makeLot('SOON', $today->copy()->addDays(3)->toDateString());
        $laterLot = $makeLot('LATER', $today->copy()->addDays(20)->toDateString());
        $makeLot('NO-EXPIRY', null);

        $makeBatch = function (
            string $suffix,
            string $unit,
            string $planned,
            string $actual,
            string $waste,
        ) use ($service, $workspace, $branch, $owner): IndustryWorkflowItem {
            return $service->create($workspace, $branch, $owner, [
                'record_type' => 'food_batch',
                'title' => 'بچ گزارش '.$suffix,
                'idempotency_key' => 'industry-workflow.food-analytics-batch-'.$suffix.'.0001',
                'details' => [
                    'product_reference' => 'STORE-FOOD-ANALYTICS-001',
                    'batch_reference' => 'FOOD-ANALYTICS-BATCH-'.$suffix,
                    'planned_quantity' => $planned,
                    'actual_quantity' => $actual,
                    'waste_quantity' => $waste,
                    'unit' => $unit,
                ],
            ]);
        };

        $firstKgBatch = $makeBatch('KG-01', 'kg', '10.0000', '8.0000', '2.0000');
        $secondKgBatch = $makeBatch('KG-02', 'kg', '20.0000', '17.0000', '3.0000');
        $makeBatch('PCS-01', 'عدد', '5.0000', '4.0000', '1.0000');

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'food_batch',
                'title' => 'بچ با شناسه تکراری',
                'idempotency_key' => 'industry-workflow.food-analytics-duplicate-batch.0001',
                'details' => [
                    'product_reference' => 'STORE-FOOD-ANALYTICS-001',
                    'batch_reference' => strtolower((string) $firstKgBatch->details['batch_reference']),
                    'planned_quantity' => '3.0000',
                    'unit' => 'kg',
                ],
            ]);
            $this->fail('Food batch references must be unique without regard to letter case within a branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.batch_reference', $exception->errors());
        }

        try {
            $service->updateDetails(
                $workspace,
                $branch,
                $secondKgBatch,
                $owner,
                ['batch_reference' => strtolower((string) $firstKgBatch->details['batch_reference'])],
                1,
                'industry-workflow.food-analytics-update-duplicate-batch.0001',
            );
            $this->fail('A Food batch update cannot reuse another batch reference in the same branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.batch_reference', $exception->errors());
        }

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'food_lot',
                'title' => 'محموله با شناسه تکراری',
                'idempotency_key' => 'industry-workflow.food-analytics-duplicate-lot.0001',
                'details' => [
                    'product_reference' => 'STORE-FOOD-ANALYTICS-001',
                    'lot_reference' => strtolower((string) $soonLot->details['lot_reference']),
                    'received_on' => $today->copy()->subDays(30)->toDateString(),
                    'expires_on' => $today->copy()->addDays(4)->toDateString(),
                    'quantity_received' => 2,
                    'unit' => 'kg',
                ],
            ]);
            $this->fail('Food lot references must be unique without regard to letter case within a branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.lot_reference', $exception->errors());
        }

        try {
            $service->updateDetails(
                $workspace,
                $branch,
                $laterLot,
                $owner,
                ['lot_reference' => strtolower((string) $soonLot->details['lot_reference'])],
                1,
                'industry-workflow.food-analytics-update-duplicate-lot.0001',
            );
            $this->fail('A Food lot update cannot reuse another lot reference in the same branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.lot_reference', $exception->errors());
        }

        // Legacy/corrupt rows must be isolated from the summary rather than
        // causing every Food Retail report request to fail.
        DB::table('industry_workflow_items')->insert([
            [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'linked_sales_order_id' => null,
                'linked_product_id' => null,
                'domain_key' => 'food_retail',
                'record_type' => 'food_lot',
                'reference' => 'FOOD-ANALYTICS-INVALID-EXPIRY',
                'title' => 'محموله با تاریخ قدیمی نامعتبر',
                'status' => 'received',
                'details' => json_encode([
                    'product_reference' => 'STORE-FOOD-ANALYTICS-001',
                    'lot_reference' => 'FOOD-ANALYTICS-INVALID-EXPIRY',
                    'received_on' => $today->copy()->subDays(30)->toDateString(),
                    'expires_on' => 'not-a-date',
                    'quantity_received' => 3,
                    'unit' => 'kg',
                ], JSON_THROW_ON_ERROR),
                'revision' => 1,
                'created_by' => $owner->getKey(),
                'updated_by' => $owner->getKey(),
                'idempotency_key' => 'industry-workflow.food-analytics-invalid-expiry.0001',
                'payload_hash' => hash('sha256', 'food-analytics-invalid-expiry'),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'linked_sales_order_id' => null,
                'linked_product_id' => null,
                'domain_key' => 'food_retail',
                'record_type' => 'food_batch',
                'reference' => 'FOOD-ANALYTICS-INVALID-BATCH',
                'title' => 'بچ با مقدار قدیمی نامعتبر',
                'status' => 'planned',
                'details' => json_encode([
                    'product_reference' => 'STORE-FOOD-ANALYTICS-001',
                    'batch_reference' => 'FOOD-ANALYTICS-INVALID-BATCH',
                    'planned_quantity' => '5.0000',
                    'actual_quantity' => 'not-a-number',
                    'waste_quantity' => '1.0000',
                    'unit' => 'جعبه',
                ], JSON_THROW_ON_ERROR),
                'revision' => 1,
                'created_by' => $owner->getKey(),
                'updated_by' => $owner->getKey(),
                'idempotency_key' => 'industry-workflow.food-analytics-invalid-batch.0001',
                'payload_hash' => hash('sha256', 'food-analytics-invalid-batch'),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دیگر مواد غذایی',
            'code' => 'FOODREPORT02',
        ]);
        $otherBranchService = $service->create($workspace, $otherBranch, $owner, [
            'record_type' => 'food_lot',
            'title' => 'محموله منقضی شعبه دیگر',
            'idempotency_key' => 'industry-workflow.food-analytics-other-branch.0001',
            'details' => [
                'product_reference' => 'STORE-FOOD-ANALYTICS-001',
                'lot_reference' => strtolower((string) $soonLot->details['lot_reference']),
                'received_on' => $today->copy()->subDays(30)->toDateString(),
                'expires_on' => $today->copy()->subDay()->toDateString(),
                'quantity_received' => 100,
                'unit' => 'kg',
            ],
        ]);
        $this->assertSame((int) $otherBranch->getKey(), (int) $otherBranchService->branch_id);

        $report = $service->reportData($workspace, $branch, $owner);
        $analytics = $report['foodRetailAnalytics'];

        $this->assertNotNull($analytics);
        $this->assertSame(5, $analytics['lotExpiry']['totalLots']);
        $this->assertSame(1, $analytics['lotExpiry']['expired']);
        $this->assertSame(1, $analytics['lotExpiry']['expiresWithin7Days']);
        $this->assertSame(1, $analytics['lotExpiry']['expiresWithin8To30Days']);
        $this->assertSame(1, $analytics['lotExpiry']['missingExpiry']);
        $this->assertSame(1, $analytics['lotExpiry']['qualityHold']);
        $this->assertSame(1, $analytics['lotExpiry']['invalidExpiry']);
        $this->assertSame(1, $analytics['invalidBatchCount']);
        $this->assertFalse(collect($analytics['batchTotals'])->contains(
            static fn (array $row): bool => $row['unit'] === 'جعبه',
        ));

        $kgTotals = collect($analytics['batchTotals'])->firstWhere('unit', 'kg');
        $this->assertNotNull($kgTotals);
        $this->assertSame(2, $kgTotals['records']);
        $this->assertSame('30.0000', $kgTotals['plannedQuantity']);
        $this->assertSame('25.0000', $kgTotals['actualQuantity']);
        $this->assertSame('5.0000', $kgTotals['wasteQuantity']);

        $pieceTotals = collect($analytics['batchTotals'])->firstWhere('unit', 'عدد');
        $this->assertNotNull($pieceTotals);
        $this->assertSame(1, $pieceTotals['records']);
        $this->assertSame('5.0000', $pieceTotals['plannedQuantity']);
        $this->assertSame('4.0000', $pieceTotals['actualQuantity']);
        $this->assertSame('1.0000', $pieceTotals['wasteQuantity']);
    }

    public function test_food_retail_pack_settings_enforce_expiry_and_quality_policy_before_release(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.confectionery');
        app(InstallWorkspaceIndustryPack::class)->configureSettings($workspace, $owner, [
            'default_period' => 'month',
            'compare_previous_period' => false,
            'require_expiry_date' => true,
            'minimum_remaining_shelf_life_days' => 5,
            'require_quality_reference_before_release' => true,
        ]);

        $service = app(WorkspaceIndustryWorkflowService::class);
        $baseDetails = [
            'product_reference' => 'STORE-FOOD-001',
            'lot_reference' => 'FOOD-LOT-001',
            'received_on' => '2027-01-01',
            'quantity_received' => 25,
            'unit' => 'kg',
        ];

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'food_lot',
                'title' => 'محموله بدون تاریخ انقضا',
                'idempotency_key' => 'industry-workflow.food-expiry-required.0001',
                'details' => $baseDetails,
            ]);
            $this->fail('A Workspace policy can require an expiry date at lot intake.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.expires_on', $exception->errors());
        }

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'food_lot',
                'title' => 'محموله با ماندگاری ناکافی',
                'idempotency_key' => 'industry-workflow.food-expiry-short.0001',
                'details' => [...$baseDetails, 'expires_on' => '2027-01-04'],
            ]);
            $this->fail('The minimum remaining shelf-life setting must be enforced at intake.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.expires_on', $exception->errors());
        }

        $lot = $service->create($workspace, $branch, $owner, [
            'record_type' => 'food_lot',
            'title' => 'محموله قابل بررسی',
            'idempotency_key' => 'industry-workflow.food-expiry-valid.0001',
            'details' => [...$baseDetails, 'expires_on' => '2027-01-08'],
        ]);

        $inspected = $service->transition(
            $workspace,
            $branch,
            $lot,
            $owner,
            'inspected',
            1,
            'industry-workflow.food-quality-inspected.0001',
        );

        try {
            $service->transition(
                $workspace,
                $branch,
                $inspected,
                $owner,
                'available',
                2,
                'industry-workflow.food-quality-release.0001',
            );
            $this->fail('Food lots must have a quality reference before release when the Workspace policy requires it.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.quality_reference', $exception->errors());
        }

        $this->assertSame('inspected', $lot->fresh()->status);

        $productionDate = now()->addDay()->toDateString();
        $shortBestBefore = now()->addDays(4)->toDateString();
        $validBestBefore = now()->addDays(8)->toDateString();
        $batchDetails = [
            'product_reference' => 'STORE-FOOD-BATCH-001',
            'batch_reference' => 'FOOD-BATCH-POLICY-001',
            'production_date' => $productionDate,
            'planned_quantity' => '10.0000',
            'unit' => 'kg',
        ];

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'food_batch',
                'title' => 'بچ بدون بهترین زمان مصرف',
                'idempotency_key' => 'industry-workflow.food-batch-expiry-required.0001',
                'details' => $batchDetails,
            ]);
            $this->fail('The Workspace expiry policy must require a best-before date for a food batch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.best_before', $exception->errors());
        }

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'food_batch',
                'title' => 'بچ با ماندگاری ناکافی',
                'idempotency_key' => 'industry-workflow.food-batch-expiry-short.0001',
                'details' => [...$batchDetails, 'best_before' => $shortBestBefore],
            ]);
            $this->fail('The minimum shelf-life policy must apply to a food batch best-before date.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.best_before', $exception->errors());
        }

        $batch = $service->create($workspace, $branch, $owner, [
            'record_type' => 'food_batch',
            'title' => 'بچ آماده کنترل کیفیت',
            'idempotency_key' => 'industry-workflow.food-batch-expiry-valid.0001',
            'details' => [...$batchDetails, 'best_before' => $validBestBefore],
        ]);
        $preparingBatch = $service->transition(
            $workspace,
            $branch,
            $batch,
            $owner,
            'preparing',
            1,
            'industry-workflow.food-batch-preparing.0001',
        );

        try {
            $service->transition(
                $workspace,
                $branch,
                $preparingBatch,
                $owner,
                'produced',
                2,
                'industry-workflow.food-batch-produced-without-actual.0001',
            );
            $this->fail('A food batch cannot be marked produced until actual output is recorded.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.actual_quantity', $exception->errors());
        }

        $withActualOutput = $service->updateDetails(
            $workspace,
            $branch,
            $preparingBatch,
            $owner,
            ['actual_quantity' => '8.0000', 'waste_quantity' => '2.0000'],
            2,
            'industry-workflow.food-batch-actual-output.0001',
        );
        $producedBatch = $service->transition(
            $workspace,
            $branch,
            $withActualOutput,
            $owner,
            'produced',
            3,
            'industry-workflow.food-batch-produced.0001',
        );

        try {
            $service->transition(
                $workspace,
                $branch,
                $producedBatch,
                $owner,
                'released',
                4,
                'industry-workflow.food-batch-release-without-quality.0001',
            );
            $this->fail('A Workspace quality policy must block food batch release without a quality reference.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.quality_check_reference', $exception->errors());
        }

        $qualityCheckedBatch = $service->updateDetails(
            $workspace,
            $branch,
            $producedBatch,
            $owner,
            ['quality_check_reference' => 'FOOD-BATCH-QC-001'],
            4,
            'industry-workflow.food-batch-quality-reference.0001',
        );
        $releasedBatch = $service->transition(
            $workspace,
            $branch,
            $qualityCheckedBatch,
            $owner,
            'released',
            5,
            'industry-workflow.food-batch-release.0001',
        );
        $this->assertSame('released', $releasedBatch->status);
        $this->assertDatabaseCount('industry_workflow_items', 2);
    }

    public function test_distribution_pack_settings_gate_partial_delivery_and_proof_of_delivery(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.distribution');
        app(InstallWorkspaceIndustryPack::class)->configureSettings($workspace, $owner, [
            'default_period' => 'month',
            'compare_previous_period' => false,
            'allow_partial_delivery' => false,
            'require_proof_of_delivery' => true,
        ]);

        $service = app(WorkspaceIndustryWorkflowService::class);
        $this->createDistributionSalesOrder($tenant, $workspace, $branch, $owner, 'ORDER-POLICY-001');
        $run = $service->create($workspace, $branch, $owner, [
            'record_type' => 'delivery_run',
            'title' => 'سری ارسال آزمایشی',
            'idempotency_key' => 'industry-workflow.distribution-run-policy.0001',
            'details' => [
                'route_name' => 'مسیر مرکزی',
                'driver_name' => 'راننده نمونه',
                'dispatch_date' => '2027-01-01',
                'stop_count' => 1,
            ],
        ]);
        $stop = $service->create($workspace, $branch, $owner, [
            'record_type' => 'delivery_stop',
            'title' => 'توقف تحویل آزمایشی',
            'idempotency_key' => 'industry-workflow.distribution-stop-policy.0001',
            'details' => [
                'run_reference' => $run->reference,
                'stop_sequence' => 1,
                'customer_reference' => 'CUSTOMER-POLICY-001',
                'order_reference' => 'ORDER-POLICY-001',
            ],
        ]);

        $planned = $service->transition(
            $workspace,
            $branch,
            $run,
            $owner,
            'planned',
            1,
            'industry-workflow.distribution-run-plan.0001',
        );
        $dispatched = $service->transition(
            $workspace,
            $branch,
            $planned,
            $owner,
            'dispatched',
            2,
            'industry-workflow.distribution-run-dispatch.0001',
        );
        $arrived = $service->transition(
            $workspace,
            $branch,
            $stop,
            $owner,
            'arrived',
            1,
            'industry-workflow.distribution-stop-arrive.0001',
        );

        try {
            $service->transition(
                $workspace,
                $branch,
                $arrived,
                $owner,
                'partially_delivered',
                2,
                'industry-workflow.distribution-stop-partial.0001',
            );
            $this->fail('Partial delivery must be blocked when disabled by the pack settings.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        try {
            $service->transition(
                $workspace,
                $branch,
                $arrived,
                $owner,
                'delivered',
                2,
                'industry-workflow.distribution-stop-delivered.0001',
            );
            $this->fail('Delivery must have a proof reference when the pack setting requires one.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.proof_of_delivery_reference', $exception->errors());
        }

        $this->assertSame('dispatched', $dispatched->fresh()->status);
        $this->assertSame('arrived', $stop->fresh()->status);
        $this->assertDatabaseCount('industry_workflow_events', 5);
    }

    public function test_bakery_pack_settings_enforce_the_configured_waste_threshold_before_production_close(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('industrial.bakery_grains');
        app(InstallWorkspaceIndustryPack::class)->configureSettings($workspace, $owner, [
            'default_period' => 'month',
            'compare_previous_period' => false,
            'maximum_waste_percentage' => 10,
        ]);

        $service = app(WorkspaceIndustryWorkflowService::class);
        $batch = $service->create($workspace, $branch, $owner, [
            'record_type' => 'production_batch',
            'title' => 'بچ تولید با ضایعات بالاتر از حد',
            'idempotency_key' => 'industry-workflow.bakery-waste-policy.0001',
            'details' => [
                'product_name' => 'محصول نانوایی',
                'planned_quantity' => 100,
                'actual_quantity' => 82,
                'waste_quantity' => 15,
                'production_lot' => 'BAKERY-LOT-POLICY-001',
                'production_date' => '2026-12-21',
                'unit' => 'kg',
            ],
        ]);

        $preparing = $service->transition(
            $workspace,
            $branch,
            $batch,
            $owner,
            'preparing',
            1,
            'industry-workflow.bakery-start.0001',
        );

        try {
            $service->transition(
                $workspace,
                $branch,
                $preparing,
                $owner,
                'produced',
                2,
                'industry-workflow.bakery-produced.0001',
            );
            $this->fail('The configured waste percentage must be enforced before production is marked complete.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.waste_quantity', $exception->errors());
        }

        $this->assertSame('preparing', $batch->fresh()->status);
        $this->assertDatabaseCount('industry_workflow_events', 2);
    }

    public function test_auto_service_labor_entries_require_manager_approval_and_reject_overlaps(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.auto_service');
        $service = app(WorkspaceIndustryWorkflowService::class);
        $orderData = $this->autoServiceCaseData('industry-workflow.auto-labor.parent.0001');
        $orderData['details'] = [
            ...$orderData['details'],
            'inspection_summary' => 'بازرسی اولیه خودرو انجام شد',
            'estimate_reference' => 'AUTO-LABOR-ESTIMATE-001',
            'customer_approval_reference' => 'AUTO-LABOR-APPROVAL-001',
            'technician' => 'تکنسین ارشد',
        ];
        $order = $service->create($workspace, $branch, $owner, $orderData);
        $inspection = $service->transition(
            $workspace, $branch, $order, $owner, 'inspection', 1,
            'industry-workflow.auto-labor.parent-inspection.0001',
        );
        $estimatePending = $service->transition(
            $workspace, $branch, $inspection, $owner, 'estimate_pending', 2,
            'industry-workflow.auto-labor.parent-estimate.0001',
        );
        $approvedOrder = $service->transition(
            $workspace, $branch, $estimatePending, $owner, 'approved', 3,
            'industry-workflow.auto-labor.parent-approved.0001',
        );
        $inService = $service->transition(
            $workspace, $branch, $approvedOrder, $owner, 'in_service', 4,
            'industry-workflow.auto-labor.parent-in-service.0001',
        );

        $now = now();
        $startedAt = $now->copy()->subHours(8)->format('Y-m-d H:i:s');
        $endedAt = $now->copy()->subHours(6)->format('Y-m-d H:i:s');

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'labor_entry',
                'idempotency_key' => 'industry-workflow.auto-labor.sub-minute-rejected.0001',
                'details' => [
                    'service_order_reference' => $inService->reference,
                    'technician' => 'تکنسین با دقت ثانیه‌ای',
                    'work_type' => 'testing',
                    'started_at' => $now->copy()->subHours(10)->format('Y-m-d H:i:s'),
                    'ended_at' => $now->copy()->subHours(9)->addSeconds(30)->format('Y-m-d H:i:s'),
                    'break_minutes' => 0,
                ],
            ]);
            $this->fail('Auto Service labor intervals must use whole-minute precision.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.ended_at', $exception->errors());
        }

        $ledgerCount = DB::table('ledger_entries')->count();
        $movementCount = DB::table('operations_inventory_movements')->count();

        $labor = $service->create($workspace, $branch, $owner, [
            'record_type' => 'labor_entry',
            'idempotency_key' => 'industry-workflow.auto-labor.entry.0001',
            'details' => [
                'service_order_reference' => $inService->reference,
                'technician' => 'تکنسین ارشد',
                'work_type' => 'repair',
                'started_at' => $startedAt,
                'ended_at' => $endedAt,
                'break_minutes' => 15,
                'work_summary' => 'تعویض و آزمون قطعه طبق دستور کار',
            ],
        ]);

        $this->assertSame('ثبت زمان نیروی کار خودرو', $labor->title);
        $this->assertSame('draft', $labor->status);
        $this->assertSame(15, (int) $labor->details['break_minutes']);

        $submitted = $service->transition(
            $workspace, $branch, $labor, $owner, 'submitted', 1,
            'industry-workflow.auto-labor.submit.0001',
        );
        $this->assertSame('submitted', $submitted->status);

        $overlap = $service->create($workspace, $branch, $owner, [
            'record_type' => 'labor_entry',
            'idempotency_key' => 'industry-workflow.auto-labor.entry.0002',
            'details' => [
                'service_order_reference' => $inService->reference,
                'technician' => 'تکنسین ارشد',
                'work_type' => 'testing',
                'started_at' => $now->copy()->subHours(7)->format('Y-m-d H:i:s'),
                'ended_at' => $now->copy()->subHours(5)->format('Y-m-d H:i:s'),
                'break_minutes' => 0,
            ],
        ]);

        try {
            $service->transition(
                $workspace, $branch, $overlap, $owner, 'submitted', 1,
                'industry-workflow.auto-labor.overlap-submit.0001',
            );
            $this->fail('A technician cannot submit overlapping labor time in the same branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.started_at', $exception->errors());
        }
        $this->assertSame('draft', $overlap->fresh()->status);

        $roleKey = 'auto-service.labor-workflow-only';
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $roleKey,
            'name' => 'مدیر گردش‌کار بدون مجوز تأیید عملیات',
            'permissions' => json_encode([
                'workspace.view',
                'branches.view',
                'industry_workflows.view',
                'industry_workflows.manage',
            ], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['role' => $roleKey, 'updated_at' => now()]);
        $this->grantBranchScopedIndustryWorkflowAccess($tenant, $workspace, $branch, $owner);

        $restrictedPage = $service->pageData($workspace, $branch, $owner);
        $restrictedLabor = collect($restrictedPage['items'])->firstWhere('id', (int) $labor->getKey());
        $restrictedTransitions = collect($restrictedLabor['transitions'])->pluck('key')->all();
        $this->assertNotContains('approved', $restrictedTransitions);
        $this->assertNotContains('rejected', $restrictedTransitions);

        try {
            $service->transition(
                $workspace, $branch, $submitted, $owner, 'approved', 2,
                'industry-workflow.auto-labor.denied-approval.0001',
            );
            $this->fail('Approval requires operations.manage even when workflow management is granted.');
        } catch (AuthorizationException) {
            $this->assertSame('submitted', $labor->fresh()->status);
        }

        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['role' => 'owner', 'updated_at' => now()]);

        $approvedLabor = $service->transition(
            $workspace, $branch, $submitted, $owner, 'approved', 2,
            'industry-workflow.auto-labor.manager-approval.0001',
        );
        $this->assertSame('approved', $approvedLabor->status);

        try {
            $service->updateDetails(
                $workspace, $branch, $approvedLabor, $owner,
                ['work_summary' => 'تغییر پس از تأیید'],
                3, 'industry-workflow.auto-labor.edit-after-approval.0001',
            );
            $this->fail('Approved labor time entries must be immutable.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details', $exception->errors());
        }

        $this->assertSame($ledgerCount, DB::table('ledger_entries')->count());
        $this->assertSame($movementCount, DB::table('operations_inventory_movements')->count());
        $laborExportFields = IndustryWorkflowCatalog::reportExportFields('auto_service', 'labor_entry');
        $this->assertSame(['service_order_reference'], array_keys($laborExportFields));
        foreach (['technician', 'work_type', 'started_at', 'ended_at', 'break_minutes', 'work_summary'] as $privateField) {
            $this->assertArrayNotHasKey($privateField, $laborExportFields);
        }
    }

    public function test_auto_service_pack_settings_gate_promises_parts_and_vehicle_mileage(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.auto_service');
        app(InstallWorkspaceIndustryPack::class)->configureSettings($workspace, $owner, [
            'default_period' => 'month',
            'compare_previous_period' => false,
            'require_parts_summary_before_service' => true,
            'require_promised_date_before_approval' => true,
            'require_odometer_before_service' => true,
        ]);

        $data = $this->autoServiceCaseData('industry-workflow.auto-settings.create.0001');
        unset($data['details']['odometer']);
        $service = app(WorkspaceIndustryWorkflowService::class);
        $item = $service->create($workspace, $branch, $owner, $data);

        $inspection = $service->transition(
            $workspace, $branch, $item, $owner, 'inspection', 1,
            'industry-workflow.auto-settings.inspection.0001',
        );
        $inspectionDetails = $service->updateDetails(
            $workspace, $branch, $inspection, $owner,
            ['inspection_summary' => 'بازبینی اولیه ثبت شد', 'estimate_reference' => 'EST-AUTO-001'],
            2, 'industry-workflow.auto-settings.inspection-details.0001',
        );
        $estimatePending = $service->transition(
            $workspace, $branch, $inspectionDetails, $owner, 'estimate_pending', 3,
            'industry-workflow.auto-settings.estimate-pending.0001',
        );
        $approvalDetails = $service->updateDetails(
            $workspace, $branch, $estimatePending, $owner,
            ['customer_approval_reference' => 'APPROVAL-AUTO-001', 'technician' => 'کارشناس نمونه'],
            4, 'industry-workflow.auto-settings.approval-details.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $approvalDetails, $owner, 'approved', 5,
                'industry-workflow.auto-settings.approved-missing-promise.0001',
            );
            $this->fail('The configured delivery promise must exist before customer approval.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.promised_date', $exception->errors());
        }

        $withPromise = $service->updateDetails(
            $workspace, $branch, $approvalDetails, $owner,
            ['promised_date' => '2027-01-25'],
            5, 'industry-workflow.auto-settings.promise.0001',
        );
        $approved = $service->transition(
            $workspace, $branch, $withPromise, $owner, 'approved', 6,
            'industry-workflow.auto-settings.approved.0001',
        );

        $cancelledPartRequest = $service->create($workspace, $branch, $owner, [
            'record_type' => 'part_request',
            'idempotency_key' => 'industry-workflow.auto-settings.cancelled-part.0001',
            'details' => [
                'service_order_reference' => $approved->reference,
                'part_reference' => 'AUTO-SETTINGS-CANCELLED-001',
                'requested_quantity' => 1,
                'unit' => 'عدد',
                'required_by_stage' => 'in_service',
            ],
        ]);
        $service->transition(
            $workspace, $branch, $cancelledPartRequest, $owner, 'cancelled', 1,
            'industry-workflow.auto-settings.cancel-part.0001',
        );

        $withMileageForParts = $service->updateDetails(
            $workspace, $branch, $approved, $owner,
            ['odometer' => 45000],
            7, 'industry-workflow.auto-settings.parts-gate-mileage.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $withMileageForParts, $owner, 'in_service', 8,
                'industry-workflow.auto-settings.in-service-cancelled-only.0001',
            );
            $this->fail('A cancelled structured part request must not satisfy the configured parts requirement.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.parts_summary', $exception->errors());
        }

        $activePartRequest = $service->create($workspace, $branch, $owner, [
            'record_type' => 'part_request',
            'idempotency_key' => 'industry-workflow.auto-settings.active-part.0001',
            'details' => [
                'service_order_reference' => $approved->reference,
                'part_reference' => 'AUTO-SETTINGS-ACTIVE-001',
                'requested_quantity' => 2,
                'unit' => 'عدد',
                'required_by_stage' => 'in_service',
            ],
        ]);
        $this->assertSame('requested', $activePartRequest->status);

        $withoutMileage = $service->updateDetails(
            $workspace, $branch, $withMileageForParts, $owner,
            ['odometer' => null],
            8, 'industry-workflow.auto-settings.remove-mileage.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $withoutMileage, $owner, 'in_service', 9,
                'industry-workflow.auto-settings.in-service-missing-mileage.0001',
            );
            $this->fail('The configured vehicle mileage must exist even when a structured part request is active.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.odometer', $exception->errors());
        }

        $withMileage = $service->updateDetails(
            $workspace, $branch, $withoutMileage, $owner,
            ['odometer' => 45000],
            9, 'industry-workflow.auto-settings.mileage.0001',
        );
        $inService = $service->transition(
            $workspace, $branch, $withMileage, $owner, 'in_service', 10,
            'industry-workflow.auto-settings.in-service.0001',
        );

        $this->assertSame('in_service', $inService->status);
        $this->assertSame(11, (int) $inService->revision);
    }

    public function test_sports_and_beauty_settings_enforce_capacity_and_resource_requirements(): void
    {
        $service = app(WorkspaceIndustryWorkflowService::class);

        [$sportOwner, $sportTenant, $sportWorkspace, $sportBranch] = $this->industryWorkspace('commercial.sports_facility');
        app(InstallWorkspaceIndustryPack::class)->configureSettings($sportWorkspace, $sportOwner, [
            'default_period' => 'month',
            'compare_previous_period' => false,
            'require_instructor_before_confirmation' => true,
            'maximum_booking_duration_minutes' => 60,
        ]);

        $booking = $service->create($sportWorkspace, $sportBranch, $sportOwner, [
            'record_type' => 'facility_booking',
            'title' => 'رزرو کلاس ورزشی',
            'idempotency_key' => 'industry-workflow.sports-settings.booking.0001',
            'details' => [
                'facility_name' => 'سالن اصلی',
                'scheduled_at' => '2027-01-20 10:00:00',
                'duration_minutes' => 45,
                'booking_reference' => 'SPORT-BOOKING-SETTINGS-001',
            ],
        ]);

        try {
            $service->transition(
                $sportWorkspace, $sportBranch, $booking, $sportOwner, 'confirmed', 1,
                'industry-workflow.sports-settings.missing-instructor.0001',
            );
            $this->fail('The configured instructor requirement must block confirmation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.instructor_name', $exception->errors());
        }

        $withInstructor = $service->updateDetails(
            $sportWorkspace, $sportBranch, $booking, $sportOwner,
            ['instructor_name' => 'مربی مجموعه'],
            1, 'industry-workflow.sports-settings.instructor.0001',
        );

        $longBooking = $service->updateDetails(
            $sportWorkspace, $sportBranch, $withInstructor, $sportOwner,
            ['duration_minutes' => 90],
            2, 'industry-workflow.sports-settings.duration-long.0001',
        );

        try {
            $service->transition(
                $sportWorkspace, $sportBranch, $longBooking, $sportOwner, 'confirmed', 3,
                'industry-workflow.sports-settings.duration-too-long.0001',
            );
            $this->fail('A booking beyond the configured maximum duration must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.duration_minutes', $exception->errors());
        }

        $shortBooking = $service->updateDetails(
            $sportWorkspace, $sportBranch, $longBooking, $sportOwner,
            ['duration_minutes' => 60],
            3, 'industry-workflow.sports-settings.duration.0001',
        );
        $confirmed = $service->transition(
            $sportWorkspace, $sportBranch, $shortBooking, $sportOwner, 'confirmed', 4,
            'industry-workflow.sports-settings.confirmed.0001',
        );
        $this->assertSame('confirmed', $confirmed->status);

        [$beautyOwner, $beautyTenant, $beautyWorkspace, $beautyBranch] = $this->industryWorkspace('commercial.beauty_clinic');
        app(InstallWorkspaceIndustryPack::class)->configureSettings($beautyWorkspace, $beautyOwner, [
            'default_period' => 'month',
            'compare_previous_period' => false,
            'require_room_reference_before_service' => true,
            'require_commission_policy_reference_before_service' => true,
            'maximum_appointment_duration_minutes' => 60,
        ]);

        $appointment = $service->create($beautyWorkspace, $beautyBranch, $beautyOwner, [
            'record_type' => 'appointment',
            'title' => 'نوبت خدمت زیبایی',
            'idempotency_key' => 'industry-workflow.beauty-settings.appointment.0001',
            'details' => [
                'service_name' => 'خدمت نمونه',
                'specialist_name' => 'کارشناس نمونه',
                'scheduled_at' => '2027-01-20 12:00:00',
                'duration_minutes' => 90,
                'consent_reference' => 'BEAUTY-CONSENT-SETTINGS-001',
            ],
        ]);

        try {
            $service->transition(
                $beautyWorkspace, $beautyBranch, $appointment, $beautyOwner, 'confirmed', 1,
                'industry-workflow.beauty-settings.duration-too-long.0001',
            );
            $this->fail('An appointment beyond the configured maximum duration must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.duration_minutes', $exception->errors());
        }

        $shortAppointment = $service->updateDetails(
            $beautyWorkspace, $beautyBranch, $appointment, $beautyOwner,
            ['duration_minutes' => 45],
            1, 'industry-workflow.beauty-settings.duration.0001',
        );
        $confirmedAppointment = $service->transition(
            $beautyWorkspace, $beautyBranch, $shortAppointment, $beautyOwner, 'confirmed', 2,
            'industry-workflow.beauty-settings.confirmed.0001',
        );
        $checkedIn = $service->transition(
            $beautyWorkspace, $beautyBranch, $confirmedAppointment, $beautyOwner, 'checked_in', 3,
            'industry-workflow.beauty-settings.checked-in.0001',
        );

        try {
            $service->transition(
                $beautyWorkspace, $beautyBranch, $checkedIn, $beautyOwner, 'in_service', 4,
                'industry-workflow.beauty-settings.missing-room.0001',
            );
            $this->fail('The configured room requirement must block the start of service.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.room_name', $exception->errors());
        }

        $withRoom = $service->updateDetails(
            $beautyWorkspace, $beautyBranch, $checkedIn, $beautyOwner,
            ['room_name' => 'اتاق شماره یک'],
            4, 'industry-workflow.beauty-settings.room.0001',
        );

        try {
            $service->transition(
                $beautyWorkspace, $beautyBranch, $withRoom, $beautyOwner, 'in_service', 5,
                'industry-workflow.beauty-settings.missing-commission-policy.0001',
            );
            $this->fail('The configured commission-policy reference must block the start of service.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.commission_policy_reference', $exception->errors());
        }

        $withCommissionPolicy = $service->updateDetails(
            $beautyWorkspace, $beautyBranch, $withRoom, $beautyOwner,
            ['commission_policy_reference' => 'BEAUTY-COMMISSION-POLICY-001'],
            5, 'industry-workflow.beauty-settings.commission-policy.0001',
        );
        $inService = $service->transition(
            $beautyWorkspace, $beautyBranch, $withCommissionPolicy, $beautyOwner, 'in_service', 6,
            'industry-workflow.beauty-settings.in-service.0001',
        );

        $this->assertSame('in_service', $inService->status);
    }

    public function test_wood_mdf_settings_enforce_the_estimated_waste_ceiling_before_planning(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('industrial.wood_mdf');
        app(InstallWorkspaceIndustryPack::class)->configureSettings($workspace, $owner, [
            'default_period' => 'month',
            'compare_previous_period' => false,
            'maximum_waste_percentage' => 10,
        ]);

        $record = IndustryWorkflowCatalog::forRecordType('wood_mdf', 'production_job');
        $details = [
            ...$this->requiredIndustryWorkflowDetails($record),
            'work_order_reference' => 'MDF-WORK-ORDER-001',
            'formula_reference' => 'MDF-FORMULA-001',
            'waste_percent' => 15,
        ];
        $service = app(WorkspaceIndustryWorkflowService::class);
        $job = $service->create($workspace, $branch, $owner, [
            'record_type' => 'production_job',
            'title' => 'سفارش MDF با پرت بالاتر از سقف',
            'idempotency_key' => 'industry-workflow.mdf-waste-policy.0001',
            'details' => $details,
        ]);
        $measured = $service->transition(
            $workspace,
            $branch,
            $job,
            $owner,
            'measured',
            1,
            'industry-workflow.mdf-measured.0001',
        );

        try {
            $service->transition(
                $workspace,
                $branch,
                $measured,
                $owner,
                'planned',
                2,
                'industry-workflow.mdf-planned-over-waste.0001',
            );
            $this->fail('The configured MDF waste ceiling must block planning above the limit.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.waste_percent', $exception->errors());
        }

        $this->assertSame('measured', $job->fresh()->status);
    }

    public function test_recycling_pack_can_require_source_reference_before_weighing(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('industrial.recycling');
        app(InstallWorkspaceIndustryPack::class)->configureSettings($workspace, $owner, [
            'default_period' => 'month',
            'compare_previous_period' => false,
            'require_source_reference_before_weighing' => true,
        ]);

        $service = app(WorkspaceIndustryWorkflowService::class);
        $lot = $service->create($workspace, $branch, $owner, [
            'record_type' => 'material_lot',
            'title' => 'محموله قابل‌بازیافت',
            'idempotency_key' => 'industry-workflow.recycling-source-policy.0001',
            'details' => [
                'material_group' => 'paper',
                'net_weight' => 250,
                'weight_unit' => 'kg',
                'weigh_ticket_reference' => 'WEIGH-TICKET-001',
            ],
        ]);

        try {
            $service->transition(
                $workspace,
                $branch,
                $lot,
                $owner,
                'weighed',
                1,
                'industry-workflow.recycling-weigh-without-source.0001',
            );
            $this->fail('The configured traceability policy must require a source reference before weighing.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.source_reference', $exception->errors());
        }

        $this->assertSame('received', $lot->fresh()->status);
    }

    public function test_hair_salon_settings_require_schedule_and_price_references_and_limit_duration(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.hair_salon');
        app(InstallWorkspaceIndustryPack::class)->configureSettings($workspace, $owner, [
            'default_period' => 'month',
            'compare_previous_period' => false,
            'maximum_appointment_duration_minutes' => 45,
            'require_staff_schedule_reference_before_confirmation' => true,
            'require_service_price_reference_before_service' => true,
        ]);

        $service = app(WorkspaceIndustryWorkflowService::class);
        $appointment = $service->create($workspace, $branch, $owner, [
            'record_type' => 'appointment',
            'title' => 'رزرو خدمت سالن',
            'idempotency_key' => 'industry-workflow.salon-settings.appointment.0001',
            'details' => [
                'service_name' => 'خدمت نمونه',
                'staff_name' => 'کارمند نمونه',
                'scheduled_at' => '2027-01-20 10:00:00',
                'duration_minutes' => 30,
            ],
        ]);

        try {
            $service->transition(
                $workspace, $branch, $appointment, $owner, 'confirmed', 1,
                'industry-workflow.salon-settings.missing-schedule.0001',
            );
            $this->fail('The configured staff schedule reference must block confirmation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.staff_schedule_reference', $exception->errors());
        }

        $withSchedule = $service->updateDetails(
            $workspace, $branch, $appointment, $owner,
            ['staff_schedule_reference' => 'SALON-SCHEDULE-001'],
            1, 'industry-workflow.salon-settings.schedule.0001',
        );
        $longAppointment = $service->updateDetails(
            $workspace, $branch, $withSchedule, $owner,
            ['duration_minutes' => 60],
            2, 'industry-workflow.salon-settings.duration-long.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $longAppointment, $owner, 'confirmed', 3,
                'industry-workflow.salon-settings.duration-too-long.0001',
            );
            $this->fail('An appointment beyond the configured maximum duration must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.duration_minutes', $exception->errors());
        }

        $shortAppointment = $service->updateDetails(
            $workspace, $branch, $longAppointment, $owner,
            ['duration_minutes' => 45],
            3, 'industry-workflow.salon-settings.duration.0001',
        );
        $confirmed = $service->transition(
            $workspace, $branch, $shortAppointment, $owner, 'confirmed', 4,
            'industry-workflow.salon-settings.confirmed.0001',
        );
        $checkedIn = $service->transition(
            $workspace, $branch, $confirmed, $owner, 'checked_in', 5,
            'industry-workflow.salon-settings.checked-in.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $checkedIn, $owner, 'in_service', 6,
                'industry-workflow.salon-settings.missing-price.0001',
            );
            $this->fail('The configured service price reference must block service start.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.service_price_reference', $exception->errors());
        }

        $withPriceReference = $service->updateDetails(
            $workspace, $branch, $checkedIn, $owner,
            ['service_price_reference' => 'SALON-PRICE-001'],
            6, 'industry-workflow.salon-settings.price.0001',
        );
        $inService = $service->transition(
            $workspace, $branch, $withPriceReference, $owner, 'in_service', 7,
            'industry-workflow.salon-settings.in-service.0001',
        );

        $this->assertSame('in_service', $inService->status);
    }

    public function test_property_agency_settings_require_visit_schedule_and_listing_reference(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.property_agency');
        app(InstallWorkspaceIndustryPack::class)->configureSettings($workspace, $owner, [
            'default_period' => 'month',
            'compare_previous_period' => false,
            'require_visit_schedule_before_negotiation' => true,
            'require_listing_reference_before_reservation' => true,
        ]);

        $service = app(WorkspaceIndustryWorkflowService::class);
        $listing = $service->create($workspace, $branch, $owner, [
            'record_type' => 'property_listing',
            'title' => 'فایل ملک نمونه',
            'idempotency_key' => 'industry-workflow.property-settings.listing.0001',
            'details' => [
                'property_reference' => 'PROPERTY-001',
                'property_type' => 'مسکونی',
                'city_area' => 'محدوده نمونه',
                'area_sqm' => 120,
                'listing_purpose' => 'sale',
            ],
        ]);
        $published = $service->transition(
            $workspace, $branch, $listing, $owner, 'published', 1,
            'industry-workflow.property-settings.published.0001',
        );
        $visitScheduled = $service->transition(
            $workspace, $branch, $published, $owner, 'visit_scheduled', 2,
            'industry-workflow.property-settings.visit-scheduled.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $visitScheduled, $owner, 'negotiation', 3,
                'industry-workflow.property-settings.missing-visit.0001',
            );
            $this->fail('The configured visit schedule must block negotiation until a time is recorded.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.visit_at', $exception->errors());
        }

        $withVisit = $service->updateDetails(
            $workspace, $branch, $visitScheduled, $owner,
            ['visit_at' => '2027-01-20 15:00:00'],
            3, 'industry-workflow.property-settings.visit.0001',
        );
        $negotiation = $service->transition(
            $workspace, $branch, $withVisit, $owner, 'negotiation', 4,
            'industry-workflow.property-settings.negotiation.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $negotiation, $owner, 'reserved', 5,
                'industry-workflow.property-settings.missing-listing-reference.0001',
            );
            $this->fail('The configured listing reference must block reservation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.listing_reference', $exception->errors());
        }

        $withListingReference = $service->updateDetails(
            $workspace, $branch, $negotiation, $owner,
            ['listing_reference' => 'LISTING-CONTRACT-001'],
            5, 'industry-workflow.property-settings.listing-reference.0001',
        );
        $reserved = $service->transition(
            $workspace, $branch, $withListingReference, $owner, 'reserved', 6,
            'industry-workflow.property-settings.reserved.0001',
        );

        $this->assertSame('reserved', $reserved->status);
    }

    public function test_medical_practice_administrative_appointments_respect_workspace_duration_limit(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.medical_practice');
        app(InstallWorkspaceIndustryPack::class)->configureSettings($workspace, $owner, [
            'default_period' => 'month',
            'compare_previous_period' => false,
            'maximum_appointment_duration_minutes' => 60,
        ]);

        $service = app(WorkspaceIndustryWorkflowService::class);
        $appointment = $service->create($workspace, $branch, $owner, [
            'record_type' => 'appointment',
            'idempotency_key' => 'industry-workflow.medical-appointment-limit.0001',
            'details' => [
                'practitioner' => 'ارائه‌دهنده نمونه',
                'appointment_type' => 'اداری',
                'scheduled_at' => '2027-01-22 10:00:00',
                'duration_minutes' => 90,
                'confirmation_reference' => 'MEDICAL-CONFIRM-001',
            ],
        ]);

        try {
            $service->transition(
                $workspace,
                $branch,
                $appointment,
                $owner,
                'confirmed',
                1,
                'industry-workflow.medical-appointment-too-long.0001',
            );
            $this->fail('The configured maximum duration must block an overlong administrative appointment.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.duration_minutes', $exception->errors());
        }

        $shortAppointment = $service->updateDetails(
            $workspace,
            $branch,
            $appointment,
            $owner,
            ['duration_minutes' => 60],
            1,
            'industry-workflow.medical-appointment-duration.0001',
        );
        $confirmed = $service->transition(
            $workspace,
            $branch,
            $shortAppointment,
            $owner,
            'confirmed',
            2,
            'industry-workflow.medical-appointment-confirmed.0001',
        );

        $this->assertSame('confirmed', $confirmed->status);
        $this->assertSame(3, (int) $confirmed->revision);
    }

    public function test_car_wash_settings_gate_bay_staff_and_service_price_references(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.car_wash');
        app(InstallWorkspaceIndustryPack::class)->configureSettings($workspace, $owner, [
            'default_period' => 'month',
            'compare_previous_period' => false,
            'require_bay_before_assignment' => true,
            'require_wash_staff_before_service' => true,
            'require_service_price_reference_before_service' => true,
        ]);

        $service = app(WorkspaceIndustryWorkflowService::class);
        $order = $service->create($workspace, $branch, $owner, [
            'record_type' => 'service_order',
            'title' => 'سفارش شست‌وشوی خودرو',
            'idempotency_key' => 'industry-workflow.car-wash-settings.order.0001',
            'details' => [
                'vehicle_plate' => '12الف345',
                'vehicle_type' => 'سواری',
                'service_name' => 'شست‌وشوی کامل',
            ],
        ]);

        try {
            $service->transition(
                $workspace, $branch, $order, $owner, 'assigned', 1,
                'industry-workflow.car-wash-settings.missing-bay.0001',
            );
            $this->fail('The configured bay requirement must block assignment.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.bay_name', $exception->errors());
        }

        $withBay = $service->updateDetails(
            $workspace, $branch, $order, $owner,
            ['bay_name' => 'جایگاه شماره یک'],
            1, 'industry-workflow.car-wash-settings.bay.0001',
        );
        $assigned = $service->transition(
            $workspace, $branch, $withBay, $owner, 'assigned', 2,
            'industry-workflow.car-wash-settings.assigned.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $assigned, $owner, 'in_service', 3,
                'industry-workflow.car-wash-settings.missing-staff.0001',
            );
            $this->fail('The configured wash-staff reference must block service start.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.wash_staff_reference', $exception->errors());
        }

        $withStaff = $service->updateDetails(
            $workspace, $branch, $assigned, $owner,
            ['wash_staff_reference' => 'WASH-STAFF-001'],
            3, 'industry-workflow.car-wash-settings.staff.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $withStaff, $owner, 'in_service', 4,
                'industry-workflow.car-wash-settings.missing-price.0001',
            );
            $this->fail('The configured service-price reference must block service start.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.service_price_reference', $exception->errors());
        }

        $withPrice = $service->updateDetails(
            $workspace, $branch, $withStaff, $owner,
            ['service_price_reference' => 'WASH-PRICE-001'],
            4, 'industry-workflow.car-wash-settings.price.0001',
        );

        app(InstallWorkspaceIndustryPack::class)->configureSettings($workspace, $owner, [
            'default_period' => 'month',
            'compare_previous_period' => false,
            'require_bay_before_assignment' => true,
            'require_schedule_before_service' => true,
            'require_wash_staff_before_service' => true,
            'require_service_price_reference_before_service' => true,
        ]);

        try {
            $service->transition(
                $workspace, $branch, $withPrice, $owner, 'in_service', 5,
                'industry-workflow.car-wash-settings.missing-schedule.0001',
            );
            $this->fail('The configured schedule requirement must block service start.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.scheduled_at', $exception->errors());
        }

        $withSchedule = $service->updateDetails(
            $workspace, $branch, $withPrice, $owner,
            [
                'scheduled_at' => now()->addDay()->startOfHour()->toDateTimeString(),
                'duration_minutes' => 60,
            ],
            5, 'industry-workflow.car-wash-settings.schedule.0001',
        );
        $inService = $service->transition(
            $workspace, $branch, $withSchedule, $owner, 'in_service', 6,
            'industry-workflow.car-wash-settings.in-service.0001',
        );

        $this->assertSame('in_service', $inService->status);
    }

    public function test_car_wash_reschedule_rechecks_shared_bay_and_staff_availability(): void
    {
        [$owner, , $workspace, $branch] = $this->industryWorkspace('commercial.car_wash');
        $service = app(WorkspaceIndustryWorkflowService::class);

        $first = $service->create($workspace, $branch, $owner, [
            'record_type' => 'service_order',
            'title' => 'رزرو نخست جایگاه',
            'idempotency_key' => 'industry-workflow.car-wash-reschedule.first.0001',
            'details' => [
                'vehicle_plate' => 'HH-AA-5201',
                'vehicle_type' => 'سواری',
                'service_name' => 'شست‌وشوی کامل',
                'bay_name' => 'جایگاه یک',
                'wash_staff_reference' => 'WASH-TECH-01',
                'scheduled_at' => '2027-01-15 17:00:00',
                'duration_minutes' => 60,
            ],
        ]);

        $rescheduled = $service->create($workspace, $branch, $owner, [
            'record_type' => 'service_order',
            'title' => 'رزرو قابل جابه‌جایی',
            'idempotency_key' => 'industry-workflow.car-wash-reschedule.second.0001',
            'details' => [
                'vehicle_plate' => 'HH-AA-5202',
                'vehicle_type' => 'سواری',
                'service_name' => 'شست‌وشوی بدنه',
                'bay_name' => 'جایگاه دو',
                'wash_staff_reference' => 'WASH-TECH-02',
                'scheduled_at' => '2027-01-15 19:00:00',
                'duration_minutes' => 30,
            ],
        ]);

        try {
            $service->updateDetails(
                $workspace,
                $branch,
                $rescheduled,
                $owner,
                [
                    'bay_name' => 'جایگاه یک',
                    'scheduled_at' => '2027-01-15 17:30:00',
                ],
                1,
                'industry-workflow.car-wash-reschedule.conflict.0001',
            );
            $this->fail('A Car Wash reschedule must recheck the selected bay and time window.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.scheduled_at', $exception->errors());
        }

        try {
            $service->updateDetails(
                $workspace,
                $branch,
                $rescheduled,
                $owner,
                [
                    'bay_name' => 'جایگاه سه',
                    'wash_staff_reference' => 'WASH-TECH-01',
                    'scheduled_at' => '2027-01-15 17:30:00',
                ],
                1,
                'industry-workflow.car-wash-reschedule.staff-conflict.0001',
            );
            $this->fail('A Car Wash reschedule must also recheck the assigned wash staff resource.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.scheduled_at', $exception->errors());
        }

        $unchanged = $rescheduled->fresh();
        $this->assertSame(1, (int) $unchanged->revision);
        $this->assertSame('جایگاه دو', $unchanged->details['bay_name']);
        $this->assertSame('WASH-TECH-02', $unchanged->details['wash_staff_reference']);
        $this->assertSame(
            '2027-01-15 19:00:00',
            $unchanged->scheduled_at?->format('Y-m-d H:i:s'),
        );
        $this->assertSame('queued', $first->fresh()->status);

        $cancelled = $service->transition(
            $workspace,
            $branch,
            $first,
            $owner,
            'cancelled',
            1,
            'industry-workflow.car-wash-reschedule.cancel-first.0001',
        );
        $this->assertSame('cancelled', $cancelled->status);

        $replacement = $service->create($workspace, $branch, $owner, [
            'record_type' => 'service_order',
            'title' => 'رزرو جایگاه آزادشده',
            'idempotency_key' => 'industry-workflow.car-wash-reschedule.replacement.0001',
            'details' => [
                'vehicle_plate' => 'HH-AA-5203',
                'vehicle_type' => 'سواری',
                'service_name' => 'شست‌وشوی کامل',
                'bay_name' => 'جایگاه یک',
                'wash_staff_reference' => 'WASH-TECH-01',
                'scheduled_at' => '2027-01-15 17:30:00',
                'duration_minutes' => 60,
            ],
        ]);

        $this->assertSame('queued', $replacement->status);
        $this->assertSame(
            '2027-01-15 17:30:00',
            $replacement->scheduled_at?->format('Y-m-d H:i:s'),
        );
    }

    public function test_car_wash_report_aggregates_branch_schedule_and_hides_vehicle_and_staff_details(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.car_wash');
        $service = app(WorkspaceIndustryWorkflowService::class);
        $today = now()->startOfDay();

        $makeOrder = function (
            string $suffix,
            ?string $scheduledAt,
            ?int $duration,
        ) use ($service, $workspace, $branch, $owner): IndustryWorkflowItem {
            $details = [
                'vehicle_plate' => 'PRIVATE-'.$suffix,
                'vehicle_type' => 'سواری',
                'service_name' => 'شست‌وشوی گزارش '.$suffix,
                'bay_name' => 'PRIVATE-BAY-'.$suffix,
                'wash_staff_reference' => 'PRIVATE-STAFF-'.$suffix,
            ];

            if ($scheduledAt !== null) {
                $details['scheduled_at'] = $scheduledAt;
            }
            if ($duration !== null) {
                $details['duration_minutes'] = $duration;
            }

            return $service->create($workspace, $branch, $owner, [
                'record_type' => 'service_order',
                'title' => 'پرونده محرمانه کارواش '.$suffix,
                'idempotency_key' => 'industry-workflow.car-wash-report-'.$suffix.'.0001',
                'details' => $details,
            ]);
        };

        $makeOrder('PAST', $today->copy()->subDay()->toDateTimeString(), 45);
        $makeOrder('WEEK', $today->copy()->addDays(5)->toDateTimeString(), 60);

        $legacyBadDuration = $makeOrder('BAD-DURATION', $today->copy()->addDays(3)->toDateTimeString(), 30);
        $legacyDetails = $legacyBadDuration->details;
        $legacyDetails['duration_minutes'] = '30.5';
        DB::table('industry_workflow_items')
            ->where('id', $legacyBadDuration->getKey())
            ->update(['details' => json_encode($legacyDetails, JSON_THROW_ON_ERROR)]);

        $withoutSchedule = $makeOrder('ASSIGNED', null, null);
        $service->transition(
            $workspace,
            $branch,
            $withoutSchedule,
            $owner,
            'assigned',
            1,
            'industry-workflow.car-wash-report-assigned.0001',
        );

        $cancelled = $makeOrder('CANCELLED', $today->copy()->subDays(2)->toDateTimeString(), 30);
        $service->transition(
            $workspace,
            $branch,
            $cancelled,
            $owner,
            'cancelled',
            1,
            'industry-workflow.car-wash-report-cancelled.0001',
        );

        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دیگر کارواش',
            'code' => 'CARWASHREPORT02',
        ]);
        $otherBranchOrder = $service->create($workspace, $otherBranch, $owner, [
            'record_type' => 'service_order',
            'title' => 'پرونده شعبه دیگر',
            'idempotency_key' => 'industry-workflow.car-wash-report-other-branch.0001',
            'details' => [
                'vehicle_plate' => 'PRIVATE-OTHER-BRANCH',
                'vehicle_type' => 'سواری',
                'service_name' => 'شست‌وشوی شعبه دیگر',
                'bay_name' => 'PRIVATE-OTHER-BAY',
                'wash_staff_reference' => 'PRIVATE-OTHER-STAFF',
                'scheduled_at' => $today->copy()->subDays(3)->toDateTimeString(),
                'duration_minutes' => 60,
            ],
        ]);
        $this->assertSame((int) $otherBranch->getKey(), (int) $otherBranchOrder->branch_id);

        $report = $service->reportData($workspace, $branch, $owner);
        $analytics = $report['carWashAnalytics'];

        $this->assertNotNull($analytics);
        $this->assertSame(5, $analytics['totalOrders']);
        $this->assertSame(3, $analytics['queuedOrders']);
        $this->assertSame(1, $analytics['assignedOrders']);
        $this->assertSame(1, $analytics['cancelledOrders']);
        $this->assertSame(1, $analytics['overdueScheduledOrders']);
        // Both future scheduled orders count, including the one with invalid duration evidence.
        $this->assertSame(2, $analytics['upcoming7Days']);
        $this->assertSame(1, $analytics['missingScheduledAtAfterAssignment']);
        $this->assertSame(1, $analytics['scheduledWithoutDuration']);
        $this->assertSame(0, $analytics['invalidScheduledAt']);

        $analyticsJson = json_encode($analytics, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('PRIVATE-', $analyticsJson);
        $this->assertStringNotContainsString('PRIVATE-BAY-', $analyticsJson);
        $this->assertStringNotContainsString('PRIVATE-STAFF-', $analyticsJson);
        $this->assertStringNotContainsString('PRIVATE-OTHER-BRANCH', $analyticsJson);

        $this->assertArrayHasKey(
            'vehicle_type',
            IndustryWorkflowCatalog::reportExportFields('car_wash', 'service_order'),
        );
        $this->assertArrayHasKey(
            'duration_minutes',
            IndustryWorkflowCatalog::reportExportFields('car_wash', 'service_order'),
        );
        $this->assertArrayNotHasKey(
            'vehicle_plate',
            IndustryWorkflowCatalog::reportExportFields('car_wash', 'service_order'),
        );
        $this->assertArrayNotHasKey(
            'bay_name',
            IndustryWorkflowCatalog::reportExportFields('car_wash', 'service_order'),
        );
        $this->assertArrayNotHasKey(
            'wash_staff_reference',
            IndustryWorkflowCatalog::reportExportFields('car_wash', 'service_order'),
        );

        $csvResponse = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-workflows.reports.export', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]));

        $csvResponse->assertOk();
        $csvResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        // Symfony normalizes the directive order when the response is sent.
        $csvResponse->assertHeader('Cache-Control', 'no-store, private');
        $csv = $csvResponse->streamedContent();

        $this->assertStringContainsString('نوع خودرو: سواری', $csv);
        $this->assertStringContainsString('نوع سرویس: شست‌وشوی گزارش PAST', $csv);
        $this->assertStringNotContainsString('PRIVATE-', $csv);
        $this->assertStringNotContainsString('PRIVATE-STAFF-', $csv);
        $this->assertStringNotContainsString('PRIVATE-OTHER-BRANCH', $csv);
        $this->assertStringNotContainsString('PRIVATE-OTHER-BAY', $csv);
        $this->assertStringNotContainsString('پرونده محرمانه کارواش', $csv);
    }

    public function test_insurance_operational_report_is_branch_scoped_and_never_exposes_money_or_policy_references(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.insurance_agency');
        $service = app(WorkspaceIndustryWorkflowService::class);
        $today = now()->startOfDay();

        $policy = $service->create($workspace, $branch, $owner, [
            'record_type' => 'policy_record',
            'title' => 'پرونده اداری بیمه خصوصی',
            'idempotency_key' => 'industry-workflow.insurance-report.policy-active.0001',
            'details' => [
                'insurer_name' => 'INSURER-REPORT-PRIVATE',
                'policy_type' => 'بیمه خودرو',
                'policy_reference' => 'POLICY-REPORT-PRIVATE-001',
                'insurer_quote_reference' => 'QUOTE-REPORT-PRIVATE-001',
                'effective_date' => $today->copy()->subDays(10)->toDateString(),
                'expires_on' => $today->copy()->addDays(15)->toDateString(),
                'premium_amount' => '2500000',
                'commission_amount' => '250000',
            ],
        ]);
        DB::table('industry_workflow_items')->where('id', $policy->getKey())->update(['status' => 'active']);

        $renewalPolicy = $service->create($workspace, $branch, $owner, [
            'record_type' => 'policy_record',
            'title' => 'پرونده تمدید خصوصی',
            'idempotency_key' => 'industry-workflow.insurance-report.policy-renewal.0001',
            'details' => [
                'insurer_name' => 'INSURER-REPORT-PRIVATE',
                'policy_type' => 'بیمه مسئولیت',
                'policy_reference' => 'POLICY-REPORT-PRIVATE-002',
                'effective_date' => $today->copy()->subDays(5)->toDateString(),
                'expires_on' => $today->copy()->addDays(60)->toDateString(),
                'premium_amount' => '8800000',
                'commission_amount' => '500000',
            ],
        ]);
        DB::table('industry_workflow_items')->where('id', $renewalPolicy->getKey())->update(['status' => 'renewal_due']);

        $makeClaim = function (string $suffix, string $status, array $extraDetails) use ($service, $workspace, $branch, $owner, $today): IndustryWorkflowItem {
            $claim = $service->create($workspace, $branch, $owner, [
                'record_type' => 'claim_case',
                'title' => 'پرونده خسارت '.$suffix,
                'idempotency_key' => 'industry-workflow.insurance-report.claim-'.$suffix.'.0001',
                'details' => array_merge([
                    'claim_reference' => 'CLAIM-REPORT-PRIVATE-'.$suffix,
                    'policy_reference' => 'POLICY-REPORT-PRIVATE-001',
                    'reported_on' => $today->copy()->subDays(2)->toDateString(),
                    'claim_category' => 'vehicle',
                ], $extraDetails),
            ]);
            DB::table('industry_workflow_items')->where('id', $claim->getKey())->update(['status' => $status]);

            return $claim;
        };

        $makeClaim('SUBMITTED', 'submitted_to_insurer', []);
        $makeClaim('REVIEW', 'under_review', [
            'documentation_reference' => 'CLAIM-DOC-PRIVATE-002',
        ]);
        $makeClaim('DECISION', 'decision_recorded', [
            'documentation_reference' => 'CLAIM-DOC-PRIVATE-003',
            'insurer_case_reference' => 'INSURER-CASE-PRIVATE-003',
        ]);

        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دیگر بیمه',
            'code' => 'INSURANCEREPORT02',
        ]);
        $service->create($workspace, $otherBranch, $owner, [
            'record_type' => 'policy_record',
            'title' => 'بیمه‌نامه شعبه دیگر',
            'idempotency_key' => 'industry-workflow.insurance-report.other-branch-policy.0001',
            'details' => [
                'insurer_name' => 'INSURER-OTHER-BRANCH',
                'policy_type' => 'بیمه اموال',
                'policy_reference' => 'POLICY-OTHER-BRANCH-001',
                'effective_date' => $today->copy()->subDays(1)->toDateString(),
                'expires_on' => $today->copy()->addDays(20)->toDateString(),
            ],
        ]);

        $report = $service->reportData($workspace, $branch, $owner);
        $analytics = $report['insuranceAnalytics'];
        $this->assertSame([], $report['overdueItems']);
        $this->assertSame([], $report['upcomingItems']);

        $this->assertSame(2, $analytics['totalPolicies']);
        $this->assertSame(1, $analytics['activePolicies']);
        $this->assertSame(1, $analytics['renewalDuePolicies']);
        $this->assertSame(1, $analytics['expiringWithin30Days']);
        $this->assertSame(1, $analytics['missingInsurerQuoteReference']);
        $this->assertSame(3, $analytics['totalClaims']);
        $this->assertSame(3, $analytics['openClaims']);
        $this->assertSame(1, $analytics['submittedClaims']);
        $this->assertSame(1, $analytics['underReviewClaims']);
        $this->assertSame(1, $analytics['decisionRecordedClaims']);
        $this->assertSame(1, $analytics['missingDocumentationReference']);
        $this->assertSame(1, $analytics['missingInsurerCaseReference']);
        $this->assertSame(1, $analytics['missingInsurerDecisionReference']);

        $encoded = json_encode($analytics, JSON_THROW_ON_ERROR);
        foreach ([
            'INSURER-REPORT-PRIVATE',
            'POLICY-REPORT-PRIVATE',
            'CLAIM-REPORT-PRIVATE',
            'CLAIM-DOC-PRIVATE',
            'INSURER-CASE-PRIVATE',
            '2500000',
            '8800000',
            'INSURANCEREPORT02',
        ] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $encoded);
        }

        $csvResponse = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-workflows.insurance-evidence.export', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]));
        $csvResponse->assertOk();
        $this->assertPrivateNoStoreHeaders($csvResponse);
        $csv = $csvResponse->streamedContent();
        $this->assertStringContainsString('پایان اعتبار تا ۳۰ روز', $csv);
        $this->assertStringContainsString('فاقد مرجع مستندات', $csv);
        foreach ([
            'INSURER-REPORT-PRIVATE',
            'POLICY-REPORT-PRIVATE',
            'CLAIM-REPORT-PRIVATE',
            'CLAIM-DOC-PRIVATE',
            'INSURER-CASE-PRIVATE',
            '2500000',
            '8800000',
            'INSURANCEREPORT02',
        ] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $csv);
        }
    }

    public function test_sports_operational_report_is_branch_scoped_and_excludes_member_and_facility_data(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.sports_facility');
        $service = app(WorkspaceIndustryWorkflowService::class);
        $today = now()->startOfDay();

        $membership = $service->create($workspace, $branch, $owner, [
            'record_type' => 'membership',
            'title' => 'عضویت گزارش ورزشی',
            'idempotency_key' => 'industry-workflow.sports-report.membership-active.0001',
            'details' => [
                'plan_name' => 'عضویت گزارش خصوصی',
                'start_date' => $today->copy()->subDay()->toDateString(),
                'end_date' => $today->copy()->addDays(15)->toDateString(),
                'member_reference' => 'SPORT-MEMBER-REPORT-PRIVATE-001',
            ],
        ]);
        $activeMembership = $service->transition(
            $workspace, $branch, $membership, $owner, 'active', 1,
            'industry-workflow.sports-report.membership-active.0001',
        );

        $suspendedMembership = $service->create($workspace, $branch, $owner, [
            'record_type' => 'membership',
            'title' => 'عضویت متوقف گزارش',
            'idempotency_key' => 'industry-workflow.sports-report.membership-suspended.0001',
            'details' => [
                'plan_name' => 'عضویت گزارش خصوصی',
                'start_date' => $today->copy()->subDays(2)->toDateString(),
                'end_date' => $today->copy()->addDays(60)->toDateString(),
                'member_reference' => 'SPORT-MEMBER-REPORT-PRIVATE-002',
            ],
        ]);
        $activeSuspended = $service->transition(
            $workspace, $branch, $suspendedMembership, $owner, 'active', 1,
            'industry-workflow.sports-report.membership-suspended-active.0001',
        );
        $service->transition(
            $workspace, $branch, $activeSuspended, $owner, 'suspended', 2,
            'industry-workflow.sports-report.membership-suspended-final.0001',
        );

        $booking = $service->create($workspace, $branch, $owner, [
            'record_type' => 'facility_booking',
            'title' => 'رزرو گزارش ورزشی',
            'idempotency_key' => 'industry-workflow.sports-report.booking-checked-in.0001',
            'details' => [
                'facility_name' => 'SPORT-FACILITY-REPORT-PRIVATE',
                'instructor_name' => 'SPORT-INSTRUCTOR-REPORT-PRIVATE',
                'capacity' => 4,
                'scheduled_at' => $today->copy()->addDays(3)->setTime(10, 0)->toDateTimeString(),
                'duration_minutes' => 60,
                'booking_reference' => 'SPORT-BOOKING-REPORT-PRIVATE-001',
                'attendance_reference' => 'SPORT-SESSION-REPORT-PRIVATE-001',
            ],
        ]);
        $confirmed = $service->transition(
            $workspace, $branch, $booking, $owner, 'confirmed', 1,
            'industry-workflow.sports-report.booking-confirmed.0001',
        );
        $checkedIn = $service->transition(
            $workspace, $branch, $confirmed, $owner, 'checked_in', 2,
            'industry-workflow.sports-report.booking-checked-in.0001',
        );
        $service->create($workspace, $branch, $owner, [
            'record_type' => 'attendance_entry',
            'idempotency_key' => 'industry-workflow.sports-report.attendance-entry.0001',
            'details' => [
                'booking_reference' => 'SPORT-BOOKING-REPORT-PRIVATE-001',
                'member_reference' => 'SPORT-MEMBER-REPORT-PRIVATE-001',
                'attendance_date' => $today->copy()->addDays(3)->toDateString(),
                'attendance_result' => 'present',
            ],
        ]);

        $pastBooking = $service->create($workspace, $branch, $owner, [
            'record_type' => 'facility_booking',
            'title' => 'رزرو موعد گذشته',
            'idempotency_key' => 'industry-workflow.sports-report.booking-past.0001',
            'details' => [
                'facility_name' => 'SPORT-FACILITY-PAST-PRIVATE',
                'scheduled_at' => $today->copy()->subDay()->setTime(10, 0)->toDateTimeString(),
                'duration_minutes' => 60,
                'booking_reference' => 'SPORT-BOOKING-REPORT-PRIVATE-002',
            ],
        ]);

        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دیگر باشگاه',
            'code' => 'SPORTREPORTBR02',
        ]);
        $service->create($workspace, $otherBranch, $owner, [
            'record_type' => 'membership',
            'title' => 'عضویت شعبه دیگر',
            'idempotency_key' => 'industry-workflow.sports-report.other-branch-membership.0001',
            'details' => [
                'plan_name' => 'پلن شعبه دیگر',
                'start_date' => $today->copy()->subDay()->toDateString(),
                'end_date' => $today->copy()->addDays(15)->toDateString(),
                'member_reference' => 'SPORT-OTHER-BRANCH-MEMBER-PRIVATE',
            ],
        ]);

        $report = $service->reportData($workspace, $branch, $owner);
        $analytics = $report['sportsAnalytics'];
        $this->assertSame([], $report['overdueItems']);
        $this->assertSame([], $report['upcomingItems']);

        $this->assertSame(2, $analytics['totalMemberships']);
        $this->assertSame(1, $analytics['activeMemberships']);
        $this->assertSame(1, $analytics['suspendedMemberships']);
        $this->assertSame(1, $analytics['expiringWithin30Days']);
        $this->assertSame(2, $analytics['totalBookings']);
        $this->assertSame(1, $analytics['checkedInBookings']);
        $this->assertSame(1, $analytics['overdueBookings']);
        $this->assertSame(0, $analytics['upcoming7Days']);
        $this->assertSame(1, $analytics['totalAttendanceEntries']);
        $this->assertSame(1, $analytics['presentEntries']);

        $encoded = json_encode($analytics, JSON_THROW_ON_ERROR);
        foreach ([
            'SPORT-MEMBER-REPORT-PRIVATE',
            'SPORT-BOOKING-REPORT-PRIVATE',
            'SPORT-FACILITY-REPORT-PRIVATE',
            'SPORT-INSTRUCTOR-REPORT-PRIVATE',
            'SPORT-OTHER-BRANCH-MEMBER-PRIVATE',
            'SPORTREPORTBR02',
        ] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $encoded);
        }

        $csvResponse = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-workflows.sports-evidence.export', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]));
        $csvResponse->assertOk();
        $this->assertPrivateNoStoreHeaders($csvResponse);
        $csv = $csvResponse->streamedContent();
        $this->assertStringContainsString('حاضر', $csv);
        foreach ([
            'SPORT-MEMBER-REPORT-PRIVATE',
            'SPORT-BOOKING-REPORT-PRIVATE',
            'SPORT-FACILITY-REPORT-PRIVATE',
            'SPORT-INSTRUCTOR-REPORT-PRIVATE',
            'SPORT-OTHER-BRANCH-MEMBER-PRIVATE',
            'SPORTREPORTBR02',
        ] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $csv);
        }
    }

    public function test_auto_service_operational_report_is_branch_scoped_and_excludes_vehicle_and_customer_details(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.auto_service');
        $service = app(WorkspaceIndustryWorkflowService::class);

        $makeOrder = function (string $suffix, string $status, array $details) use ($service, $workspace, $branch, $owner): IndustryWorkflowItem {
            $data = $this->autoServiceCaseData('industry-workflow.auto-service-report-'.$suffix.'.0001');
            $data['title'] = 'سفارش خصوصی '.$suffix;
            $data['details'] = array_merge($data['details'], $details);
            $item = $service->create($workspace, $branch, $owner, $data);

            DB::table('industry_workflow_items')
                ->where('id', $item->getKey())
                ->where('tenant_id', $workspace->tenant_id)
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->update([
                    'status' => $status,
                    'details' => json_encode($data['details'], JSON_THROW_ON_ERROR),
                    'updated_at' => now(),
                ]);

            return $item->refresh();
        };

        $inServiceOrder = $makeOrder('IN-SERVICE', 'in_service', [
            'promised_date' => now()->subDay()->toDateString(),
        ]);
        $makeOrder('READY', 'ready', [
            'inspection_summary' => 'PRIVATE-INSPECTION-SUMMARY',
            'estimate_reference' => 'PRIVATE-ESTIMATE-REFERENCE',
            'customer_approval_reference' => 'PRIVATE-CUSTOMER-APPROVAL',
            'technician' => 'PRIVATE-TECHNICIAN-NAME',
            'promised_date' => now()->addDays(3)->toDateString(),
        ]);
        $makeOrder('DELIVERED', 'delivered', [
            'inspection_summary' => 'PRIVATE-DELIVERY-INSPECTION',
            'estimate_reference' => 'PRIVATE-DELIVERY-ESTIMATE',
            'customer_approval_reference' => 'PRIVATE-DELIVERY-APPROVAL',
            'technician' => 'PRIVATE-DELIVERY-TECHNICIAN',
            'quality_check_reference' => 'PRIVATE-QC-REFERENCE',
            'delivery_reference' => 'PRIVATE-DELIVERY-REFERENCE',
            'delivered_on' => now()->toDateString(),
            'promised_date' => now()->subDays(2)->toDateString(),
        ]);

        $makeLabor = function (
            string $suffix,
            $targetBranch,
            string $parentReference,
            string $workType,
            string $technician,
            string $startedAt,
            string $endedAt,
            int $breakMinutes,
            string $status,
        ) use ($service, $workspace, $owner): IndustryWorkflowItem {
            $labor = $service->create($workspace, $targetBranch, $owner, [
                'record_type' => 'labor_entry',
                'idempotency_key' => 'industry-workflow.auto-service-report-labor-'.$suffix.'.0001',
                'details' => [
                    'service_order_reference' => $parentReference,
                    'technician' => $technician,
                    'work_type' => $workType,
                    'started_at' => $startedAt,
                    'ended_at' => $endedAt,
                    'break_minutes' => $breakMinutes,
                    'work_summary' => 'PRIVATE-LABOR-SUMMARY-'.$suffix,
                ],
            ]);

            DB::table('industry_workflow_items')
                ->where('tenant_id', $workspace->tenant_id)
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $targetBranch->getKey())
                ->where('id', $labor->getKey())
                ->update(['status' => $status, 'updated_at' => now()]);

            return $labor->refresh();
        };

        // Use one minute-aligned anchor for every accepted labour fixture. Calling
        // now() independently can cross a second boundary and accidentally create
        // a non-minute interval under MySQL CI.
        $laborNow = now()->startOfMinute()->subMinute();

        $makeLabor(
            'APPROVED-INSPECTION',
            $branch,
            $inServiceOrder->reference,
            'inspection',
            'PRIVATE-LABOR-TECHNICIAN-ONE',
            $laborNow->copy()->subHours(8)->format('Y-m-d H:i:s'),
            $laborNow->copy()->subHours(7)->format('Y-m-d H:i:s'),
            0,
            'approved',
        );
        $makeLabor(
            'APPROVED-REPAIR',
            $branch,
            $inServiceOrder->reference,
            'repair',
            'PRIVATE-LABOR-TECHNICIAN-TWO',
            $laborNow->copy()->subHours(5)->format('Y-m-d H:i:s'),
            $laborNow->copy()->subHours(3)->format('Y-m-d H:i:s'),
            15,
            'approved',
        );
        $makeLabor(
            'PENDING-TEST',
            $branch,
            $inServiceOrder->reference,
            'testing',
            'PRIVATE-LABOR-TECHNICIAN-THREE',
            $laborNow->copy()->subHours(2)->format('Y-m-d H:i:s'),
            $laborNow->copy()->subMinutes(90)->format('Y-m-d H:i:s'),
            0,
            'submitted',
        );

        $invalidLabor = $makeLabor(
            'INVALID-MISSING-END',
            $branch,
            $inServiceOrder->reference,
            'testing',
            'PRIVATE-LABOR-TECHNICIAN-INVALID',
            $laborNow->copy()->subHours(3)->format('Y-m-d H:i:s'),
            $laborNow->copy()->subHours(2)->format('Y-m-d H:i:s'),
            0,
            'approved',
        );
        $invalidLaborDetails = json_decode(
            (string) DB::table('industry_workflow_items')
                ->where('id', $invalidLabor->getKey())
                ->value('details'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $invalidLaborDetails['ended_at'] = '';
        DB::table('industry_workflow_items')
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('id', $invalidLabor->getKey())
            ->update([
                'details' => json_encode($invalidLaborDetails, JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);

        // Persist an intentionally malformed legacy row directly. New writes
        // correctly reject second-level labour precision at the service boundary.
        $invalidSecondPrecisionLabor = $makeLabor(
            'INVALID-SECOND-PRECISION',
            $branch,
            $inServiceOrder->reference,
            'testing',
            'PRIVATE-LABOR-TECHNICIAN-SECOND-INVALID',
            $laborNow->copy()->subHours(6)->format('Y-m-d H:i:s'),
            $laborNow->copy()->subHours(5)->format('Y-m-d H:i:s'),
            0,
            'approved',
        );
        $invalidSecondPrecisionDetails = json_decode(
            (string) DB::table('industry_workflow_items')
                ->where('id', $invalidSecondPrecisionLabor->getKey())
                ->value('details'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $invalidSecondPrecisionDetails['ended_at'] = $laborNow->copy()
            ->subHours(5)
            ->addSeconds(30)
            ->format('Y-m-d H:i:s');
        DB::table('industry_workflow_items')
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('id', $invalidSecondPrecisionLabor->getKey())
            ->update([
                'details' => json_encode($invalidSecondPrecisionDetails, JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);

        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دیگر خدمات خودرو',
            'code' => 'AUTOSERVICEANALYTICS02',
        ]);
        $otherData = $this->autoServiceCaseData('industry-workflow.auto-service-report-other-branch.0001');
        $otherOrder = $service->create($workspace, $otherBranch, $owner, $otherData);
        DB::table('industry_workflow_items')
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $otherBranch->getKey())
            ->where('id', $otherOrder->getKey())
            ->update(['status' => 'in_service', 'updated_at' => now()]);
        $makeLabor(
            'OTHER-BRANCH',
            $otherBranch,
            $otherOrder->reference,
            'diagnosis',
            'PRIVATE-OTHER-BRANCH-TECHNICIAN',
            now()->subHours(4)->format('Y-m-d H:i:s'),
            now()->subHours(3)->format('Y-m-d H:i:s'),
            0,
            'approved',
        );

        $report = $service->reportData($workspace, $branch, $owner);
        $analytics = $report['autoServiceAnalytics'];

        $this->assertSame(3, $analytics['totalOrders']);
        $this->assertSame(2, $analytics['openOrders']);
        $this->assertSame(1, $analytics['inService']);
        $this->assertSame(1, $analytics['readyForDelivery']);
        $this->assertSame(1, $analytics['deliveredOrders']);
        $this->assertSame(1, $analytics['missingInspectionEvidence']);
        $this->assertSame(1, $analytics['missingEstimateReference']);
        $this->assertSame(1, $analytics['missingCustomerApprovalReference']);
        $this->assertSame(1, $analytics['missingTechnicianReference']);
        $this->assertSame(1, $analytics['missingQualityCheckReference']);
        $this->assertSame(0, $analytics['missingDeliveryEvidence']);
        $this->assertSame(1, $analytics['overduePromisedOrders']);
        $this->assertSame(1, $analytics['submittedLaborEntries']);
        $this->assertSame(4, $analytics['approvedLaborEntries']);
        $this->assertSame(165, $analytics['approvedLaborMinutes']);
        $this->assertSame(2, $analytics['invalidApprovedLaborEntries']);
        $laborByType = collect($analytics['approvedLaborByWorkType'])->keyBy('workType');
        $this->assertSame(1, $laborByType['inspection']['approvedEntries']);
        $this->assertSame(60, $laborByType['inspection']['approvedMinutes']);
        $this->assertSame(1, $laborByType['repair']['approvedEntries']);
        $this->assertSame(105, $laborByType['repair']['approvedMinutes']);
        $this->assertSame(0, $laborByType['diagnosis']['approvedEntries']);
        $this->assertSame(0, $laborByType['testing']['approvedEntries']);

        $encoded = json_encode($analytics, JSON_THROW_ON_ERROR);
        foreach ([
            'HH-AB-1234',
            'خودروی نمونه',
            'مشتری آزمون',
            'PRIVATE-INSPECTION-SUMMARY',
            'PRIVATE-TECHNICIAN-NAME',
            'PRIVATE-LABOR-TECHNICIAN-ONE',
            'PRIVATE-LABOR-TECHNICIAN-TWO',
            'PRIVATE-LABOR-TECHNICIAN-INVALID',
            'PRIVATE-LABOR-SUMMARY-APPROVED-INSPECTION',
            'PRIVATE-LABOR-SUMMARY-INVALID-MISSING-END',
            'PRIVATE-LABOR-TECHNICIAN-SECOND-INVALID',
            'PRIVATE-OTHER-BRANCH-TECHNICIAN',
            'AUTOSERVICEANALYTICS02',
        ] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $encoded);
        }

        $csvResponse = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-workflows.auto-service-evidence.export', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]));
        $csvResponse->assertOk();
        $this->assertPrivateNoStoreHeaders($csvResponse);
        $csv = $csvResponse->streamedContent();
        $this->assertStringContainsString('موعد تحویل گذشته', $csv);
        $this->assertStringContainsString('ثبت زمان تأییدشده', $csv);
        $this->assertStringContainsString('ثبت تأییدشده با زمان نامعتبر', $csv);
        $this->assertStringContainsString('دقایق تأییدشده', $csv);
        $this->assertStringContainsString('بازرسی', $csv);
        $this->assertStringNotContainsString('PRIVATE', $csv);
        foreach ([
            'HH-AB-1234',
            'خودروی نمونه',
            'مشتری آزمون',
            'PRIVATE-DELIVERY-REFERENCE',
        ] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $csv);
        }
    }

    public function test_schedule_window_analytics_ignore_attended_or_started_records(): void
    {
        $service = app(WorkspaceIndustryWorkflowService::class);
        $pastSchedule = now()->subDay()->toDateTimeString();

        [$sportsOwner, $sportsTenant, $sportsWorkspace, $sportsBranch] = $this->industryWorkspace('commercial.sports_facility');
        $sportsBooking = $service->create($sportsWorkspace, $sportsBranch, $sportsOwner, [
            'record_type' => 'facility_booking',
            'title' => 'رزرو حضور ثبت‌شده',
            'idempotency_key' => 'industry-report.sports.checked-in.schedule-window.0001',
            'details' => [
                'facility_name' => 'سالن اصلی',
                'scheduled_at' => $pastSchedule,
                'duration_minutes' => 60,
                'booking_reference' => 'SPORT-CHECKED-IN-SCHEDULE-001',
                'attendance_reference' => 'SPORT-ATTENDANCE-SCHEDULE-001',
            ],
        ]);
        DB::table('industry_workflow_items')->where('id', $sportsBooking->getKey())->update(['status' => 'checked_in']);

        $sports = $service->reportData($sportsWorkspace, $sportsBranch, $sportsOwner)['sportsAnalytics'];
        $this->assertSame(1, $sports['checkedInBookings']);
        $this->assertSame(0, $sports['overdueBookings']);
        $this->assertSame(0, $sports['upcoming7Days']);

        [$medicalOwner, $medicalTenant, $medicalWorkspace, $medicalBranch] = $this->industryWorkspace('commercial.medical_practice');
        $medicalAppointment = $service->create($medicalWorkspace, $medicalBranch, $medicalOwner, [
            'record_type' => 'appointment',
            'idempotency_key' => 'industry-report.medical.checked-in.schedule-window.0001',
            'details' => [
                'practitioner' => 'ارائه‌دهنده اداری',
                'appointment_type' => 'اداری',
                'scheduled_at' => $pastSchedule,
                'duration_minutes' => 20,
                'confirmation_reference' => 'MEDICAL-CHECKED-IN-CONFIRMATION-001',
                'attendance_reference' => 'MEDICAL-CHECKED-IN-ATTENDANCE-001',
            ],
        ]);
        DB::table('industry_workflow_items')->where('id', $medicalAppointment->getKey())->update(['status' => 'checked_in']);

        $medical = $service->reportData($medicalWorkspace, $medicalBranch, $medicalOwner)['medicalAnalytics'];
        $this->assertSame(1, $medical['checkedInAppointments']);
        $this->assertSame(0, $medical['overdueAppointments']);
        $this->assertSame(0, $medical['upcoming7Days']);

        [$beautyOwner, $beautyTenant, $beautyWorkspace, $beautyBranch] = $this->industryWorkspace('commercial.beauty_clinic');
        $beautyAppointment = $service->create($beautyWorkspace, $beautyBranch, $beautyOwner, [
            'record_type' => 'appointment',
            'title' => 'مراجعه در حال خدمت',
            'idempotency_key' => 'industry-report.beauty.in-service.schedule-window.0001',
            'details' => [
                'service_name' => 'خدمت اداری',
                'specialist_name' => 'ارائه‌دهنده خدمت',
                'scheduled_at' => $pastSchedule,
                'duration_minutes' => 45,
                'consent_reference' => 'BEAUTY-SERVICE-CONSENT-001',
            ],
        ]);
        DB::table('industry_workflow_items')->where('id', $beautyAppointment->getKey())->update(['status' => 'in_service']);

        $beauty = $service->reportData($beautyWorkspace, $beautyBranch, $beautyOwner)['beautyAnalytics'];
        $this->assertSame(1, $beauty['inServiceAppointments']);
        $this->assertSame(0, $beauty['overdueAppointments']);
        $this->assertSame(0, $beauty['upcoming7Days']);
    }

    public function test_bakery_mdf_medical_and_beauty_reports_are_branch_scoped_and_private(): void
    {
        $service = app(WorkspaceIndustryWorkflowService::class);

        [$bakeryOwner, $bakeryTenant, $bakeryWorkspace, $bakeryBranch] = $this->industryWorkspace('industrial.bakery_grains');
        $batch = $service->create($bakeryWorkspace, $bakeryBranch, $bakeryOwner, [
            'record_type' => 'production_batch',
            'title' => 'PRIVATE-BAKERY-TITLE',
            'idempotency_key' => 'industry-report.bakery.batch.selected.0001',
            'details' => [
                'product_name' => 'PRIVATE-BAKERY-PRODUCT',
                'planned_quantity' => '100',
                'actual_quantity' => '92',
                'waste_quantity' => '8',
                'unit' => 'kg',
                'production_date' => now()->subDay()->toDateString(),
                'quality_check_reference' => 'PRIVATE-BAKERY-QC',
                'best_before' => now()->addDays(5)->toDateString(),
            ],
        ]);
        DB::table('industry_workflow_items')->where('id', $batch->getKey())->update(['status' => 'released']);
        $this->assertSame('bakery_grains', $batch->domain_key);
        $this->assertSame((int) $bakeryBranch->getKey(), (int) $batch->branch_id);
        $this->assertDatabaseHas('industry_workflow_items', [
            'id' => $batch->getKey(),
            'tenant_id' => $bakeryTenant->getKey(),
            'workspace_id' => $bakeryWorkspace->getKey(),
            'branch_id' => $bakeryBranch->getKey(),
            'domain_key' => 'bakery_grains',
            'record_type' => 'production_batch',
        ]);
        $bakeryReport = $service->reportData($bakeryWorkspace, $bakeryBranch, $bakeryOwner);
        $bakery = $bakeryReport['bakeryAnalytics'];
        $this->assertSame([], $bakeryReport['overdueItems']);
        $this->assertSame([], $bakeryReport['upcomingItems']);

        $bakeryOtherBranch = app(CreateBranch::class)->execute($bakeryWorkspace, $bakeryOwner, [
            'name' => 'شعبه دیگر نانوایی',
            'code' => 'BAKERYREPORT02',
        ]);
        $service->create($bakeryWorkspace, $bakeryOtherBranch, $bakeryOwner, [
            'record_type' => 'production_batch',
            'title' => 'بچ شعبه دیگر',
            'idempotency_key' => 'industry-report.bakery.batch.other-branch.0001',
            'details' => [
                'product_name' => 'محصول شعبه دیگر',
                'planned_quantity' => '900',
                'unit' => 'kg',
            ],
        ]);
        $bakeryAfterOtherBranch = $service->reportData($bakeryWorkspace, $bakeryBranch, $bakeryOwner)['bakeryAnalytics'];
        $this->assertSame(1, $bakeryAfterOtherBranch['totalBatches']);
        $this->assertSame(1, $bakery['totalBatches']);
        $this->assertSame(1, $bakery['releasedBatches']);
        $this->assertSame(1, $bakery['expiresWithin7Days']);
        $this->assertSame('100.0000', $bakery['totalsByUnit'][0]['plannedQuantity']);
        $this->assertSame('92.0000', $bakery['totalsByUnit'][0]['actualQuantity']);
        $bakeryCsv = $this->actingAs($bakeryOwner)
            ->withSession(['current_tenant_id' => $bakeryTenant->getKey()])
            ->get(route('workspaces.industry-workflows.bakery-evidence.export', [
                'workspace' => $bakeryWorkspace->getKey(),
                'branch' => $bakeryBranch->getKey(),
            ]));
        $bakeryCsv->assertOk();
        $this->assertPrivateNoStoreHeaders($bakeryCsv);
        $bakeryCsvContent = $bakeryCsv->streamedContent();
        app(CurrentTenant::class)->set($bakeryTenant);
        foreach (['PRIVATE-BAKERY-TITLE', 'PRIVATE-BAKERY-PRODUCT', 'PRIVATE-BAKERY-QC', 'BAKERYREPORT02'] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $bakeryCsvContent);
        }

        [$woodOwner, $woodTenant, $woodWorkspace, $woodBranch] = $this->industryWorkspace('industrial.wood_mdf');
        $job = $service->create($woodWorkspace, $woodBranch, $woodOwner, [
            'record_type' => 'production_job',
            'title' => 'PRIVATE-MDF-JOB',
            'idempotency_key' => 'industry-report.wood-mdf.job.delivered.0001',
            'details' => [
                'board_material' => 'PRIVATE-MDF-MATERIAL',
                'thickness_mm' => 18,
                'length_mm' => 2440,
                'width_mm' => 1220,
                'sheet_count' => 12,
                'waste_percent' => 8,
                'quotation_reference' => 'PRIVATE-MDF-QUOTE',
            ],
        ]);
        DB::table('industry_workflow_items')->where('id', $job->getKey())->update(['status' => 'delivered']);
        $woodReport = $service->reportData($woodWorkspace, $woodBranch, $woodOwner);
        $wood = $woodReport['woodMdfAnalytics'];
        $this->assertSame([], $woodReport['overdueItems']);
        $this->assertSame([], $woodReport['upcomingItems']);
        $this->assertSame(1, $wood['totalJobs']);
        $this->assertSame(1, $wood['deliveredJobs']);
        $this->assertSame(12, $wood['totalSheets']);
        $this->assertSame(1, $wood['missingCustomerApprovalReference']);
        $this->assertSame(1, $wood['missingMaterialIssueReference']);
        $this->assertSame(1, $wood['missingQualityCheckReference']);
        $this->assertSame(1, $wood['missingDeliveryEvidence']);
        $woodCsv = $this->actingAs($woodOwner)
            ->withSession(['current_tenant_id' => $woodTenant->getKey()])
            ->get(route('workspaces.industry-workflows.wood-mdf-evidence.export', [
                'workspace' => $woodWorkspace->getKey(),
                'branch' => $woodBranch->getKey(),
            ]));
        $woodCsv->assertOk();
        $this->assertPrivateNoStoreHeaders($woodCsv);
        $woodCsvContent = $woodCsv->streamedContent();
        app(CurrentTenant::class)->set($woodTenant);
        foreach (['PRIVATE-MDF-JOB', 'PRIVATE-MDF-MATERIAL', 'PRIVATE-MDF-QUOTE'] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $woodCsvContent);
        }

        [$medicalOwner, $medicalTenant, $medicalWorkspace, $medicalBranch] = $this->industryWorkspace('commercial.medical_practice');
        $medical = $service->create($medicalWorkspace, $medicalBranch, $medicalOwner, [
            'record_type' => 'appointment',
            'idempotency_key' => 'industry-report.medical.appointment.overdue.0001',
            'details' => [
                'patient_reference' => 'e2b2f6d2-8d49-43d9-ae80-4d4fdbe2d631',
                'practitioner' => 'PRIVATE-MEDICAL-PRACTITIONER',
                'appointment_type' => 'مشاوره',
                'scheduled_at' => now()->subDay()->toDateTimeString(),
                'duration_minutes' => 20,
                'confirmation_reference' => 'PRIVATE-MEDICAL-CONFIRMATION',
            ],
        ]);
        $medicalReport = $service->reportData($medicalWorkspace, $medicalBranch, $medicalOwner);
        $medicalAnalytics = $medicalReport['medicalAnalytics'];
        $this->assertSame([], $medicalReport['overdueItems']);
        $this->assertSame([], $medicalReport['upcomingItems']);
        $this->assertSame(1, $medicalAnalytics['totalAppointments']);
        $this->assertSame(1, $medicalAnalytics['scheduledAppointments']);
        $this->assertSame(1, $medicalAnalytics['overdueAppointments']);
        $medicalCsv = $this->actingAs($medicalOwner)
            ->withSession(['current_tenant_id' => $medicalTenant->getKey()])
            ->get(route('workspaces.industry-workflows.medical-administration.export', [
                'workspace' => $medicalWorkspace->getKey(),
                'branch' => $medicalBranch->getKey(),
            ]));
        $medicalCsv->assertOk();
        $this->assertPrivateNoStoreHeaders($medicalCsv);
        $medicalCsvContent = $medicalCsv->streamedContent();
        app(CurrentTenant::class)->set($medicalTenant);
        foreach (['PRIVATE-MEDICAL-PRACTITIONER', 'PRIVATE-MEDICAL-CONFIRMATION', 'e2b2f6d2-8d49-43d9-ae80-4d4fdbe2d631'] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $medicalCsvContent);
        }

        [$beautyOwner, $beautyTenant, $beautyWorkspace, $beautyBranch] = $this->industryWorkspace('commercial.beauty_clinic');
        $service->create($beautyWorkspace, $beautyBranch, $beautyOwner, [
            'record_type' => 'appointment',
            'title' => 'PRIVATE-BEAUTY-APPOINTMENT',
            'idempotency_key' => 'industry-report.beauty.appointment.0001',
            'details' => [
                'service_name' => 'PRIVATE-BEAUTY-SERVICE',
                'specialist_name' => 'PRIVATE-BEAUTY-SPECIALIST',
                'room_name' => 'PRIVATE-BEAUTY-ROOM',
                'scheduled_at' => now()->addDays(2)->toDateTimeString(),
                'duration_minutes' => 45,
                'consent_reference' => 'PRIVATE-BEAUTY-CONSENT',
            ],
        ]);
        $service->create($beautyWorkspace, $beautyBranch, $beautyOwner, [
            'record_type' => 'service_package',
            'title' => 'PRIVATE-BEAUTY-PACKAGE',
            'idempotency_key' => 'industry-report.beauty.package.0001',
            'details' => [
                'package_name' => 'PRIVATE-BEAUTY-PACKAGE-NAME',
                'sessions_included' => 6,
                'valid_until' => now()->addDays(15)->toDateString(),
            ],
        ]);
        $beautyReport = $service->reportData($beautyWorkspace, $beautyBranch, $beautyOwner);
        $beautyAnalytics = $beautyReport['beautyAnalytics'];
        $this->assertSame([], $beautyReport['overdueItems']);
        $this->assertSame([], $beautyReport['upcomingItems']);
        $this->assertSame(1, $beautyAnalytics['totalAppointments']);
        $this->assertSame(1, $beautyAnalytics['upcoming7Days']);
        $this->assertSame(1, $beautyAnalytics['totalPackages']);
        $this->assertSame(1, $beautyAnalytics['activePackages']);
        $this->assertSame(1, $beautyAnalytics['packagesExpiringWithin30Days']);
        $beautyCsv = $this->actingAs($beautyOwner)
            ->withSession(['current_tenant_id' => $beautyTenant->getKey()])
            ->get(route('workspaces.industry-workflows.beauty-evidence.export', [
                'workspace' => $beautyWorkspace->getKey(),
                'branch' => $beautyBranch->getKey(),
            ]));
        $beautyCsv->assertOk();
        $this->assertPrivateNoStoreHeaders($beautyCsv);
        foreach (['PRIVATE-BEAUTY-APPOINTMENT', 'PRIVATE-BEAUTY-SERVICE', 'PRIVATE-BEAUTY-SPECIALIST', 'PRIVATE-BEAUTY-ROOM', 'PRIVATE-BEAUTY-CONSENT', 'PRIVATE-BEAUTY-PACKAGE-NAME'] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $beautyCsv->streamedContent());
        }
    }

    public function test_after_sales_aggregate_report_is_readable_only_by_active_branch_members(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.after_sales');
        $member = User::factory()->create();

        $tenant->users()->attach($member->getKey(), ['role' => 'member', 'status' => 'active']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        app(CurrentTenant::class)->set($tenant);
        app(ManageBranchMembers::class)->add($branch, $owner, (int) $member->getKey(), 'employee');

        $item = app(WorkspaceIndustryWorkflowService::class)->create($workspace, $branch, $owner, [
            'record_type' => 'support_case',
            'title' => 'پرونده مرجع مجاز مشاهده',
            'idempotency_key' => 'industry-workflow.after-sales-report-read-member.0001',
            'details' => [
                'product_name' => 'کالای مرجع',
                'issue_summary' => 'شرح خصوصی پرونده',
            ],
        ]);

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-workflows.reports', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/industry-workflows/reports')
                ->where('afterSalesAnalytics.totalCases', 1)
            );
        app(CurrentTenant::class)->set($tenant);

        $csvResponse = $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-workflows.after-sales-evidence.export', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]));
        $csvResponse->assertOk();
        $this->assertStringNotContainsString('پرونده مرجع مجاز مشاهده', $csvResponse->streamedContent());
        $csvContent = $csvResponse->streamedContent();
        $this->assertStringNotContainsString('پرونده مرجع مجاز مشاهده', $csvContent);
        $this->assertStringNotContainsString('شرح خصوصی پرونده', $csvContent);
        app(CurrentTenant::class)->set($tenant);

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.industry-workflows.items.transition', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
                'item' => $item->getKey(),
            ]), [
                'to_status' => 'triaged',
                'revision' => 1,
                'idempotency_key' => 'industry-workflow.after-sales-report-read-member.transition.0001',
            ])
            ->assertForbidden();
        app(CurrentTenant::class)->set($tenant);

        $unassigned = User::factory()->create();
        $tenant->users()->attach($unassigned->getKey(), ['role' => 'member', 'status' => 'active']);
        $workspace->users()->attach($unassigned->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->actingAs($unassigned)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-workflows.after-sales-evidence.export', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]))
            ->assertForbidden();
        app(CurrentTenant::class)->set($tenant);

        $this->assertDatabaseHas('industry_workflow_items', [
            'id' => $item->getKey(),
            'revision' => 1,
            'status' => 'opened',
        ]);
    }

    public function test_after_sales_report_aggregates_branch_cases_without_exposing_customer_or_case_details(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.after_sales');
        $service = app(WorkspaceIndustryWorkflowService::class);

        $makeCase = function (string $suffix, array $details, string $status = 'opened') use ($service, $workspace, $branch, $owner): IndustryWorkflowItem {
            $item = $service->create($workspace, $branch, $owner, [
                'record_type' => 'support_case',
                'title' => 'پرونده آزمایشی '.$suffix,
                'idempotency_key' => 'industry-workflow.after-sales-report-'.$suffix.'.0001',
                'details' => array_merge([
                    'product_name' => 'کالای آزمایشی',
                    'issue_summary' => 'شرح داخلی نباید وارد گزارش تجمیعی شود.',
                ], $details),
            ]);

            if ($status === 'opened') {
                return $item;
            }

            $triaged = $service->transition(
                $workspace, $branch, $item, $owner, 'triaged', 1,
                'industry-workflow.after-sales-report-'.$suffix.'-triaged.0001',
            );

            return $status === 'awaiting_parts'
                ? $service->transition(
                    $workspace, $branch, $triaged, $owner, 'awaiting_parts', 2,
                    'industry-workflow.after-sales-report-'.$suffix.'-parts.0001',
                )
                : $triaged;
        };

        $makeCase('OPEN-MISSING', []);
        $makeCase('PARTS-REPLACEMENT', [
            'warranty_reference' => 'WARRANTY-REPORT-PRIVATE',
            'purchase_reference' => 'PURCHASE-REPORT-PRIVATE',
            'resolution_type' => 'replacement',
        ], 'awaiting_parts');
        $makeCase('OPEN-WARRANTY', [
            'warranty_reference' => 'WARRANTY-REPORT-PRIVATE-2',
        ]);

        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دیگر گزارش خدمات',
            'code' => 'AFTERSALESRPT02',
        ]);
        $service->create($workspace, $otherBranch, $owner, [
            'record_type' => 'support_case',
            'title' => 'پرونده خارج از شعبه',
            'idempotency_key' => 'industry-workflow.after-sales-report-other-branch.0001',
            'details' => [
                'product_name' => 'کالای دیگر',
                'issue_summary' => 'نباید شمارش شود.',
            ],
        ]);

        $report = $service->reportData($workspace, $branch, $owner);
        $analytics = $report['afterSalesAnalytics'];

        $this->assertSame(3, $analytics['totalCases']);
        $this->assertSame(3, $analytics['openCases']);
        $this->assertSame(1, $analytics['awaitingParts']);
        $this->assertSame(1, $analytics['missingWarrantyReference']);
        $this->assertSame(2, $analytics['missingPurchaseReference']);
        $this->assertSame(1, $analytics['replacementCases']);
        $this->assertSame(1, $analytics['replacementMissingRmaReference']);

        $csvResponse = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-workflows.after-sales-evidence.export', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]));
        $csvResponse->assertOk();
        $this->assertPrivateNoStoreHeaders($csvResponse);
        $csv = $csvResponse->streamedContent();
        $this->assertStringContainsString('در انتظار قطعه', $csv);
        $this->assertStringContainsString('مرجع RMA', $csv);
        foreach (['WARRANTY-REPORT-PRIVATE', 'PURCHASE-REPORT-PRIVATE', 'شرح داخلی', 'AFTERSALESRPT02'] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $csv);
        }

        $encoded = json_encode($analytics, JSON_THROW_ON_ERROR);
        foreach (['WARRANTY-REPORT-PRIVATE', 'PURCHASE-REPORT-PRIVATE', 'شرح داخلی', 'AFTERSALESRPT02'] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $encoded);
        }
    }

    public function test_after_sales_store_product_reference_is_read_only_permission_gated_and_not_warranty_evidence(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.after_sales');

        $productId = (int) DB::table('operations_products')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'category_id' => null,
            'sku' => 'AFTER-SALES-STORE-PRODUCT-001',
            'name' => 'ترازوی دیجیتال نمونه',
            'type' => 'product',
            'unit' => 'each',
            'unit_id' => null,
            'track_inventory' => true,
            'tracking_mode' => 'serial',
            'requires_expiry_date' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $warehouseId = (int) DB::table('operations_warehouses')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'code' => 'AFTER-SALES-STORE-WH-01',
            'name' => 'انبار کالای مرجع خدمات',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('operations_stock_balances')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '1.0000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دیگر خدمات',
            'code' => 'AFTERSALES02',
        ]);
        $otherWarehouseId = (int) DB::table('operations_warehouses')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $otherBranch->getKey(),
            'code' => 'AFTER-SALES-STORE-WH-02',
            'name' => 'انبار شعبه دیگر خدمات',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('operations_stock_balances')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $otherWarehouseId,
            'product_id' => $productId,
            'quantity' => '1.0000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        if (Schema::hasColumn('operations_inventory_traceability_units', 'kind')) {
            $otherSerialUnitId = $this->createIndustryTraceabilityIdentity(
                (int) $tenant->getKey(), (int) $workspace->getKey(), $productId,
                $otherWarehouseId,
                'serial', 'AS-SERIAL-001', null, $owner,
            );
            $this->recordIndustryTraceabilityMovement(
                (int) $tenant->getKey(), (int) $workspace->getKey(), $otherWarehouseId, $productId,
                $otherSerialUnitId, '1.0000', 'after-sales-other-branch-serial', $owner,
            );

            $mainSerialUnitId = $this->createIndustryTraceabilityIdentity(
                (int) $tenant->getKey(), (int) $workspace->getKey(), $productId,
                $warehouseId,
                'serial', 'AS-SERIAL-002', null, $owner,
            );
            $this->recordIndustryTraceabilityMovement(
                (int) $tenant->getKey(), (int) $workspace->getKey(), $warehouseId, $productId,
                $mainSerialUnitId, '1.0000', 'after-sales-main-branch-serial', $owner,
            );
        } else {
            DB::table('operations_inventory_traceability_units')->insert([
                [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'product_id' => $productId,
                    'warehouse_id' => $otherWarehouseId,
                    'tracking_mode' => 'serial',
                    'lot_number' => null,
                    'serial_number' => 'AS-SERIAL-001',
                    'expires_on' => null,
                    'received_quantity' => '1.0000',
                    'remaining_quantity' => '1.0000',
                    'origin_unit_id' => null,
                    'source_type' => 'industry-test',
                    'source_id' => null,
                    'source_item_id' => null,
                    'created_by' => $owner->getKey(),
                    'received_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'product_id' => $productId,
                    'warehouse_id' => $warehouseId,
                    'tracking_mode' => 'serial',
                    'lot_number' => null,
                    'serial_number' => 'AS-SERIAL-002',
                    'expires_on' => null,
                    'received_quantity' => '1.0000',
                    'remaining_quantity' => '1.0000',
                    'origin_unit_id' => null,
                    'source_type' => 'industry-test',
                    'source_id' => null,
                    'source_item_id' => null,
                    'created_by' => $owner->getKey(),
                    'received_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);

        }

        $rmaSupplierId = (int) DB::table('operations_parties')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'AFTER-SALES-RMA-SUPPLIER-001',
            'name' => 'مرکز خدمات مجاز نمونه',
            'type' => 'supplier',
            'phone' => null,
            'email' => null,
            'status' => 'active',
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(WorkspaceIndustryWorkflowService::class);
        $case = $service->create($workspace, $branch, $owner, [
            'record_type' => 'support_case',
            'title' => 'درخواست بررسی ترازوی دیجیتال',
            'idempotency_key' => 'industry-workflow.after-sales.store-link.case.0001',
            'details' => [
                'product_name' => 'ترازوی دیجیتال نمونه',
                'serial_number' => 'as-serial-001',
                'issue_summary' => 'درخواست بررسی خطای نمایشگر',
                'store_sku' => 'after-sales-store-product-001',
                'rma_reference' => 'RMA-EXT-2026-001',
                'rma_supplier_code' => 'after-sales-rma-supplier-001',
            ],
        ]);
        $this->assertSame($productId, (int) $case->linked_product_id);
        $this->assertEmpty($case->details['warranty_reference'] ?? null);
        $this->assertEmpty($case->details['purchase_reference'] ?? null);
        $this->assertSame($rmaSupplierId, (int) $case->linked_supplier_party_id);

        $matchedCase = $service->create($workspace, $branch, $owner, [
            'record_type' => 'support_case',
            'title' => 'درخواست بررسی سریال موجود در شعبه',
            'idempotency_key' => 'industry-workflow.after-sales.store-link.case.0002',
            'details' => [
                'product_name' => 'ترازوی دیجیتال نمونه',
                'serial_number' => 'as-serial-002',
                'issue_summary' => 'درخواست بررسی شماره سریال',
                'store_sku' => 'after-sales-store-product-001',
            ],
        ]);
        $this->assertSame($productId, (int) $matchedCase->linked_product_id);

        $page = $service->pageData($workspace, $branch, $owner);
        $row = collect($page['items'])->firstWhere('id', (int) $case->getKey());
        $this->assertSame($productId, (int) $row['linkedProduct']['id']);
        $this->assertSame('AFTER-SALES-STORE-PRODUCT-001', $row['linkedProduct']['sku']);
        $this->assertSame('1.0000', $row['linkedProduct']['branchOnHand']);
        $this->assertSame([
            'id' => $rmaSupplierId,
            'code' => 'AFTER-SALES-RMA-SUPPLIER-001',
            'name' => 'مرکز خدمات مجاز نمونه',
            'status' => 'active',
        ], $row['linkedSupplier']);
        $this->assertFalse($row['linkedInventorySerial']['matched']);
        $this->assertSame(0, $row['linkedInventorySerial']['traceUnitCount']);

        $matchedRow = collect($page['items'])->firstWhere('id', (int) $matchedCase->getKey());
        $this->assertTrue($matchedRow['linkedInventorySerial']['matched']);
        $this->assertSame(1, $matchedRow['linkedInventorySerial']['traceUnitCount']);
        $this->assertSame('1.0000', $matchedRow['linkedInventorySerial']['physicalRemaining']);

        $report = $service->reportExportData($workspace, $branch, $owner);
        $selectedColumns = $report['query']->getQuery()->columns ?? [];
        $this->assertNotContains('details->store_sku as detail_store_sku', $selectedColumns);
        $this->assertNotContains('details->rma_reference as detail_rma_reference', $selectedColumns);
        $this->assertNotContains('details->rma_supplier_code as detail_rma_supplier_code', $selectedColumns);

        $ownerRole = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->value('role');
        $this->assertNotEmpty($ownerRole);
        $restrictedRole = 'after.sales.workflow.without.operations.view';
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $restrictedRole,
            'name' => 'مسئول خدمات بدون مشاهده عملیات',
            'permissions' => json_encode([
                'workspace.view',
                'branches.view',
                'industry_workflows.view',
                'industry_workflows.manage',
            ], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['role' => $restrictedRole, 'updated_at' => now()]);
        $this->grantBranchScopedIndustryWorkflowAccess($tenant, $workspace, $branch, $owner);

        $restrictedDefinition = $service->definition($workspace, $branch, $owner);
        $this->assertArrayNotHasKey('store_sku', $restrictedDefinition['record_types']['support_case']['fields']);
        $this->assertArrayNotHasKey('rma_reference', $restrictedDefinition['record_types']['support_case']['fields']);
        $this->assertArrayNotHasKey('rma_supplier_code', $restrictedDefinition['record_types']['support_case']['fields']);
        $restrictedPage = $service->pageData($workspace, $branch, $owner);
        $restrictedRow = collect($restrictedPage['items'])->firstWhere('id', (int) $case->getKey());
        $this->assertNull($restrictedRow['linkedProduct']);
        $this->assertNull($restrictedRow['linkedSupplier']);
        $this->assertArrayNotHasKey('rma_reference', $restrictedRow['editableDetails']);
        $this->assertArrayNotHasKey('rma_supplier_code', $restrictedRow['editableDetails']);
        $this->assertFalse(collect($restrictedRow['details'])->contains(
            static fn (array $detail): bool => in_array($detail['key'], ['rma_reference', 'rma_supplier_code'], true),
        ));
        $restrictedMatchedRow = collect($restrictedPage['items'])->firstWhere('id', (int) $matchedCase->getKey());
        $this->assertNull($restrictedMatchedRow['linkedInventorySerial']);
        $this->assertArrayNotHasKey('store_sku', $restrictedRow['editableDetails']);
        $this->assertFalse(collect($restrictedRow['details'])->contains(
            static fn (array $detail): bool => $detail['key'] === 'store_sku',
        ));

        $safeEdit = $service->updateDetails(
            $workspace,
            $branch,
            $case,
            $owner,
            ['inspection_summary' => 'بررسی اولیه بدون تأیید ضمانت ثبت شد'],
            1,
            'industry-workflow.after-sales.store-link.hidden-preserved.0001',
        );
        $this->assertSame($productId, (int) $safeEdit->linked_product_id);
        $this->assertSame('after-sales-store-product-001', $safeEdit->details['store_sku']);
        $this->assertSame($rmaSupplierId, (int) $safeEdit->linked_supplier_party_id);
        $this->assertSame('after-sales-rma-supplier-001', $safeEdit->details['rma_supplier_code']);
        $this->assertSame('RMA-EXT-2026-001', $safeEdit->details['rma_reference']);
        $this->assertEmpty($safeEdit->details['warranty_reference'] ?? null);
        $this->assertEmpty($safeEdit->details['purchase_reference'] ?? null);

        try {
            $service->updateDetails(
                $workspace,
                $branch,
                $safeEdit,
                $owner,
                ['store_sku' => ''],
                2,
                'industry-workflow.after-sales.store-link.unlink-denied.0001',
            );
            $this->fail('Clearing a canonical Store product reference requires operations.view.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('industry_workflow_items', [
                'id' => $case->getKey(),
                'linked_product_id' => $productId,
                'revision' => 2,
            ]);
        }

        try {
            $service->updateDetails(
                $workspace,
                $branch,
                $safeEdit,
                $owner,
                ['rma_supplier_code' => ''],
                2,
                'industry-workflow.after-sales.rma-link.unlink-denied.0001',
            );
            $this->fail('Clearing a canonical RMA supplier link requires operations.view.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('industry_workflow_items', [
                'id' => $case->getKey(),
                'linked_supplier_party_id' => $rmaSupplierId,
                'revision' => 2,
            ]);
        }

        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['role' => $ownerRole, 'updated_at' => now()]);

        $this->assertDatabaseHas('operations_parties', [
            'id' => $rmaSupplierId,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '1.0000',
        ]);
    }

    public function test_after_sales_settings_gate_warranty_inspection_and_resolution_evidence(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.after_sales');
        app(InstallWorkspaceIndustryPack::class)->configureSettings($workspace, $owner, [
            'default_period' => 'month',
            'compare_previous_period' => false,
            'require_warranty_reference_before_triage' => true,
            'require_inspection_summary_before_service' => true,
            'require_resolution_type_before_ready' => true,
            'require_rma_reference_and_supplier_before_replacement' => true,
        ]);

        $rmaSupplierId = (int) DB::table('operations_parties')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'AFTER-SALES-POLICY-RMA-001',
            'name' => 'مرکز خدمات مجاز برای تعویض',
            'type' => 'supplier',
            'phone' => null,
            'email' => null,
            'status' => 'active',
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(WorkspaceIndustryWorkflowService::class);
        $case = $service->create($workspace, $branch, $owner, [
            'record_type' => 'support_case',
            'title' => 'درخواست بررسی خدمات پس از فروش',
            'idempotency_key' => 'industry-workflow.after-sales-settings.case.0001',
            'details' => [
                'product_name' => 'کالای نمونه',
                'issue_summary' => 'درخواست بررسی عملکرد کالا',
            ],
        ]);

        try {
            $service->transition(
                $workspace, $branch, $case, $owner, 'triaged', 1,
                'industry-workflow.after-sales-settings.missing-warranty.0001',
            );
            $this->fail('The configured warranty reference must block triage.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.warranty_reference', $exception->errors());
        }

        $withWarranty = $service->updateDetails(
            $workspace, $branch, $case, $owner,
            ['warranty_reference' => 'WARRANTY-CASE-001'],
            1, 'industry-workflow.after-sales-settings.warranty.0001',
        );
        $triaged = $service->transition(
            $workspace, $branch, $withWarranty, $owner, 'triaged', 2,
            'industry-workflow.after-sales-settings.triaged.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $triaged, $owner, 'in_service', 3,
                'industry-workflow.after-sales-settings.missing-inspection.0001',
            );
            $this->fail('The configured inspection summary must block service start.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.inspection_summary', $exception->errors());
        }

        $withInspection = $service->updateDetails(
            $workspace, $branch, $triaged, $owner,
            ['inspection_summary' => 'بررسی اولیه ثبت شد'],
            3, 'industry-workflow.after-sales-settings.inspection.0001',
        );
        $inService = $service->transition(
            $workspace, $branch, $withInspection, $owner, 'in_service', 4,
            'industry-workflow.after-sales-settings.in-service.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $inService, $owner, 'ready', 5,
                'industry-workflow.after-sales-settings.missing-resolution.0001',
            );
            $this->fail('The configured resolution type must block ready status.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.resolution_type', $exception->errors());
        }

        $withResolution = $service->updateDetails(
            $workspace, $branch, $inService, $owner,
            ['resolution_type' => 'replacement'],
            5, 'industry-workflow.after-sales-settings.resolution.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $withResolution, $owner, 'ready', 6,
                'industry-workflow.after-sales-settings.missing-rma-reference.0001',
            );
            $this->fail('A configured external RMA reference must block replacement readiness.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.rma_reference', $exception->errors());
        }

        $withRmaReference = $service->updateDetails(
            $workspace, $branch, $withResolution, $owner,
            ['rma_reference' => 'RMA-REPLACEMENT-2026-001'],
            6, 'industry-workflow.after-sales-settings.rma-reference.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $withRmaReference, $owner, 'ready', 7,
                'industry-workflow.after-sales-settings.missing-rma-supplier.0001',
            );
            $this->fail('A canonical active RMA provider link must block replacement readiness.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.rma_supplier_code', $exception->errors());
        }

        $withRmaSupplier = $service->updateDetails(
            $workspace, $branch, $withRmaReference, $owner,
            ['rma_supplier_code' => 'AFTER-SALES-POLICY-RMA-001'],
            7, 'industry-workflow.after-sales-settings.rma-supplier.0001',
        );
        $this->assertSame($rmaSupplierId, (int) $withRmaSupplier->linked_supplier_party_id);

        $ready = $service->transition(
            $workspace, $branch, $withRmaSupplier, $owner, 'ready', 8,
            'industry-workflow.after-sales-settings.ready.0001',
        );

        $this->assertSame('ready', $ready->status);
    }

    public function test_stone_processing_settings_require_measurement_basis_and_quality_reference(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('industrial.stone_processing');
        app(InstallWorkspaceIndustryPack::class)->configureSettings($workspace, $owner, [
            'default_period' => 'month',
            'compare_previous_period' => false,
            'require_dimensions_before_quotation' => true,
            'require_quality_reference_before_ready' => true,
        ]);

        $service = app(WorkspaceIndustryWorkflowService::class);
        $job = $service->create($workspace, $branch, $owner, [
            'record_type' => 'stone_job',
            'title' => 'سفارش برش و آماده‌سازی سنگ',
            'idempotency_key' => 'industry-workflow.stone-settings.job.0001',
            'details' => [
                'stone_type' => 'سنگ نمونه',
                'quantity' => 12,
                'unit' => 'قطعه',
            ],
        ]);
        $measured = $service->transition(
            $workspace, $branch, $job, $owner, 'measured', 1,
            'industry-workflow.stone-settings.measured.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $measured, $owner, 'quoted', 2,
                'industry-workflow.stone-settings.missing-dimensions.0001',
            );
            $this->fail('A measurement basis must be present before quotation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.area_sqm', $exception->errors());
        }

        $withDimensions = $service->updateDetails(
            $workspace, $branch, $measured, $owner,
            ['length_mm' => 1200, 'width_mm' => 600],
            2, 'industry-workflow.stone-settings.dimensions.0001',
        );
        $quoted = $service->transition(
            $workspace, $branch, $withDimensions, $owner, 'quoted', 3,
            'industry-workflow.stone-settings.quoted.0001',
        );
        $approved = $service->transition(
            $workspace, $branch, $quoted, $owner, 'approved', 4,
            'industry-workflow.stone-settings.approved.0001',
        );
        $inProcess = $service->transition(
            $workspace, $branch, $approved, $owner, 'in_process', 5,
            'industry-workflow.stone-settings.in-process.0001',
        );
        $qualityCheck = $service->transition(
            $workspace, $branch, $inProcess, $owner, 'quality_check', 6,
            'industry-workflow.stone-settings.quality-check.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $qualityCheck, $owner, 'ready', 7,
                'industry-workflow.stone-settings.missing-quality-reference.0001',
            );
            $this->fail('The configured quality reference must block ready status.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.quality_check_reference', $exception->errors());
        }

        $withQualityReference = $service->updateDetails(
            $workspace, $branch, $qualityCheck, $owner,
            ['quality_check_reference' => 'STONE-QA-001'],
            7, 'industry-workflow.stone-settings.quality-reference.0001',
        );
        $ready = $service->transition(
            $workspace, $branch, $withQualityReference, $owner, 'ready', 8,
            'industry-workflow.stone-settings.ready.0001',
        );

        $this->assertSame('ready', $ready->status);
    }

    public function test_print_service_settings_gate_file_date_and_finishing_evidence(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.print_copy_center');
        app(InstallWorkspaceIndustryPack::class)->configureSettings($workspace, $owner, [
            'default_period' => 'month',
            'compare_previous_period' => false,
            'require_file_reference_before_approval' => true,
            'require_promised_date_before_approval' => true,
            'require_finishing_type_before_finishing' => true,
        ]);

        $service = app(WorkspaceIndustryWorkflowService::class);
        $job = $service->create($workspace, $branch, $owner, [
            'record_type' => 'print_job',
            'title' => 'سفارش چاپ',
            'idempotency_key' => 'industry-workflow.print-settings.job.0001',
            'details' => [
                'print_product' => 'چاپ بروشور',
                'copy_count' => 500,
            ],
        ]);
        $quoted = $service->transition(
            $workspace, $branch, $job, $owner, 'quoted', 1,
            'industry-workflow.print-settings.quoted.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $quoted, $owner, 'approved', 2,
                'industry-workflow.print-settings.missing-file.0001',
            );
            $this->fail('The configured file reference must block approval.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.file_reference', $exception->errors());
        }

        $withFile = $service->updateDetails(
            $workspace, $branch, $quoted, $owner,
            ['file_reference' => 'PRINT-FILE-001'],
            2, 'industry-workflow.print-settings.file.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $withFile, $owner, 'approved', 3,
                'industry-workflow.print-settings.missing-date.0001',
            );
            $this->fail('The configured promised date must block approval.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.promised_date', $exception->errors());
        }

        $withDate = $service->updateDetails(
            $workspace, $branch, $withFile, $owner,
            ['promised_date' => '2027-01-30'],
            3, 'industry-workflow.print-settings.date.0001',
        );
        $approved = $service->transition(
            $workspace, $branch, $withDate, $owner, 'approved', 4,
            'industry-workflow.print-settings.approved.0001',
        );
        $inProduction = $service->transition(
            $workspace, $branch, $approved, $owner, 'in_production', 5,
            'industry-workflow.print-settings.in-production.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $inProduction, $owner, 'finishing', 6,
                'industry-workflow.print-settings.missing-finishing.0001',
            );
            $this->fail('The configured finishing type must block finishing.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.finishing_type', $exception->errors());
        }

        $withFinishing = $service->updateDetails(
            $workspace, $branch, $inProduction, $owner,
            ['finishing_type' => 'صحافی نمونه'],
            6, 'industry-workflow.print-settings.finishing-type.0001',
        );
        $finishing = $service->transition(
            $workspace, $branch, $withFinishing, $owner, 'finishing', 7,
            'industry-workflow.print-settings.finishing.0001',
        );

        $this->assertSame('finishing', $finishing->status);
    }

    public function test_hvac_settings_gate_location_equipment_and_technician_evidence(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.heating_cooling');
        app(InstallWorkspaceIndustryPack::class)->configureSettings($workspace, $owner, [
            'default_period' => 'month',
            'compare_previous_period' => false,
            'require_site_location_before_scheduling' => true,
            'require_equipment_reference_before_inspection' => true,
            'require_technician_before_service' => true,
        ]);

        $service = app(WorkspaceIndustryWorkflowService::class);
        $order = $service->create($workspace, $branch, $owner, [
            'record_type' => 'service_order',
            'title' => 'درخواست خدمات تأسیسات',
            'idempotency_key' => 'industry-workflow.hvac-settings.order.0001',
            'details' => [
                'equipment_category' => 'تجهیز تهویه',
                'service_summary' => 'درخواست بازدید و خدمات دوره‌ای',
            ],
        ]);

        try {
            $service->transition(
                $workspace, $branch, $order, $owner, 'scheduled', 1,
                'industry-workflow.hvac-settings.missing-location.0001',
            );
            $this->fail('The configured site location must block scheduling.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.site_location', $exception->errors());
        }

        $withLocation = $service->updateDetails(
            $workspace, $branch, $order, $owner,
            ['site_location' => 'ساختمان مرکزی، طبقه دوم'],
            1, 'industry-workflow.hvac-settings.location.0001',
        );
        $scheduled = $service->transition(
            $workspace, $branch, $withLocation, $owner, 'scheduled', 2,
            'industry-workflow.hvac-settings.scheduled.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $scheduled, $owner, 'inspected', 3,
                'industry-workflow.hvac-settings.missing-equipment.0001',
            );
            $this->fail('The configured equipment reference must block inspection completion.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.equipment_reference', $exception->errors());
        }

        $withEquipment = $service->updateDetails(
            $workspace, $branch, $scheduled, $owner,
            ['equipment_reference' => 'HVAC-EQUIP-001'],
            3, 'industry-workflow.hvac-settings.equipment.0001',
        );
        $inspected = $service->transition(
            $workspace, $branch, $withEquipment, $owner, 'inspected', 4,
            'industry-workflow.hvac-settings.inspected.0001',
        );
        $quoted = $service->transition(
            $workspace, $branch, $inspected, $owner, 'quoted', 5,
            'industry-workflow.hvac-settings.quoted.0001',
        );
        $approved = $service->transition(
            $workspace, $branch, $quoted, $owner, 'approved', 6,
            'industry-workflow.hvac-settings.approved.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $approved, $owner, 'in_service', 7,
                'industry-workflow.hvac-settings.missing-technician.0001',
            );
            $this->fail('The configured technician reference must block service start.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.technician_name', $exception->errors());
        }

        $withTechnician = $service->updateDetails(
            $workspace, $branch, $approved, $owner,
            ['technician_name' => 'مسئول نمونه'],
            7, 'industry-workflow.hvac-settings.technician.0001',
        );
        $inService = $service->transition(
            $workspace, $branch, $withTechnician, $owner, 'in_service', 8,
            'industry-workflow.hvac-settings.in-service.0001',
        );

        $this->assertSame('in_service', $inService->status);
    }

    public function test_catering_settings_gate_menu_preparation_and_food_safety_evidence(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.catering');
        app(InstallWorkspaceIndustryPack::class)->configureSettings($workspace, $owner, [
            'default_period' => 'month',
            'compare_previous_period' => false,
            'require_menu_reference_before_confirmation' => true,
            'require_preparation_reference_before_preparing' => true,
            'require_food_safety_reference_before_ready' => true,
        ]);

        $service = app(WorkspaceIndustryWorkflowService::class);
        $order = $service->create($workspace, $branch, $owner, [
            'record_type' => 'catering_order',
            'title' => 'سفارش پذیرایی رویداد',
            'idempotency_key' => 'industry-workflow.catering-settings.order.0001',
            'details' => [
                'event_reference' => 'CATERING-EVENT-001',
                'event_date' => '2027-02-10',
                'guest_count' => 80,
            ],
        ]);
        $quoted = $service->transition(
            $workspace, $branch, $order, $owner, 'quoted', 1,
            'industry-workflow.catering-settings.quoted.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $quoted, $owner, 'confirmed', 2,
                'industry-workflow.catering-settings.missing-menu.0001',
            );
            $this->fail('The configured menu reference must block confirmation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.menu_reference', $exception->errors());
        }

        $withMenu = $service->updateDetails(
            $workspace, $branch, $quoted, $owner,
            ['menu_reference' => 'CATERING-MENU-001'],
            2, 'industry-workflow.catering-settings.menu.0001',
        );
        $confirmed = $service->transition(
            $workspace, $branch, $withMenu, $owner, 'confirmed', 3,
            'industry-workflow.catering-settings.confirmed.0001',
        );
        $planned = $service->transition(
            $workspace, $branch, $confirmed, $owner, 'planned', 4,
            'industry-workflow.catering-settings.planned.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $planned, $owner, 'preparing', 5,
                'industry-workflow.catering-settings.missing-preparation.0001',
            );
            $this->fail('The configured preparation reference must block preparation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.preparation_reference', $exception->errors());
        }

        $withPreparation = $service->updateDetails(
            $workspace, $branch, $planned, $owner,
            ['preparation_reference' => 'CATERING-PREP-001'],
            5, 'industry-workflow.catering-settings.preparation.0001',
        );
        $preparing = $service->transition(
            $workspace, $branch, $withPreparation, $owner, 'preparing', 6,
            'industry-workflow.catering-settings.preparing.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $preparing, $owner, 'ready', 7,
                'industry-workflow.catering-settings.missing-food-safety.0001',
            );
            $this->fail('The configured food-safety reference must block ready status.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.food_safety_check_reference', $exception->errors());
        }

        $withSafetyReference = $service->updateDetails(
            $workspace, $branch, $preparing, $owner,
            ['food_safety_check_reference' => 'CATERING-FOOD-SAFETY-001'],
            7, 'industry-workflow.catering-settings.food-safety.0001',
        );
        $ready = $service->transition(
            $workspace, $branch, $withSafetyReference, $owner, 'ready', 8,
            'industry-workflow.catering-settings.ready.0001',
        );

        $this->assertSame('ready', $ready->status);
    }

    public function test_general_manufacturing_settings_require_actual_output_and_quality_reference_before_release(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('industrial.workshop');
        app(InstallWorkspaceIndustryPack::class)->configureSettings($workspace, $owner, [
            'default_period' => 'month',
            'compare_previous_period' => false,
            'require_actual_quantity_before_release' => true,
            'require_quality_reference_before_release' => true,
        ]);

        $service = app(WorkspaceIndustryWorkflowService::class);
        $job = $service->create($workspace, $branch, $owner, [
            'record_type' => 'production_job',
            'title' => 'سفارش تولید کارگاه',
            'idempotency_key' => 'industry-workflow.generic-production-settings.job.0001',
            'details' => [
                'product_name' => 'محصول نمونه',
                'planned_quantity' => 100,
                'unit' => 'عدد',
            ],
        ]);
        $inProgress = $service->transition(
            $workspace, $branch, $job, $owner, 'in_progress', 1,
            'industry-workflow.generic-production-settings.in-progress.0001',
        );
        $qualityHold = $service->transition(
            $workspace, $branch, $inProgress, $owner, 'quality_hold', 2,
            'industry-workflow.generic-production-settings.quality-hold.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $qualityHold, $owner, 'released', 3,
                'industry-workflow.generic-production-settings.missing-actual.0001',
            );
            $this->fail('The configured actual output requirement must block release.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.actual_quantity', $exception->errors());
        }

        $withActual = $service->updateDetails(
            $workspace, $branch, $qualityHold, $owner,
            ['actual_quantity' => 96],
            3, 'industry-workflow.generic-production-settings.actual.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $withActual, $owner, 'released', 4,
                'industry-workflow.generic-production-settings.missing-quality.0001',
            );
            $this->fail('The configured quality reference must block release.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.quality_check_reference', $exception->errors());
        }

        $withQuality = $service->updateDetails(
            $workspace, $branch, $withActual, $owner,
            ['quality_check_reference' => 'WORKSHOP-QA-001'],
            4, 'industry-workflow.generic-production-settings.quality.0001',
        );
        $released = $service->transition(
            $workspace, $branch, $withQuality, $owner, 'released', 5,
            'industry-workflow.generic-production-settings.released.0001',
        );

        $this->assertSame('released', $released->status);
    }

    public function test_general_manufacturing_can_require_a_completed_same_branch_manufacturing_order_before_release(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('industrial.workshop');
        app(InstallWorkspaceIndustryPack::class)->configureSettings($workspace, $owner, [
            'default_period' => 'month',
            'compare_previous_period' => false,
            'require_actual_quantity_before_release' => true,
            'require_quality_reference_before_release' => true,
            'require_completed_manufacturing_order_before_release' => true,
        ]);

        $operations = app(SharedOperationsService::class);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'industry-mfg-bridge-product-0001',
            'name' => 'محصول مرجع کارگاه',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $otherProductId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'industry-mfg-bridge-other-product-01',
            'sku' => 'INDUSTRY-MFG-BRIDGE-OTHER',
            'name' => 'محصول نامرتبط',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $manufacturingProductSku = (string) DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $productId)
            ->value('sku');
        $this->assertNotSame('', $manufacturingProductSku);
        $this->assertDatabaseHas('operations_products', [
            'id' => $productId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'sku' => $manufacturingProductSku,
            'name' => 'محصول مرجع کارگاه',
        ]);
        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم تولید',
            'code' => 'MFG-BRIDGE-02',
            'is_main' => false,
        ]);
        $warehouse = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'name' => 'انبار شعبه اصلی',
            'branch_id' => $branch->getKey(),
        ]);
        $otherWarehouse = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'name' => 'انبار شعبه دوم',
            'branch_id' => $otherBranch->getKey(),
        ]);

        $insertBom = function (int $bomProductId, string $key) use ($tenant, $workspace, $owner): int {
            return (int) DB::table('manufacturing_boms')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'product_id' => $bomProductId,
                'version' => 1,
                'status' => 'approved',
                'idempotency_key' => $key,
                'payload_hash' => hash('sha256', $key),
                'output_quantity' => '1.0000',
                'yield_percent' => '100.0000',
                'allowed_scrap_percent' => '0.0000',
                'valid_from' => today()->toDateString(),
                'valid_until' => null,
                'notes' => 'Manufacturing handoff regression fixture',
                'created_by' => $owner->getKey(),
                'approved_by' => $owner->getKey(),
                'approved_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        };
        $bomId = $insertBom($productId, 'industry-mfg-bridge-bom-0001');
        $otherBomId = $insertBom($otherProductId, 'industry-mfg-bridge-other-bom-01');

        $insertOrder = function (
            int $branchId,
            int $warehouseId,
            int $orderProductId,
            int $orderBomId,
            string $orderNumber,
            string $status,
            string $producedQuantity,
            string $plannedQuantity = '96.0000',
            bool $recordInventoryOutput = true,
        ) use ($tenant, $workspace, $owner): void {
            $orderId = (int) DB::table('manufacturing_production_orders')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branchId,
                'product_id' => $orderProductId,
                'bom_id' => $orderBomId,
                'warehouse_id' => $warehouseId,
                'work_center_id' => null,
                'order_number' => $orderNumber,
                'planned_quantity' => $plannedQuantity,
                'allowed_scrap_percent' => '0.0000',
                'produced_quantity' => $producedQuantity,
                'status' => $status,
                'planned_start_on' => today()->toDateString(),
                'planned_finish_on' => today()->toDateString(),
                'started_at' => now(),
                'completed_at' => $status === 'completed' ? now() : null,
                'cancelled_at' => null,
                'idempotency_key' => 'industry-mfg-bridge-order-'.$orderNumber,
                'payload_hash' => hash('sha256', $orderNumber.':'.$status.':'.$producedQuantity),
                'notes' => 'Manufacturing handoff regression fixture',
                'created_by' => $owner->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($status !== 'completed' || ! $recordInventoryOutput) {
                return;
            }

            $movementId = (int) DB::table('operations_inventory_movements')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'warehouse_id' => $warehouseId,
                'product_id' => $orderProductId,
                'type' => 'manufacturing_output',
                'reason' => 'Industry Pack manufacturing bridge fixture',
                'quantity' => $producedQuantity,
                'reference_type' => 'manufacturing_order',
                'reference_id' => $orderId,
                'idempotency_key' => 'mfg-bridge-stock-output-'.$orderNumber,
                'created_by' => $owner->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('manufacturing_production_outputs')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'production_order_id' => $orderId,
                'product_id' => $orderProductId,
                'warehouse_id' => $warehouseId,
                'quantity' => $producedQuantity,
                'scrap_quantity' => '0.0000',
                'inventory_movement_id' => $movementId,
                'idempotency_key' => 'mfg-bridge-output-'.$orderNumber,
                'payload_hash' => hash('sha256', $orderNumber.':'.$producedQuantity),
                'created_by' => $owner->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        };

        $insertOrder((int) $otherBranch->getKey(), $otherWarehouse, $productId, $bomId, 'MFG-BRIDGE-OTHER-BRANCH', 'completed', '96.0000');
        $insertOrder((int) $branch->getKey(), $warehouse, $productId, $bomId, 'MFG-BRIDGE-INCOMPLETE', 'in_progress', '96.0000');
        $insertOrder((int) $branch->getKey(), $warehouse, $otherProductId, $otherBomId, 'MFG-BRIDGE-WRONG-PRODUCT', 'completed', '96.0000');
        $insertOrder((int) $branch->getKey(), $warehouse, $productId, $bomId, 'MFG-BRIDGE-WRONG-QUANTITY', 'completed', '95.0000', '90.0000');
        $insertOrder((int) $branch->getKey(), $warehouse, $productId, $bomId, 'MFG-BRIDGE-UNDER-PLAN', 'completed', '95.0000', '96.0000');
        $insertOrder((int) $branch->getKey(), $warehouse, $productId, $bomId, 'MFG-BRIDGE-NO-OUTPUT', 'completed', '96.0000', '96.0000', false);
        $insertOrder((int) $branch->getKey(), $warehouse, $productId, $bomId, 'MFG-BRIDGE-COMPLETE', 'completed', '96.0000');
        $wrongQuantityFixture = DB::table('manufacturing_production_orders as orders')
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'orders.product_id')
                    ->on('products.tenant_id', '=', 'orders.tenant_id')
                    ->on('products.workspace_id', '=', 'orders.workspace_id');
            })
            ->where('orders.tenant_id', $tenant->getKey())
            ->where('orders.workspace_id', $workspace->getKey())
            ->where('orders.branch_id', $branch->getKey())
            ->where('orders.order_number', 'MFG-BRIDGE-WRONG-QUANTITY')
            ->first([
                'orders.product_id',
                'orders.planned_quantity',
                'orders.produced_quantity',
                'products.sku',
                'products.name',
            ]);
        $this->assertNotNull($wrongQuantityFixture);
        $this->assertSame($productId, (int) $wrongQuantityFixture->product_id);
        $this->assertSame($manufacturingProductSku, $wrongQuantityFixture->sku);
        $this->assertSame('محصول مرجع کارگاه', $wrongQuantityFixture->name);
        $this->assertSame(0, Decimal::compare((string) $wrongQuantityFixture->planned_quantity, '90.0000'));
        $this->assertSame(0, Decimal::compare((string) $wrongQuantityFixture->produced_quantity, '95.0000'));

        $service = app(WorkspaceIndustryWorkflowService::class);
        $job = $service->create($workspace, $branch, $owner, [
            'record_type' => 'production_job',
            'title' => 'سفارش تولید متصل به ماژول تولید',
            'idempotency_key' => 'industry-workflow.mfg-bridge.job.0001',
            'details' => [
                'product_name' => 'محصول مرجع کارگاه',
                'planned_quantity' => 100,
                'unit' => 'عدد',
            ],
        ]);
        $inProgress = $service->transition(
            $workspace, $branch, $job, $owner, 'in_progress', 1,
            'industry-workflow.mfg-bridge.in-progress.0001',
        );
        $qualityHold = $service->transition(
            $workspace, $branch, $inProgress, $owner, 'quality_hold', 2,
            'industry-workflow.mfg-bridge.quality-hold.0001',
        );
        $withActual = $service->updateDetails(
            $workspace, $branch, $qualityHold, $owner, ['actual_quantity' => 96],
            3, 'industry-workflow.mfg-bridge.actual.0001',
        );
        $withQuality = $service->updateDetails(
            $workspace, $branch, $withActual, $owner, ['quality_check_reference' => 'WORKSHOP-QA-BRIDGE-001'],
            4, 'industry-workflow.mfg-bridge.quality.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $withQuality, $owner, 'released', 5,
                'industry-workflow.mfg-bridge.missing-reference.0001',
            );
            $this->fail('The configured completed Manufacturing order reference must block release.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.manufacturing_order_reference', $exception->errors());
        }

        $invalidReferences = [
            ['MFG-BRIDGE-OTHER-BRANCH', 'cross-branch', 'manufacturing_order_reference'],
            ['MFG-BRIDGE-INCOMPLETE', 'incomplete', 'manufacturing_order_reference'],
            ['MFG-BRIDGE-NO-OUTPUT', 'completed-without-receipt', 'manufacturing_order_reference'],
            ['MFG-BRIDGE-WRONG-PRODUCT', 'wrong-product', 'manufacturing_product_sku'],
            ['MFG-BRIDGE-WRONG-QUANTITY', 'wrong-quantity', 'actual_quantity'],
            ['MFG-BRIDGE-UNDER-PLAN', 'under-plan-after-reversal', 'manufacturing_order_reference'],
        ];
        $currentDetails = $withQuality;
        $revision = (int) $currentDetails->revision;

        foreach ($invalidReferences as [$reference, $suffix, $errorKey]) {
            $withReference = $service->updateDetails(
                $workspace, $branch, $currentDetails, $owner,
                ['manufacturing_order_reference' => $reference, 'manufacturing_product_sku' => $manufacturingProductSku],
                $revision,
                'industry-workflow.mfg-bridge.'.$suffix.'.0001',
            );
            $revision++;
            $this->assertSame(
                $manufacturingProductSku,
                $withReference->details['manufacturing_product_sku'] ?? null,
                'The Manufacturing product SKU must survive workflow detail normalization.',
            );

            try {
                $service->transition(
                    $workspace, $branch, $withReference, $owner, 'released', $revision,
                    'industry-workflow.mfg-bridge.'.$suffix.'-release.0001',
                );
                $this->fail('An invalid Manufacturing order handoff must not release the production job.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey(
                    'details.'.$errorKey,
                    $exception->errors(),
                    'Unexpected Manufacturing handoff validation for '.$reference.': '.implode(', ', array_keys($exception->errors())),
                );
            }

            $currentDetails = $withReference;
        }

        $validReference = $service->updateDetails(
            $workspace, $branch, $currentDetails, $owner,
            ['manufacturing_order_reference' => 'MFG-BRIDGE-COMPLETE', 'manufacturing_product_sku' => $manufacturingProductSku],
            $revision,
            'industry-workflow.mfg-bridge.valid-reference.0001',
        );
        $revision++;
        $released = $service->transition(
            $workspace, $branch, $validReference, $owner, 'released', $revision,
            'industry-workflow.mfg-bridge.released.0001',
        );

        $this->assertSame('released', $released->status);
        $this->assertSame($revision + 1, (int) $released->revision);
        // The under-plan fixture represents a completed order whose net output fell below plan after a reversal.
    }

    public function test_contracting_settings_gate_due_date_valuation_and_completion_references(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('contracting.independent');
        app(InstallWorkspaceIndustryPack::class)->configureSettings($workspace, $owner, [
            'default_period' => 'month',
            'compare_previous_period' => false,
            'require_due_date_before_approval' => true,
            'require_valuation_reference_before_certification' => true,
            'require_approval_reference_before_completion' => true,
        ]);

        $service = app(WorkspaceIndustryWorkflowService::class);
        $contract = $service->create($workspace, $branch, $owner, [
            'record_type' => 'contract_record',
            'title' => 'پیمان اجرایی نمونه',
            'idempotency_key' => 'industry-workflow.contracting-settings.contract.0001',
            'details' => [
                'contract_reference' => 'CONTRACT-OPS-001',
                'contract_type' => 'پیمان اجرایی',
            ],
        ]);
        $submitted = $service->transition(
            $workspace, $branch, $contract, $owner, 'submitted', 1,
            'industry-workflow.contracting-settings.submitted.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $submitted, $owner, 'approved', 2,
                'industry-workflow.contracting-settings.missing-due-date.0001',
            );
            $this->fail('The configured due date must block contract approval.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.due_date', $exception->errors());
        }

        $withDueDate = $service->updateDetails(
            $workspace, $branch, $submitted, $owner,
            ['due_date' => '2027-03-31'],
            2, 'industry-workflow.contracting-settings.due-date.0001',
        );
        $approved = $service->transition(
            $workspace, $branch, $withDueDate, $owner, 'approved', 3,
            'industry-workflow.contracting-settings.approved.0001',
        );
        $inProgress = $service->transition(
            $workspace, $branch, $approved, $owner, 'in_progress', 4,
            'industry-workflow.contracting-settings.in-progress.0001',
        );
        $valuationPending = $service->transition(
            $workspace, $branch, $inProgress, $owner, 'valuation_pending', 5,
            'industry-workflow.contracting-settings.valuation-pending.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $valuationPending, $owner, 'certified', 6,
                'industry-workflow.contracting-settings.missing-valuation.0001',
            );
            $this->fail('The configured valuation reference must block certification.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.valuation_reference', $exception->errors());
        }

        $withValuation = $service->updateDetails(
            $workspace, $branch, $valuationPending, $owner,
            ['valuation_reference' => 'VALUATION-OPS-001'],
            6, 'industry-workflow.contracting-settings.valuation.0001',
        );
        $certified = $service->transition(
            $workspace, $branch, $withValuation, $owner, 'certified', 7,
            'industry-workflow.contracting-settings.certified.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $certified, $owner, 'completed', 8,
                'industry-workflow.contracting-settings.missing-approval.0001',
            );
            $this->fail('The configured approval reference must block contract completion.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.approval_reference', $exception->errors());
        }

        $withApproval = $service->updateDetails(
            $workspace, $branch, $certified, $owner,
            ['approval_reference' => 'CLIENT-APPROVAL-001'],
            8, 'industry-workflow.contracting-settings.approval.0001',
        );
        $completed = $service->transition(
            $workspace, $branch, $withApproval, $owner, 'completed', 9,
            'industry-workflow.contracting-settings.completed.0001',
        );

        $this->assertSame('completed', $completed->status);
    }

    public function test_insurance_policy_references_are_case_insensitively_unique_on_create_and_edit(): void
    {
        [$owner, , $workspace, $branch] = $this->industryWorkspace('commercial.insurance_agency');
        $service = app(WorkspaceIndustryWorkflowService::class);

        $firstPolicy = $service->create($workspace, $branch, $owner, [
            'record_type' => 'policy_record',
            'title' => 'بیمه‌نامه اول',
            'idempotency_key' => 'industry-workflow.insurance-case-policy.0001',
            'details' => [
                'insurer_name' => 'بیمه‌گر نمونه',
                'policy_type' => 'مسئولیت',
                'policy_reference' => 'POLICY-CASE-001',
                'effective_date' => '2027-01-01',
                'expires_on' => '2027-12-31',
            ],
        ]);

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'policy_record',
                'title' => 'بیمه‌نامه تکراری',
                'idempotency_key' => 'industry-workflow.insurance-case-policy.0002',
                'details' => [
                    'insurer_name' => 'بیمه‌گر نمونه',
                    'policy_type' => 'مسئولیت',
                    'policy_reference' => 'policy-case-001',
                    'effective_date' => '2027-01-01',
                    'expires_on' => '2027-12-31',
                ],
            ]);
            $this->fail('Policy references must be unique regardless of letter case.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.policy_reference', $exception->errors());
        }

        $secondPolicy = $service->create($workspace, $branch, $owner, [
            'record_type' => 'policy_record',
            'title' => 'بیمه‌نامه دوم',
            'idempotency_key' => 'industry-workflow.insurance-case-policy.0003',
            'details' => [
                'insurer_name' => 'بیمه‌گر نمونه',
                'policy_type' => 'مسئولیت',
                'policy_reference' => 'POLICY-CASE-002',
                'effective_date' => '2027-01-01',
                'expires_on' => '2027-12-31',
            ],
        ]);

        try {
            $service->updateDetails(
                $workspace,
                $branch,
                $secondPolicy,
                $owner,
                ['policy_reference' => 'policy-case-001'],
                1,
                'industry-workflow.insurance-case-policy-edit.0001',
            );
            $this->fail('Policy edits must not introduce a case-insensitive duplicate.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.policy_reference', $exception->errors());
        }

        $this->assertSame('POLICY-CASE-001', $firstPolicy->details['policy_reference']);

        $quoted = $service->transition(
            $workspace, $branch, $firstPolicy, $owner, 'quoted', 1,
            'industry-workflow.insurance-case-policy-quoted.0001',
        );
        $awaitingDocuments = $service->transition(
            $workspace, $branch, $quoted, $owner, 'awaiting_documents', 2,
            'industry-workflow.insurance-case-policy-docs.0001',
        );
        $issued = $service->transition(
            $workspace, $branch, $awaitingDocuments, $owner, 'issued', 3,
            'industry-workflow.insurance-case-policy-issued.0001',
        );
        $activePolicy = $service->transition(
            $workspace, $branch, $issued, $owner, 'active', 4,
            'industry-workflow.insurance-case-policy-active.0001',
        );

        $claim = $service->create($workspace, $branch, $owner, [
            'record_type' => 'claim_case',
            'title' => 'پرونده خسارت با مرجع غیرهم‌شکل',
            'idempotency_key' => 'industry-workflow.insurance-case-claim.0001',
            'details' => [
                'claim_reference' => 'CLAIM-CASE-001',
                'policy_reference' => 'policy-case-001',
                'reported_on' => '2027-06-01',
                'claim_category' => 'property',
            ],
        ]);
        $this->assertSame('policy-case-001', $claim->details['policy_reference']);

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'claim_case',
                'title' => 'پرونده خسارت تکراری',
                'idempotency_key' => 'industry-workflow.insurance-case-claim.0002',
                'details' => [
                    'claim_reference' => 'claim-case-001',
                    'policy_reference' => 'POLICY-CASE-001',
                    'reported_on' => '2027-06-01',
                    'claim_category' => 'property',
                ],
            ]);
            $this->fail('Claim references must be unique regardless of letter case.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.claim_reference', $exception->errors());
        }

        $this->assertSame('active', $activePolicy->status);
    }

    public function test_insurance_agency_policy_and_claim_lifecycle_requires_external_evidence(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.insurance_agency');
        $service = app(WorkspaceIndustryWorkflowService::class);
        $policy = $service->create($workspace, $branch, $owner, [
            'record_type' => 'policy_record',
            'title' => 'پرونده اداری بیمه‌نامه',
            'idempotency_key' => 'industry-workflow.insurance-settings.policy.0001',
            'details' => [
                'insurer_name' => 'شرکت بیمه نمونه',
                'policy_type' => 'بیمه‌نامه نمونه',
                'effective_date' => '2027-01-01',
                'expires_on' => '2027-12-31',
            ],
        ]);
        $quoted = $service->transition(
            $workspace, $branch, $policy, $owner, 'quoted', 1,
            'industry-workflow.insurance-settings.policy-quoted.0001',
        );
        $awaitingDocuments = $service->transition(
            $workspace, $branch, $quoted, $owner, 'awaiting_documents', 2,
            'industry-workflow.insurance-settings.awaiting-documents.0001',
        );
        try {
            $service->transition(
                $workspace, $branch, $awaitingDocuments, $owner, 'issued', 3,
                'industry-workflow.insurance-settings.missing-policy-reference.0001',
            );
            $this->fail('The external policy reference must block issuance.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.policy_reference', $exception->errors());
        }

        $withPolicyReference = $service->updateDetails(
            $workspace, $branch, $awaitingDocuments, $owner,
            ['policy_reference' => 'INSURER-POLICY-001'],
            3, 'industry-workflow.insurance-settings.policy-reference.0001',
        );
        $issued = $service->transition(
            $workspace, $branch, $withPolicyReference, $owner, 'issued', 4,
            'industry-workflow.insurance-settings.issued.0001',
        );
        $activePolicy = $service->transition(
            $workspace, $branch, $issued, $owner, 'active', 5,
            'industry-workflow.insurance-settings.active.0001',
        );

        $claim = $service->create($workspace, $branch, $owner, [
            'record_type' => 'claim_case',
            'title' => 'پرونده اداری خسارت',
            'idempotency_key' => 'industry-workflow.insurance-settings.claim.0001',
            'details' => [
                'claim_reference' => 'CLAIM-ADMIN-001',
                'policy_reference' => 'INSURER-POLICY-001',
                'reported_on' => '2027-06-15',
                'claim_category' => 'property',
            ],
        ]);
        $documentsPending = $service->transition(
            $workspace, $branch, $claim, $owner, 'documents_pending', 1,
            'industry-workflow.insurance-settings.claim-documents-pending.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $documentsPending, $owner, 'submitted_to_insurer', 2,
                'industry-workflow.insurance-settings.missing-claim-documents.0001',
            );
            $this->fail('The configured documentation reference must block insurer submission.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.documentation_reference', $exception->errors());
        }

        $withDocuments = $service->updateDetails(
            $workspace, $branch, $documentsPending, $owner,
            ['documentation_reference' => 'CLAIM-DOCUMENTS-001'],
            2, 'industry-workflow.insurance-settings.claim-documents.0001',
        );
        $this->assertSame(
            'CLAIM-DOCUMENTS-001',
            $withDocuments->fresh()->details['documentation_reference'] ?? null,
            'Claim documentation evidence must persist before insurer submission.',
        );
        $submitted = $service->transition(
            $workspace, $branch, $withDocuments, $owner, 'submitted_to_insurer', 3,
            'industry-workflow.insurance-settings.submitted.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $submitted, $owner, 'under_review', 4,
                'industry-workflow.insurance-settings.missing-insurer-case.0001',
            );
            $this->fail('An insurer case reference must be recorded before review.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.insurer_case_reference', $exception->errors());
        }

        $withInsurerCase = $service->updateDetails(
            $workspace, $branch, $submitted, $owner,
            ['insurer_case_reference' => 'INSURER-CASE-001'],
            4, 'industry-workflow.insurance-settings.insurer-case.0001',
        );
        $this->assertSame(
            'INSURER-CASE-001',
            $withInsurerCase->fresh()->details['insurer_case_reference'] ?? null,
            'The insurer case reference must persist before review.',
        );
        $underReview = $service->transition(
            $workspace, $branch, $withInsurerCase, $owner, 'under_review', 5,
            'industry-workflow.insurance-settings.under-review.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $underReview, $owner, 'decision_recorded', 6,
                'industry-workflow.insurance-settings.missing-insurer-decision.0001',
            );
            $this->fail('A claim decision cannot be recorded without the insurer decision reference.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.insurer_decision_reference', $exception->errors());
        }

        $withDecision = $service->updateDetails(
            $workspace, $branch, $underReview, $owner,
            ['insurer_decision_reference' => 'INSURER-DECISION-001'],
            6, 'industry-workflow.insurance-settings.insurer-decision.0001',
        );
        $this->assertSame(
            'INSURER-DECISION-001',
            $withDecision->fresh()->details['insurer_decision_reference'] ?? null,
            'The insurer decision reference must persist before the decision transition.',
        );
        try {
            $decisionRecorded = $service->transition(
                $workspace, $branch, $withDecision, $owner, 'decision_recorded', 7,
                'industry-workflow.insurance-settings.decision-recorded.0001',
            );
        } catch (ValidationException $exception) {
            $this->fail(
                'Insurance decision transition rejected persisted evidence. Missing keys: '
                .implode(', ', array_keys($exception->errors())),
            );
        }

        $this->assertSame('decision_recorded', $decisionRecorded->status);
        $this->assertSame('active', $activePolicy->status);
    }

    public function test_insurance_policy_settings_require_quote_commission_and_optional_installment_references(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.insurance_agency');
        app(InstallWorkspaceIndustryPack::class)->configureSettings($workspace, $owner, [
            'default_period' => 'month',
            'compare_previous_period' => false,
            'require_quote_reference_before_issuance' => true,
            'require_commission_policy_reference_before_issuance' => true,
            'require_installment_plan_reference_before_activation' => true,
        ]);

        $service = app(WorkspaceIndustryWorkflowService::class);
        $policy = $service->create($workspace, $branch, $owner, [
            'record_type' => 'policy_record',
            'title' => 'پرونده اداری بیمه‌نامه',
            'idempotency_key' => 'industry-workflow.insurance-settings.policy.0001',
            'details' => [
                'insurer_name' => 'بیمه‌گر نمونه',
                'policy_type' => 'مسئولیت',
                'policy_reference' => 'POLICY-SETTINGS-001',
                'effective_date' => '2027-02-01',
                'expires_on' => '2028-01-31',
            ],
        ]);
        $quoted = $service->transition(
            $workspace, $branch, $policy, $owner, 'quoted', 1,
            'industry-workflow.insurance-settings.quoted.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $quoted, $owner, 'issued', 2,
                'industry-workflow.insurance-settings.missing-quote.0001',
            );
            $this->fail('The configured insurer quote reference must block issuance.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.insurer_quote_reference', $exception->errors());
        }

        $withQuote = $service->updateDetails(
            $workspace, $branch, $quoted, $owner,
            ['insurer_quote_reference' => 'INSURER-QUOTE-001'],
            2, 'industry-workflow.insurance-settings.quote.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $withQuote, $owner, 'issued', 3,
                'industry-workflow.insurance-settings.missing-commission.0001',
            );
            $this->fail('The configured commission-policy reference must block issuance.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.commission_policy_reference', $exception->errors());
        }

        $withCommissionPolicy = $service->updateDetails(
            $workspace, $branch, $withQuote, $owner,
            ['commission_policy_reference' => 'COMMISSION-POLICY-001'],
            3, 'industry-workflow.insurance-settings.commission.0001',
        );
        $issued = $service->transition(
            $workspace, $branch, $withCommissionPolicy, $owner, 'issued', 4,
            'industry-workflow.insurance-settings.issued.0001',
        );

        try {
            $service->transition(
                $workspace, $branch, $issued, $owner, 'active', 5,
                'industry-workflow.insurance-settings.missing-installment.0001',
            );
            $this->fail('The configured installment-plan reference must block activation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.installment_plan_reference', $exception->errors());
        }

        $withInstallmentPlan = $service->updateDetails(
            $workspace, $branch, $issued, $owner,
            ['installment_plan_reference' => 'INSTALLMENT-PLAN-001'],
            5, 'industry-workflow.insurance-settings.installment.0001',
        );
        $active = $service->transition(
            $workspace, $branch, $withInstallmentPlan, $owner, 'active', 6,
            'industry-workflow.insurance-settings.active.0001',
        );

        $this->assertSame('active', $active->status);
        $this->assertSame(7, (int) $active->revision);
    }

    public function test_industry_workflow_report_summarizes_exact_quantities_by_record_type_and_unit(): void
    {
        [$owner, , $workspace, $branch] = $this->industryWorkspace('commercial.auto_service');
        $service = app(WorkspaceIndustryWorkflowService::class);

        $first = $this->autoServiceCaseData('industry-workflow.report.quantity.0001');
        $first['quantity'] = '2.5000';
        $first['unit'] = 'ساعت';
        $first['amount'] = '900000.0000';
        $first['currency'] = 'EUR';
        $service->create($workspace, $branch, $owner, $first);

        $second = $this->autoServiceCaseData('industry-workflow.report.quantity.0002');
        $second['quantity'] = '1.2500';
        $second['unit'] = 'ساعت';
        $second['amount'] = '1200000.0000';
        $second['currency'] = 'EUR';
        $service->create($workspace, $branch, $owner, $second);

        $third = $this->autoServiceCaseData('industry-workflow.report.quantity.0003');
        $third['quantity'] = '4.0000';
        $third['unit'] = 'قطعه';
        $third['amount'] = '350000.0000';
        $third['currency'] = 'EUR';
        $service->create($workspace, $branch, $owner, $third);

        $report = $service->reportData($workspace, $branch, $owner);
        $totals = collect($report['summary']['quantityTotals']);

        $hours = $totals->firstWhere('unit', 'ساعت');
        $pieces = $totals->firstWhere('unit', 'قطعه');

        $this->assertCount(2, $totals);
        $this->assertSame('3.7500', $hours['totalQuantity']);
        $this->assertSame(2, $hours['records']);
        $this->assertSame('4.0000', $pieces['totalQuantity']);
        $this->assertSame(1, $pieces['records']);
        $this->assertArrayNotHasKey('amount', $report['summary']);
        $this->assertArrayNotHasKey('currency', $report['summary']);
    }

    public function test_industry_workflow_csv_exports_domain_allowlisted_details_without_personal_or_free_text_fields(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.auto_service');
        $data = $this->autoServiceCaseData('industry-workflow.report.safe-fields.0001');
        $data['details']['estimate_reference'] = 'ESTIMATE-REPORT-001';
        $data['details']['customer_approval_reference'] = 'APPROVAL-REPORT-001';

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.industry-workflows.items.store', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]), $data)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $response = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-workflows.reports.export', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]));

        $response->assertOk();
        $this->assertPrivateNoStoreHeaders($response);
        $csv = $response->streamedContent();

        $this->assertStringContainsString('خودروی نمونه', $csv);
        $this->assertStringContainsString('45000', $csv);
        $this->assertStringNotContainsString('سرویس دوره‌ای خودرو', $csv);
        $this->assertStringContainsString('ESTIMATE-REPORT-001', $csv);
        $this->assertStringContainsString('APPROVAL-REPORT-001', $csv);
        $this->assertStringNotContainsString('HH-AB-1234', $csv);
        $this->assertStringNotContainsString('+491234567', $csv);
        $this->assertStringNotContainsString('بررسی عمومی و سرویس دوره‌ای', $csv);
        $this->assertStringNotContainsString('مشتری آزمون', $csv);

        $medicalFields = IndustryWorkflowCatalog::reportExportFields('medical_practice', 'appointment');
        $this->assertArrayHasKey('appointment_type', $medicalFields);
        $this->assertArrayNotHasKey('patient_reference', $medicalFields);
        $this->assertArrayNotHasKey('practitioner', $medicalFields);

        foreach ([
            ['sports_facility', 'membership'],
            ['sports_facility', 'facility_booking'],
            ['medical_practice', 'appointment'],
            ['bakery_grains', 'production_batch'],
            ['distribution', 'delivery_run'],
            ['distribution', 'delivery_stop'],
            ['recycling', 'material_lot'],
            ['insurance_agency', 'policy_record'],
            ['insurance_agency', 'claim_case'],
            ['property_agency', 'property_listing'],
            ['wood_mdf', 'production_job'],
            ['stone_processing', 'stone_job'],
            ['currency_exchange', 'exchange_service_case'],
            ['auto_service', 'part_request'],
            ['beauty_clinic', 'appointment'],
            ['beauty_clinic', 'service_package'],
            ['print_service', 'print_job'],
            ['hvac_service', 'service_order'],
            ['catering_service', 'catering_order'],
            ['general_manufacturing', 'production_job'],
            ['car_wash', 'service_order'],
            ['car_wash', 'wash_membership'],
            ['after_sales', 'support_case'],
            ['contracting_projects', 'contract_record'],
            ['food_retail', 'food_lot'],
            ['food_retail', 'food_batch'],
            ['general_service', 'service_case'],
            ['hair_salon', 'appointment'],
            ['hair_salon', 'service_package'],
            ['retail_trade', 'item_specification'],
            ['retail_trade', 'auto_part'],
            ['retail_trade', 'valuable_item'],
            ['retail_trade', 'expiry_lot'],
            ['retail_trade', 'measured_goods'],
            ['retail_trade', 'special_order'],
            ['retail_trade', 'assembly_job'],
        ] as [$domain, $recordType]) {
            $this->assertNotEmpty(
                IndustryWorkflowCatalog::reportExportFields($domain, $recordType),
                'Expected a valid reviewed report field list for '.$domain.'/'.$recordType,
            );
        }
    }

    public function test_industry_workflow_csv_omits_free_form_titles_and_does_not_export_formula_payloads(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.auto_service');
        $data = $this->autoServiceCaseData('industry-workflow.report.formula-safe.0001');
        $data['title'] = '=2+2';
        $data['details']['estimate_reference'] = '+SUM(1,2)';
        $data['details']['customer_approval_reference'] = '@external-command';

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.industry-workflows.items.store', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]), $data)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $response = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-workflows.reports.export', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]));

        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $csv = $response->streamedContent();

        $this->assertStringNotContainsString('=2+2', $csv);
        // These values appear after trusted field labels inside the combined details
        // cell, so they are not formula-leading CSV cells and need no apostrophe prefix.
        $this->assertStringContainsString('مرجع برآورد خدمات: +SUM(1,2)', $csv);
        $this->assertStringContainsString('مرجع تأیید مشتری: @external-command', $csv);
    }

    public function test_distribution_report_reconciles_branch_manifest_and_linked_stops_without_order_or_customer_details(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.distribution');
        $firstOrderId = $this->createDistributionSalesOrder(
            $tenant,
            $workspace,
            $branch,
            $owner,
            'ORDER-REPORT-PRIVATE-001',
        );
        $secondOrderId = $this->createDistributionSalesOrder(
            $tenant,
            $workspace,
            $branch,
            $owner,
            'ORDER-REPORT-PRIVATE-002',
        );

        $service = app(WorkspaceIndustryWorkflowService::class);
        $run = $service->create($workspace, $branch, $owner, [
            'record_type' => 'delivery_run',
            'title' => 'سری گزارش مانیفست',
            'idempotency_key' => 'industry-workflow.distribution-report.run.0001',
            'details' => [
                'route_name' => 'مسیر گزارش مرکزی',
                'driver_name' => 'راننده خصوصی آزمون',
                'dispatch_date' => '2027-01-15',
                'stop_count' => 2,
                'order_references' => "ORDER-REPORT-PRIVATE-001;\nORDER-REPORT-PRIVATE-002",
            ],
        ]);

        foreach ([
            [1, 'ORDER-REPORT-PRIVATE-001', 'PRIVATE-REPORT-CUSTOMER-001', 'industry-workflow.distribution-report.stop.0001'],
            [2, 'ORDER-REPORT-PRIVATE-002', 'PRIVATE-REPORT-CUSTOMER-002', 'industry-workflow.distribution-report.stop.0002'],
        ] as [$sequence, $orderReference, $customerReference, $idempotencyKey]) {
            $stop = $service->create($workspace, $branch, $owner, [
                'record_type' => 'delivery_stop',
                'title' => 'توقف گزارش '.$sequence,
                'idempotency_key' => $idempotencyKey,
                'details' => [
                    'run_reference' => $run->reference,
                    'stop_sequence' => $sequence,
                    'customer_reference' => $customerReference,
                    'order_reference' => $orderReference,
                ],
            ]);

            $expectedOrderId = $sequence === 1 ? $firstOrderId : $secondOrderId;
            $this->assertSame($expectedOrderId, (int) $stop->linked_sales_order_id);
        }

        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه خارج از گزارش',
            'code' => 'DISTREPORTBR02',
        ]);
        $this->createDistributionSalesOrder(
            $tenant,
            $workspace,
            $otherBranch,
            $owner,
            'ORDER-REPORT-OTHER-BRANCH',
        );
        $otherRun = $service->create($workspace, $otherBranch, $owner, [
            'record_type' => 'delivery_run',
            'title' => 'سری شعبه دیگر',
            'idempotency_key' => 'industry-workflow.distribution-report.other-run.0001',
            'details' => [
                'route_name' => 'مسیر شعبه دیگر',
                'driver_name' => 'راننده دیگر',
                'dispatch_date' => '2027-01-15',
                'stop_count' => 1,
                'order_references' => 'ORDER-REPORT-OTHER-BRANCH',
            ],
        ]);
        $service->create($workspace, $otherBranch, $owner, [
            'record_type' => 'delivery_stop',
            'title' => 'توقف خارج از گزارش',
            'idempotency_key' => 'industry-workflow.distribution-report.other-stop.0001',
            'details' => [
                'run_reference' => $otherRun->reference,
                'stop_sequence' => 1,
                'customer_reference' => 'PRIVATE-OTHER-BRANCH-CUSTOMER',
                'order_reference' => 'ORDER-REPORT-OTHER-BRANCH',
            ],
        ]);

        $report = $service->reportData($workspace, $branch, $owner);
        $fulfilment = $report['distributionFulfilment'];

        $this->assertSame(1, $fulfilment['totalRuns']);
        $this->assertSame(2, $fulfilment['totalStops']);
        $this->assertSame(2, $fulfilment['linkedStopCount']);
        $this->assertSame(0, $fulfilment['unlinkedStopCount']);
        $this->assertSame(2, $fulfilment['stopCounts']['pending']);
        $this->assertCount(1, $fulfilment['recentRuns']);

        $recentRun = $fulfilment['recentRuns'][0];
        $this->assertSame($run->reference, $recentRun['reference']);
        $this->assertSame('مسیر گزارش مرکزی', $recentRun['routeName']);
        $this->assertSame(2, $recentRun['expectedStopCount']);
        $this->assertSame(2, $recentRun['registeredStopCount']);
        $this->assertSame(2, $recentRun['linkedOrderCount']);
        $this->assertSame(0, $recentRun['unlinkedStopCount']);
        $this->assertTrue($recentRun['stopSetComplete']);
        $this->assertTrue($recentRun['manifestConfigured']);
        $this->assertTrue($recentRun['manifestValid']);
        $this->assertTrue($recentRun['manifestComplete']);
        $this->assertSame(0, $recentRun['missingManifestOrders']);

        $serialized = json_encode($fulfilment, JSON_THROW_ON_ERROR);
        foreach ([
            'ORDER-REPORT-PRIVATE-001',
            'ORDER-REPORT-PRIVATE-002',
            'PRIVATE-REPORT-CUSTOMER-001',
            'PRIVATE-REPORT-CUSTOMER-002',
            'راننده خصوصی آزمون',
            '9876.0000',
        ] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $serialized);
        }

        $this->assertArrayNotHasKey('orderNumbers', $recentRun);
        $this->assertArrayNotHasKey('customerReferences', $recentRun);
        $this->assertArrayNotHasKey('financialAmounts', $recentRun);

        $exportResponse = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-workflows.distribution-fulfilment.export', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]));

        $exportResponse->assertOk();
        $this->assertPrivateNoStoreHeaders($exportResponse);
        $csv = $exportResponse->streamedContent();
        $this->assertStringContainsString($run->reference, $csv);
        $this->assertStringContainsString('مسیر گزارش مرکزی', $csv);
        $this->assertStringContainsString('کامل', $csv);
        foreach ([
            'ORDER-REPORT-PRIVATE-001',
            'ORDER-REPORT-PRIVATE-002',
            'PRIVATE-REPORT-CUSTOMER-001',
            'PRIVATE-REPORT-CUSTOMER-002',
            'راننده خصوصی آزمون',
            '9876.0000',
        ] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $csv);
        }
    }

    private function createDistributionSalesOrder(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        User $owner,
        string $number,
        string $status = 'posted',
    ): int {
        $warehouseId = (int) DB::table('operations_warehouses')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'code' => 'DIST-'.strtoupper(substr(hash('sha256', $number), 0, 16)),
            'name' => 'انبار سفارش '.$number,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int) DB::table('operations_sales_orders')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'party_id' => null,
            'warehouse_id' => $warehouseId,
            'number' => $number,
            'status' => $status,
            'total_amount' => '0.0000',
            'currency' => 'EUR',
            'created_by' => $owner->getKey(),
            'posted_at' => $status === 'posted' ? now() : null,
            'ledger_entry_id' => null,
            'idempotency_key' => 'industry-distribution-sale:'.hash('sha256', $number),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_recycling_material_lot_links_to_active_operations_supplier_and_redacts_it_without_operations_view(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('industrial.recycling');

        $productId = (int) DB::table('operations_products')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'category_id' => null,
            'sku' => 'RECYCLING-STORE-SKU-001',
            'name' => 'کاغذ فشرده بازیافتی',
            'type' => 'product',
            'unit' => 'kg',
            'unit_id' => null,
            'track_inventory' => true,
            'tracking_mode' => 'lot',
            'requires_expiry_date' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('operations_products')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'category_id' => null,
            'sku' => 'RECYCLING-NONLOT-SKU-001',
            'name' => 'محصول بدون رهگیری بچ',
            'type' => 'product',
            'unit' => 'kg',
            'unit_id' => null,
            'track_inventory' => false,
            'tracking_mode' => 'none',
            'requires_expiry_date' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دیگر بازیافت',
            'code' => 'RECYCLINGSTOCK02',
        ]);
        $mainWarehouseId = (int) DB::table('operations_warehouses')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'code' => 'RECYCLING-MAIN-WH',
            'name' => 'انبار اصلی بازیافت',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherWarehouseId = (int) DB::table('operations_warehouses')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $otherBranch->getKey(),
            'code' => 'RECYCLING-OTHER-WH',
            'name' => 'انبار شعبه دیگر بازیافت',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('operations_stock_balances')->insert([
            [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'warehouse_id' => $mainWarehouseId,
                'product_id' => $productId,
                'quantity' => '12.5000',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'warehouse_id' => $otherWarehouseId,
                'product_id' => $productId,
                'quantity' => '90.0000',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        if (Schema::hasColumn('operations_inventory_traceability_units', 'kind')) {
            $recyclingUnitId = $this->createIndustryTraceabilityIdentity(
                (int) $tenant->getKey(), (int) $workspace->getKey(), $productId,
                $mainWarehouseId,
                'lot', 'RECYCLING-LOT-2026-001', null, $owner,
            );
            $this->recordIndustryTraceabilityMovement(
                (int) $tenant->getKey(), (int) $workspace->getKey(), $mainWarehouseId, $productId,
                $recyclingUnitId, '12.5000', 'recycling-main-lot-receipt', $owner,
            );
            $this->recordIndustryTraceabilityMovement(
                (int) $tenant->getKey(), (int) $workspace->getKey(), $otherWarehouseId, $productId,
                $recyclingUnitId, '90.0000', 'recycling-other-branch-lot-receipt', $owner,
            );
        } else {
            DB::table('operations_inventory_traceability_units')->insert([
                [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'product_id' => $productId,
                    'warehouse_id' => $mainWarehouseId,
                    'tracking_mode' => 'lot',
                    'lot_number' => 'RECYCLING-LOT-2026-001',
                    'serial_number' => null,
                    'expires_on' => null,
                    'received_quantity' => '5.0000',
                    'remaining_quantity' => '5.0000',
                    'origin_unit_id' => null,
                    'source_type' => 'industry-test',
                    'source_id' => null,
                    'source_item_id' => null,
                    'created_by' => $owner->getKey(),
                    'received_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'product_id' => $productId,
                    'warehouse_id' => $mainWarehouseId,
                    'tracking_mode' => 'lot',
                    'lot_number' => 'RECYCLING-LOT-2026-001',
                    'serial_number' => null,
                    'expires_on' => null,
                    'received_quantity' => '7.5000',
                    'remaining_quantity' => '7.5000',
                    'origin_unit_id' => null,
                    'source_type' => 'industry-test',
                    'source_id' => null,
                    'source_item_id' => null,
                    'created_by' => $owner->getKey(),
                    'received_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'product_id' => $productId,
                    'warehouse_id' => $otherWarehouseId,
                    'tracking_mode' => 'lot',
                    'lot_number' => 'RECYCLING-LOT-2026-001',
                    'serial_number' => null,
                    'expires_on' => null,
                    'received_quantity' => '90.0000',
                    'remaining_quantity' => '90.0000',
                    'origin_unit_id' => null,
                    'source_type' => 'industry-test',
                    'source_id' => null,
                    'source_item_id' => null,
                    'created_by' => $owner->getKey(),
                    'received_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);

        }

        $supplierId = (int) DB::table('operations_parties')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'RECYCLING-SUPPLIER-001',
            'name' => 'تأمین‌کننده مواد قابل‌بازیافت',
            'type' => 'supplier',
            'phone' => null,
            'email' => null,
            'status' => 'active',
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('operations_parties')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'RECYCLING-CUSTOMER-001',
            'name' => 'طرف تجاری غیرتأمین‌کننده',
            'type' => 'customer',
            'phone' => null,
            'email' => null,
            'status' => 'active',
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(WorkspaceIndustryWorkflowService::class);
        $lot = $service->create($workspace, $branch, $owner, [
            'record_type' => 'material_lot',
            'title' => 'محموله کاغذ بازیافتی',
            'idempotency_key' => 'industry-workflow.recycling-supplier-link.0001',
            'details' => [
                'material_group' => 'paper',
                'source_reference' => 'RECYCLING-SOURCE-001',
                'net_weight' => 125.5,
                'weight_unit' => 'kg',
                'store_sku' => 'RECYCLING-STORE-SKU-001',
                'store_lot_number' => 'recycling-lot-2026-001',
                'supplier_reference' => 'EXTERNAL-SUPPLIER-REF-001',
                'supplier_code' => 'recycling-supplier-001',
            ],
        ]);

        $this->assertSame($supplierId, (int) $lot->linked_supplier_party_id);
        $this->assertDatabaseHas('industry_workflow_items', [
            'id' => $lot->getKey(),
            'linked_supplier_party_id' => $supplierId,
        ]);

        $ownerDefinition = $service->definition($workspace, $branch, $owner);
        $this->assertArrayHasKey('supplier_code', $ownerDefinition['record_types']['material_lot']['fields']);
        $this->assertArrayHasKey('store_sku', $ownerDefinition['record_types']['material_lot']['fields']);
        $this->assertArrayHasKey('store_lot_number', $ownerDefinition['record_types']['material_lot']['fields']);

        $ownerPage = $service->pageData($workspace, $branch, $owner);
        $ownerRow = collect($ownerPage['items'])->firstWhere('id', (int) $lot->getKey());
        $this->assertSame([
            'id' => $supplierId,
            'code' => 'RECYCLING-SUPPLIER-001',
            'name' => 'تأمین‌کننده مواد قابل‌بازیافت',
            'status' => 'active',
        ], $ownerRow['linkedSupplier']);

        $this->assertSame([
            'id' => $productId,
            'sku' => 'RECYCLING-STORE-SKU-001',
            'name' => 'کاغذ فشرده بازیافتی',
            'status' => 'active',
            'unit' => 'kg',
            'trackingMode' => 'lot',
            'branchOnHand' => '12.5000',
        ], $ownerRow['linkedProduct']);
        $this->assertSame('RECYCLING-LOT-2026-001', $ownerRow['linkedInventoryLot']['lotNumber']);
        $this->assertTrue($ownerRow['linkedInventoryLot']['matched']);
        $this->assertSame(Schema::hasColumn('operations_inventory_traceability_units', 'kind') ? 1 : 2, $ownerRow['linkedInventoryLot']['traceUnitCount']);
        $this->assertSame('12.5000', $ownerRow['linkedInventoryLot']['physicalRemaining']);
        $this->assertNull($ownerRow['linkedInventoryLot']['earliestExpiry']);

        $recyclingReport = $service->reportData($workspace, $branch, $owner);
        $this->assertSame(1, $recyclingReport['recyclingAnalytics']['totalLots']);
        $this->assertSame(0, $recyclingReport['recyclingAnalytics']['sourceReferenceMissing']);
        $this->assertSame(0, $recyclingReport['recyclingAnalytics']['weighTicketReferenceMissing']);
        $this->assertSame('paper', $recyclingReport['recyclingAnalytics']['weightTotals'][0]['materialGroup']);
        $this->assertSame('kg', $recyclingReport['recyclingAnalytics']['weightTotals'][0]['unit']);
        $this->assertSame('125.5000', $recyclingReport['recyclingAnalytics']['weightTotals'][0]['totalWeight']);

        $recyclingCsvResponse = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.industry-workflows.recycling-evidence.export', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]));
        $recyclingCsvResponse->assertOk();
        $this->assertPrivateNoStoreHeaders($recyclingCsvResponse);
        $recyclingCsv = $recyclingCsvResponse->streamedContent();
        $this->assertStringContainsString('کاغذ', $recyclingCsv);
        $this->assertStringContainsString('125.5000', $recyclingCsv);
        foreach ([
            'RECYCLING-SUPPLIER-001',
            'تأمین‌کننده مواد قابل‌بازیافت',
            'EXTERNAL-SUPPLIER-REF-001',
            'RECYCLING-STORE-SKU-001',
            'recycling-lot-2026-001',
        ] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $recyclingCsv);
        }
        app(CurrentTenant::class)->set($tenant);

        $export = $service->reportExportData($workspace, $branch, $owner);
        $selectedColumns = $export['query']->getQuery()->columns ?? [];
        $this->assertNotContains('details->supplier_code as detail_supplier_code', $selectedColumns);
        $this->assertNotContains('details->store_sku as detail_store_sku', $selectedColumns);
        $this->assertNotContains('details->store_lot_number as detail_store_lot_number', $selectedColumns);

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'material_lot',
                'title' => 'محموله با واحد ناسازگار',
                'idempotency_key' => 'industry-workflow.recycling-store-unit-mismatch.0001',
                'details' => [
                    'material_group' => 'paper',
                    'net_weight' => 3,
                    'weight_unit' => 'ton',
                    'store_sku' => 'RECYCLING-STORE-SKU-001',
                ],
            ]);
            $this->fail('A linked Store product requires an exact material weight/base unit match.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.weight_unit', $exception->errors());
        }

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'material_lot',
                'title' => 'محموله با SKU نامعتبر',
                'idempotency_key' => 'industry-workflow.recycling-store-unknown-sku.0001',
                'details' => [
                    'material_group' => 'paper',
                    'net_weight' => 3,
                    'weight_unit' => 'kg',
                    'store_sku' => 'MISSING-RECYCLING-SKU',
                ],
            ]);
            $this->fail('A recycling lot cannot link to an unknown Store SKU.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.store_sku', $exception->errors());
        }

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'material_lot',
                'title' => 'محموله با مرجع بچ بدون SKU',
                'idempotency_key' => 'industry-workflow.recycling-lot-without-sku.0001',
                'details' => [
                    'material_group' => 'paper',
                    'net_weight' => 3,
                    'weight_unit' => 'kg',
                    'store_lot_number' => 'RECYCLING-LOT-ORPHAN',
                ],
            ]);
            $this->fail('A Store lot reference requires a canonical Store product link.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.store_lot_number', $exception->errors());
        }

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'material_lot',
                'title' => 'محموله با محصول بدون رهگیری بچ',
                'idempotency_key' => 'industry-workflow.recycling-nonlot-product.0001',
                'details' => [
                    'material_group' => 'paper',
                    'net_weight' => 3,
                    'weight_unit' => 'kg',
                    'store_sku' => 'RECYCLING-NONLOT-SKU-001',
                    'store_lot_number' => 'RECYCLING-LOT-NONLOT-001',
                ],
            ]);
            $this->fail('A Store lot reference cannot be attached to a non-lot-tracked product.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.store_lot_number', $exception->errors());
        }

        try {
            $service->updateDetails(
                $workspace,
                $branch,
                $lot,
                $owner,
                ['store_sku' => ''],
                1,
                'industry-workflow.recycling-clear-store-sku-with-lot.0001',
            );
            $this->fail('A Store product cannot be detached while its lot reference remains.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.store_lot_number', $exception->errors());
            $this->assertDatabaseHas('industry_workflow_items', [
                'id' => $lot->getKey(),
                'linked_product_id' => $productId,
                'revision' => 1,
            ]);
        }

        DB::table('operations_parties')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $supplierId)
            ->update(['status' => 'inactive']);

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'material_lot',
                'title' => 'محموله با تأمین‌کننده غیرفعال',
                'idempotency_key' => 'industry-workflow.recycling-inactive-supplier.0001',
                'details' => [
                    'material_group' => 'paper',
                    'net_weight' => 5,
                    'weight_unit' => 'kg',
                    'supplier_code' => 'RECYCLING-SUPPLIER-001',
                ],
            ]);
            $this->fail('A new recycling lot cannot link to an inactive Operations supplier.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.supplier_code', $exception->errors());
        }

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'material_lot',
                'title' => 'محموله با طرف تجاری نامعتبر',
                'idempotency_key' => 'industry-workflow.recycling-customer-as-supplier.0001',
                'details' => [
                    'material_group' => 'paper',
                    'net_weight' => 5,
                    'weight_unit' => 'kg',
                    'supplier_code' => 'RECYCLING-CUSTOMER-001',
                ],
            ]);
            $this->fail('A customer-only Operations party cannot be linked as a recycling supplier.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.supplier_code', $exception->errors());
        }

        $roleKey = 'recycling.workflow.without.operations.view';
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $roleKey,
            'name' => 'مدیر گردش‌کار بازیافت بدون مشاهده عملیات',
            'permissions' => json_encode([
                'workspace.view',
                'branches.view',
                'industry_workflows.view',
                'industry_workflows.manage',
            ], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['role' => $roleKey, 'updated_at' => now()]);
        $this->grantBranchScopedIndustryWorkflowAccess($tenant, $workspace, $branch, $owner);

        $restrictedDefinition = $service->definition($workspace, $branch, $owner);
        $this->assertArrayNotHasKey('supplier_code', $restrictedDefinition['record_types']['material_lot']['fields']);
        $this->assertArrayNotHasKey('store_sku', $restrictedDefinition['record_types']['material_lot']['fields']);
        $this->assertArrayNotHasKey('store_lot_number', $restrictedDefinition['record_types']['material_lot']['fields']);

        $restrictedPage = $service->pageData($workspace, $branch, $owner);
        $restrictedFormType = collect($restrictedPage['definition']['recordTypes'])->firstWhere('key', 'material_lot');
        $this->assertFalse(collect($restrictedFormType['fields'])->contains(
            static fn (array $field): bool => in_array($field['key'], ['supplier_code', 'store_sku', 'store_lot_number'], true),
        ));

        $restrictedRow = collect($restrictedPage['items'])->firstWhere('id', (int) $lot->getKey());
        $this->assertNotNull($restrictedRow);
        $this->assertNull($restrictedRow['linkedSupplier']);
        $this->assertNull($restrictedRow['linkedProduct']);
        $this->assertNull($restrictedRow['linkedInventoryLot']);
        $this->assertArrayNotHasKey('supplier_code', $restrictedRow['editableDetails']);
        $this->assertArrayNotHasKey('store_sku', $restrictedRow['editableDetails']);
        $this->assertArrayNotHasKey('store_lot_number', $restrictedRow['editableDetails']);
        $this->assertFalse(collect($restrictedRow['details'])->contains(
            static fn (array $detail): bool => in_array($detail['key'], ['supplier_code', 'store_sku', 'store_lot_number'], true),
        ));

        $updated = $service->updateDetails(
            $workspace,
            $branch,
            $lot,
            $owner,
            ['supplier_reference' => 'EXTERNAL-SUPPLIER-REF-UPDATED'],
            1,
            'industry-workflow.recycling-preserve-hidden-supplier.0001',
        );
        $this->assertSame(2, (int) $updated->revision);
        $this->assertSame($supplierId, (int) $updated->linked_supplier_party_id);
        $this->assertSame('recycling-lot-2026-001', $updated->details['store_lot_number']);

        try {
            $service->updateDetails(
                $workspace,
                $branch,
                $lot,
                $owner,
                ['supplier_code' => ''],
                2,
                'industry-workflow.recycling-unlink-without-operations-view.0001',
            );
            $this->fail('Clearing a canonical Operations supplier link requires operations.view.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('industry_workflow_items', [
                'id' => $lot->getKey(),
                'linked_supplier_party_id' => $supplierId,
                'revision' => 2,
            ]);
        }

        try {
            $service->updateDetails(
                $workspace,
                $branch,
                $lot,
                $owner,
                ['store_lot_number' => 'RECYCLING-LOT-OVERRIDE'],
                2,
                'industry-workflow.recycling-change-lot-without-operations-view.0001',
            );
            $this->fail('Changing a canonical Store lot reference requires operations.view.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('industry_workflow_items', [
                'id' => $lot->getKey(),
                'linked_product_id' => $productId,
                'linked_supplier_party_id' => $supplierId,
                'revision' => 2,
            ]);
        }

        try {
            $service->updateDetails(
                $workspace,
                $branch,
                $lot,
                $owner,
                ['store_sku' => ''],
                2,
                'industry-workflow.recycling-unlink-store-without-operations-view.0001',
            );
            $this->fail('Clearing a canonical Store product link requires operations.view.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('industry_workflow_items', [
                'id' => $lot->getKey(),
                'linked_product_id' => $productId,
                'linked_supplier_party_id' => $supplierId,
                'revision' => 2,
            ]);
        }
    }

    private function assertPrivateNoStoreHeaders(TestResponse $response): void
    {
        $directives = array_map(
            'trim',
            explode(',', strtolower((string) $response->headers->get('Cache-Control'))),
        );

        $this->assertContains('private', $directives);
        $this->assertContains('no-store', $directives);
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    private function industryWorkspace(string $profileId): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlan->getKey()]);

        $profile = WorkspaceProfileCatalog::find($profileId);
        if (! $profile) {
            throw new \RuntimeException('Test Workspace profile does not exist: '.$profileId);
        }

        $organization = ['name' => $profile['name'].' سازمان', 'currency' => 'EUR', 'timezone' => 'UTC'];
        if ($profile['family'] === 'commercial') {
            $organization['business_type'] = $profile['business_type'];
        } elseif ($profile['family'] === 'industrial') {
            $organization['industry_type'] = $profile['industry_type'];
        } elseif ($profile['family'] === 'contracting') {
            $organization['contracting_type'] = $profile['contracting_type'];
        }

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $profile['name'].' '.uniqid('', false), 'workspace_profile' => $profileId],
            $organization,
        );

        app(CurrentTenant::class)->set($tenant);
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی',
            'code' => strtoupper(substr(str_replace('.', '', $profileId), 0, 10)).'01',
            'is_main' => true,
        ]);

        return [$owner, $tenant, $workspace, $branch];
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    private function requiredIndustryWorkflowDetails(array $record): array
    {
        $details = [];
        $sampleUuid = 'e2b2f6d2-8d49-43d9-ae80-4d4fdbe2d631';

        foreach ($record['fields'] as $key => $field) {
            $rules = $field['rules'] ?? [];
            if (! in_array('required', $rules, true)) {
                continue;
            }

            $inRule = collect($rules)->first(
                static fn (mixed $rule): bool => is_string($rule) && str_starts_with($rule, 'in:'),
            );

            if (isset($field['options'][0])) {
                $value = $field['options'][0];
            } elseif (is_string($inRule)) {
                $value = explode(',', substr($inRule, 3))[0];
            } elseif (in_array('uuid', $rules, true)) {
                $value = $sampleUuid;
            } elseif ($field['type'] === 'number') {
                $minimum = 1;
                foreach ($rules as $rule) {
                    if (is_string($rule) && preg_match('/^(?:min|gt):([0-9.]+)$/', $rule, $matches)) {
                        $candidate = (float) $matches[1];
                        $minimum = max($minimum, str_starts_with($rule, 'gt:') ? $candidate + 1 : $candidate);
                    }
                }
                $value = in_array('integer', $rules, true) ? (int) ceil($minimum) : $minimum;
            } elseif ($field['type'] === 'date') {
                $value = match ($key) {
                    'start_date', 'effective_date', 'production_date', 'received_on' => '2027-01-01',
                    'end_date', 'expires_on', 'best_before' => '2027-01-02',
                    default => '2027-01-03',
                };
            } elseif ($field['type'] === 'datetime-local') {
                $value = '2027-01-15 10:30:00';
            } elseif (in_array('size:3', $rules, true)) {
                $value = 'EUR';
            } else {
                $value = 'نمونه آزمایشی';
            }

            $details[$key] = $value;
        }

        return $details;
    }

    /** @return array<string, mixed> */
    public function test_auto_service_part_requests_reserve_and_consume_canonical_store_stock_on_transition(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.auto_service');
        $service = app(WorkspaceIndustryWorkflowService::class);

        $orderData = $this->autoServiceCaseData('industry-workflow.auto-parts.service-order.0001');
        $serviceOrder = $service->create($workspace, $branch, $owner, $orderData);
        $inspection = $service->transition(
            $workspace,
            $branch,
            $serviceOrder,
            $owner,
            'inspection',
            1,
            'industry-workflow.auto-parts.inspection.0001',
        );
        $inspectionDetails = $service->updateDetails(
            $workspace,
            $branch,
            $inspection,
            $owner,
            ['inspection_summary' => 'بازبینی قطعات انجام شد', 'estimate_reference' => 'EST-AUTO-PARTS-001'],
            2,
            'industry-workflow.auto-parts.inspection-details.0001',
        );
        $estimatePending = $service->transition(
            $workspace,
            $branch,
            $inspectionDetails,
            $owner,
            'estimate_pending',
            3,
            'industry-workflow.auto-parts.estimate-pending.0001',
        );
        $approvedDetails = $service->updateDetails(
            $workspace,
            $branch,
            $estimatePending,
            $owner,
            [
                'customer_approval_reference' => 'APPROVAL-AUTO-PARTS-001',
                'promised_date' => '2027-01-25',
            ],
            4,
            'industry-workflow.auto-parts.approval-details.0001',
        );
        $approvedOrder = $service->transition(
            $workspace,
            $branch,
            $approvedDetails,
            $owner,
            'approved',
            5,
            'industry-workflow.auto-parts.approved.0001',
        );

        $unapprovedOrder = $service->create(
            $workspace,
            $branch,
            $owner,
            $this->autoServiceCaseData('industry-workflow.auto-parts.unapproved-order.0001'),
        );
        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'part_request',
                'idempotency_key' => 'industry-workflow.auto-parts.unapproved-request.0001',
                'details' => [
                    'service_order_reference' => $unapprovedOrder->reference,
                    'part_reference' => 'PRE-APPROVAL-PART-001',
                    'requested_quantity' => 1,
                    'unit' => 'عدد',
                    'required_by_stage' => 'in_service',
                ],
            ]);
            $this->fail('A part request cannot be linked before the parent estimate is approved.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.service_order_reference', $exception->errors());
        }

        $productId = (int) DB::table('operations_products')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'category_id' => null,
            'sku' => 'AUTO-PART-SKU-001',
            'name' => 'لنت ترمز جلو',
            'type' => 'product',
            'unit' => 'عدد',
            'unit_id' => null,
            'track_inventory' => true,
            'tracking_mode' => 'none',
            'requires_expiry_date' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دیگر خدمات خودرو',
            'code' => 'AUTOPARTS02',
        ]);
        $mainWarehouseId = (int) DB::table('operations_warehouses')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'code' => 'AUTO-PARTS-MAIN',
            'name' => 'انبار قطعات شعبه اصلی',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherWarehouseId = (int) DB::table('operations_warehouses')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $otherBranch->getKey(),
            'code' => 'AUTO-PARTS-OTHER',
            'name' => 'انبار قطعات شعبه دیگر',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('operations_stock_balances')->insert([
            [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'warehouse_id' => $mainWarehouseId,
                'product_id' => $productId,
                'quantity' => '9.0000',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'warehouse_id' => $otherWarehouseId,
                'product_id' => $productId,
                'quantity' => '70.0000',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        $movementCountBefore = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $partRequest = $service->create($workspace, $branch, $owner, [
            'record_type' => 'part_request',
            'idempotency_key' => 'industry-workflow.auto-parts.part-request.0001',
            'details' => [
                'service_order_reference' => $approvedOrder->reference,
                'part_reference' => 'BRAKE-PAD-FRONT-001',
                'store_sku' => 'AUTO-PART-SKU-001',
                'store_warehouse_id' => $mainWarehouseId,
                'requested_quantity' => '2.1250',
                'unit' => 'عدد',
                'required_by_stage' => 'in_service',
            ],
        ]);
        $this->assertSame('درخواست قطعه خودرو', $partRequest->title);
        $this->assertSame('requested', $partRequest->status);
        $this->assertSame('2.1250', $partRequest->details['requested_quantity']);
        $this->assertSame($productId, (int) $partRequest->linked_product_id);
        $this->assertDatabaseHas('industry_workflow_items', [
            'id' => $partRequest->getKey(),
            'linked_product_id' => $productId,
            'status' => 'requested',
        ]);

        $partPage = $service->pageData($workspace, $branch, $owner);
        $partRow = collect($partPage['items'])->firstWhere('id', (int) $partRequest->getKey());
        $this->assertSame([
            'id' => $productId,
            'sku' => 'AUTO-PART-SKU-001',
            'name' => 'لنت ترمز جلو',
            'status' => 'active',
            'unit' => 'عدد',
            'trackingMode' => 'none',
            'branchOnHand' => '9.0000',
        ], $partRow['linkedProduct']);
        $this->assertSame('درخواست قطعه خودرو', $partRow['title']);
        $this->assertNull($partRow['linkedStockReservation']);
        $partRequestDefinition = collect($partPage['definition']['recordTypes'])->firstWhere('key', 'part_request');
        $warehouseField = collect($partRequestDefinition['fields'])->firstWhere('key', 'store_warehouse_id');
        $warehouseOptionValues = collect($warehouseField['options'])->pluck('value')->all();
        $this->assertContains((string) $mainWarehouseId, $warehouseOptionValues);
        $this->assertNotContains((string) $otherWarehouseId, $warehouseOptionValues);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $mainWarehouseId,
            'product_id' => $productId,
            'quantity' => '9.0000',
            'reserved_quantity' => '0.0000',
        ]);
        $partExport = $service->reportExportData($workspace, $branch, $owner);
        $this->assertArrayHasKey('part_reference', $partExport['detailFieldsByType']['part_request']);
        $this->assertArrayHasKey('requested_quantity', $partExport['detailFieldsByType']['part_request']);
        $this->assertArrayNotHasKey('store_sku', $partExport['detailFieldsByType']['part_request']);
        $this->assertArrayNotHasKey('store_warehouse_id', $partExport['detailFieldsByType']['part_request']);
        $this->assertArrayNotHasKey('store_lot_number', $partExport['detailFieldsByType']['part_request']);
        $this->assertArrayNotHasKey('store_serial_numbers', $partExport['detailFieldsByType']['part_request']);
        $selectedExportColumns = $partExport['query']->getQuery()->columns ?? [];
        $this->assertNotContains('details->store_sku as detail_store_sku', $selectedExportColumns);
        $this->assertNotContains('details->store_warehouse_id as detail_store_warehouse_id', $selectedExportColumns);
        $this->assertContains('details->part_reference as detail_part_reference', $selectedExportColumns);

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'part_request',
                'idempotency_key' => 'industry-workflow.auto-parts.duplicate-line.0001',
                'details' => [
                    'service_order_reference' => $approvedOrder->reference,
                    'part_reference' => 'brake-pad-front-001',
                    'requested_quantity' => 1,
                    'unit' => 'عدد',
                    'required_by_stage' => 'quality_check',
                ],
            ]);
            $this->fail('Part references must be unique case-insensitively within a service order.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.part_reference', $exception->errors());
        }

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'part_request',
                'idempotency_key' => 'industry-workflow.auto-parts.wrong-unit.0001',
                'details' => [
                    'service_order_reference' => $approvedOrder->reference,
                    'part_reference' => 'BRAKE-PAD-UNIT-002',
                    'store_sku' => 'AUTO-PART-SKU-001',
                    'requested_quantity' => 2,
                    'unit' => 'بسته',
                    'required_by_stage' => 'in_service',
                ],
            ]);
            $this->fail('A linked part request must use the canonical Store product unit.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.unit', $exception->errors());
        }

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'part_request',
                'idempotency_key' => 'industry-workflow.auto-parts.excess-precision.0001',
                'details' => [
                    'service_order_reference' => $approvedOrder->reference,
                    'part_reference' => 'BRAKE-PAD-PRECISION-003',
                    'requested_quantity' => '1.00001',
                    'unit' => 'عدد',
                    'required_by_stage' => 'in_service',
                ],
            ]);
            $this->fail('Part request quantities cannot exceed the four-decimal precision of Store inventory.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.requested_quantity', $exception->errors());
        }

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'part_request',
                'idempotency_key' => 'industry-workflow.auto-parts.invalid-sku.0001',
                'details' => [
                    'service_order_reference' => $approvedOrder->reference,
                    'part_reference' => 'BRAKE-PAD-MISSING-003',
                    'store_sku' => 'STORE-SKU-NOT-FOUND',
                    'requested_quantity' => 1,
                    'unit' => 'عدد',
                    'required_by_stage' => 'in_service',
                ],
            ]);
            $this->fail('A part SKU must resolve to a canonical product in this Workspace.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.store_sku', $exception->errors());
        }

        $foreignOrder = $service->create(
            $workspace,
            $otherBranch,
            $owner,
            $this->autoServiceCaseData('industry-workflow.auto-parts.foreign-order.0001'),
        );
        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'part_request',
                'idempotency_key' => 'industry-workflow.auto-parts.foreign-branch-request.0001',
                'details' => [
                    'service_order_reference' => $foreignOrder->reference,
                    'part_reference' => 'BRAKE-PAD-FOREIGN-004',
                    'requested_quantity' => 1,
                    'unit' => 'عدد',
                    'required_by_stage' => 'in_service',
                ],
            ]);
            $this->fail('A part request cannot reference a service order in another branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.service_order_reference', $exception->errors());
        }

        try {
            $service->updateDetails(
                $workspace,
                $branch,
                $partRequest,
                $owner,
                ['service_order_reference' => $unapprovedOrder->reference],
                1,
                'industry-workflow.auto-parts.relink-parent.0001',
            );
            $this->fail('A part request cannot be moved to a different parent service order.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.service_order_reference', $exception->errors());
        }

        $this->assertSame(
            $movementCountBefore,
            DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
            'Creating a part request must not reserve or move stock.',
        );

        $reservedPartRequest = $service->transition(
            $workspace,
            $branch,
            $partRequest,
            $owner,
            'reserved',
            1,
            'industry-workflow.auto-parts.reserve.0001',
        );
        $reservationId = (int) $reservedPartRequest->linked_stock_reservation_id;
        $this->assertGreaterThan(0, $reservationId);
        $this->assertSame('reserved', $reservedPartRequest->status);
        $this->assertDatabaseHas('operations_stock_reservations', [
            'id' => $reservationId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $mainWarehouseId,
            'product_id' => $productId,
            'quantity' => '2.1250',
            'status' => 'reserved',
            'sale_order_id' => null,
        ]);
        $this->assertDatabaseHas('industry_workflow_items', [
            'id' => $partRequest->getKey(),
            'linked_stock_reservation_id' => $reservationId,
            'status' => 'reserved',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $mainWarehouseId,
            'product_id' => $productId,
            'quantity' => '9.0000',
            'reserved_quantity' => '2.1250',
        ]);
        $this->assertSame(
            $movementCountBefore,
            DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
            'Reservation must not create an inventory movement before consumption.',
        );

        $replayedReservation = $service->transition(
            $workspace,
            $branch,
            $partRequest,
            $owner,
            'reserved',
            1,
            'industry-workflow.auto-parts.reserve.0001',
        );
        $this->assertSame($reservationId, (int) $replayedReservation->linked_stock_reservation_id);
        $this->assertSame(1, DB::table('operations_stock_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('reference', $partRequest->reference)
            ->count());

        $reservedPage = $service->pageData($workspace, $branch, $owner);
        $reservedRow = collect($reservedPage['items'])->firstWhere('id', (int) $partRequest->getKey());
        $this->assertSame('reserved', $reservedRow['linkedStockReservation']['status']);
        $this->assertSame('2.1250', $reservedRow['linkedStockReservation']['quantity']);
        $this->assertSame('انبار قطعات شعبه اصلی', $reservedRow['linkedStockReservation']['warehouseName']);

        try {
            $service->updateDetails(
                $workspace,
                $branch,
                $reservedPartRequest,
                $owner,
                ['store_warehouse_id' => $otherWarehouseId],
                2,
                'industry-workflow.auto-parts.change-warehouse-after-reserve.0001',
            );
            $this->fail('A reserved part request cannot change its warehouse.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.store_warehouse_id', $exception->errors());
        }

        $consumedPartRequest = $service->transition(
            $workspace,
            $branch,
            $reservedPartRequest,
            $owner,
            'consumed',
            2,
            'industry-workflow.auto-parts.consume.0001',
        );
        $this->assertSame('consumed', $consumedPartRequest->status);
        $this->assertSame($reservationId, (int) $consumedPartRequest->linked_stock_reservation_id);
        $this->assertDatabaseHas('operations_stock_reservations', [
            'id' => $reservationId,
            'status' => 'consumed',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $mainWarehouseId,
            'product_id' => $productId,
            'quantity' => '6.8750',
            'reserved_quantity' => '0.0000',
        ]);
        $this->assertSame(
            $movementCountBefore + 1,
            DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
        );

        $releaseRequest = $service->create($workspace, $branch, $owner, [
            'record_type' => 'part_request',
            'idempotency_key' => 'industry-workflow.auto-parts.release-request.0001',
            'details' => [
                'service_order_reference' => $approvedOrder->reference,
                'part_reference' => 'BRAKE-PAD-RELEASE-002',
                'store_sku' => 'AUTO-PART-SKU-001',
                'store_warehouse_id' => $mainWarehouseId,
                'requested_quantity' => '1.0000',
                'unit' => 'عدد',
                'required_by_stage' => 'quality_check',
            ],
        ]);
        $reservedForRelease = $service->transition(
            $workspace,
            $branch,
            $releaseRequest,
            $owner,
            'reserved',
            1,
            'industry-workflow.auto-parts.reserve-release.0001',
        );
        $releaseReservationId = (int) $reservedForRelease->linked_stock_reservation_id;
        $cancelledRequest = $service->transition(
            $workspace,
            $branch,
            $reservedForRelease,
            $owner,
            'cancelled',
            2,
            'industry-workflow.auto-parts.release.0001',
        );
        $this->assertSame('cancelled', $cancelledRequest->status);
        $this->assertDatabaseHas('operations_stock_reservations', [
            'id' => $releaseReservationId,
            'status' => 'released',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $mainWarehouseId,
            'product_id' => $productId,
            'quantity' => '6.8750',
            'reserved_quantity' => '0.0000',
        ]);
        $this->assertSame(
            $movementCountBefore + 1,
            DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
            'Releasing a reservation must not create a stock movement.',
        );

        $wrongBranchRequest = $service->create($workspace, $branch, $owner, [
            'record_type' => 'part_request',
            'idempotency_key' => 'industry-workflow.auto-parts.wrong-warehouse-request.0001',
            'details' => [
                'service_order_reference' => $approvedOrder->reference,
                'part_reference' => 'BRAKE-PAD-WRONG-WAREHOUSE-003',
                'store_sku' => 'AUTO-PART-SKU-001',
                'store_warehouse_id' => $otherWarehouseId,
                'requested_quantity' => '1.0000',
                'unit' => 'عدد',
                'required_by_stage' => 'in_service',
            ],
        ]);
        try {
            $service->transition(
                $workspace,
                $branch,
                $wrongBranchRequest,
                $owner,
                'reserved',
                1,
                'industry-workflow.auto-parts.wrong-warehouse-reserve.0001',
            );
            $this->fail('A part request cannot reserve stock from another branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.store_warehouse_id', $exception->errors());
        }
        $this->assertSame('requested', $wrongBranchRequest->fresh()->status);
        $this->assertSame(
            $movementCountBefore + 1,
            DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
        );
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $mainWarehouseId,
            'product_id' => $productId,
            'quantity' => '6.8750',
            'reserved_quantity' => '0.0000',
        ]);
    }

    public function test_auto_service_part_requests_hide_store_metadata_and_preserve_links_for_workflow_only_roles(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->industryWorkspace('commercial.auto_service');
        $service = app(WorkspaceIndustryWorkflowService::class);
        $orderData = $this->autoServiceCaseData('industry-workflow.auto-parts.permission-order.0001');
        $order = $service->create($workspace, $branch, $owner, $orderData);
        $inspection = $service->transition(
            $workspace,
            $branch,
            $order,
            $owner,
            'inspection',
            1,
            'industry-workflow.auto-parts.permission-inspection.0001',
        );
        $inspectionDetails = $service->updateDetails(
            $workspace,
            $branch,
            $inspection,
            $owner,
            ['inspection_summary' => 'بازبینی قطعات', 'estimate_reference' => 'EST-AUTO-PARTS-PERM-001'],
            2,
            'industry-workflow.auto-parts.permission-inspection-details.0001',
        );
        $pending = $service->transition(
            $workspace,
            $branch,
            $inspectionDetails,
            $owner,
            'estimate_pending',
            3,
            'industry-workflow.auto-parts.permission-pending.0001',
        );
        $approval = $service->updateDetails(
            $workspace,
            $branch,
            $pending,
            $owner,
            ['customer_approval_reference' => 'APPROVAL-AUTO-PARTS-PERM-001'],
            4,
            'industry-workflow.auto-parts.permission-approval.0001',
        );
        $approved = $service->transition(
            $workspace,
            $branch,
            $approval,
            $owner,
            'approved',
            5,
            'industry-workflow.auto-parts.permission-approved.0001',
        );
        $productId = (int) DB::table('operations_products')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'category_id' => null,
            'sku' => 'AUTO-PART-PERM-SKU-001',
            'name' => 'فیلتر روغن',
            'type' => 'product',
            'unit' => 'عدد',
            'unit_id' => null,
            'track_inventory' => true,
            'tracking_mode' => 'none',
            'requires_expiry_date' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $warehouseId = (int) DB::table('operations_warehouses')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'code' => 'AUTO-PART-PERM-WH',
            'name' => 'انبار قطعات محدود',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $part = $service->create($workspace, $branch, $owner, [
            'record_type' => 'part_request',
            'idempotency_key' => 'industry-workflow.auto-parts.permission-part.0001',
            'details' => [
                'service_order_reference' => $approved->reference,
                'part_reference' => 'OIL-FILTER-PERM-001',
                'store_sku' => 'AUTO-PART-PERM-SKU-001',
                'store_warehouse_id' => $warehouseId,
                'requested_quantity' => 1,
                'unit' => 'عدد',
                'required_by_stage' => 'in_service',
            ],
        ]);
        $this->assertSame($productId, (int) $part->linked_product_id);

        $roleKey = 'auto-service.workflow-only';
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $roleKey,
            'name' => 'مدیر گردش‌کار خودرو بدون دسترسی Store',
            'permissions' => json_encode([
                'workspace.view',
                'branches.view',
                'industry_workflows.view',
                'industry_workflows.manage',
            ], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['role' => $roleKey, 'updated_at' => now()]);
        $this->grantBranchScopedIndustryWorkflowAccess($tenant, $workspace, $branch, $owner);

        $restrictedDefinition = $service->definition($workspace, $branch, $owner);
        foreach (['store_sku', 'store_warehouse_id', 'store_lot_number', 'store_serial_numbers'] as $storeField) {
            $this->assertArrayNotHasKey(
                $storeField,
                $restrictedDefinition['record_types']['part_request']['fields'],
            );
        }

        $restrictedPage = $service->pageData($workspace, $branch, $owner);
        $partRequestDefinition = collect($restrictedPage['definition']['recordTypes'])
            ->firstWhere('key', 'part_request');
        $this->assertFalse(collect($partRequestDefinition['fields'])->contains(
            static fn (array $field): bool => in_array($field['key'], [
                'store_sku',
                'store_warehouse_id',
                'store_lot_number',
                'store_serial_numbers',
            ], true),
        ));
        $restrictedRow = collect($restrictedPage['items'])->firstWhere('id', (int) $part->getKey());
        $this->assertNotNull($restrictedRow);
        $restrictedTransitionKeys = collect($restrictedRow['transitions'])->pluck('key')->all();
        $this->assertNotContains('reserved', $restrictedTransitionKeys);
        $this->assertContains('cancelled', $restrictedTransitionKeys);
        $this->assertNull($restrictedRow['linkedProduct']);
        $this->assertNull($restrictedRow['linkedStockReservation']);
        foreach (['store_sku', 'store_warehouse_id', 'store_lot_number', 'store_serial_numbers'] as $storeField) {
            $this->assertArrayNotHasKey($storeField, $restrictedRow['editableDetails']);
            $this->assertFalse(collect($restrictedRow['details'])->contains(
                static fn (array $detail): bool => $detail['key'] === $storeField,
            ));
        }

        $updated = $service->updateDetails(
            $workspace,
            $branch,
            $part,
            $owner,
            ['required_by_stage' => 'quality_check'],
            1,
            'industry-workflow.auto-parts.permission-update.0001',
        );
        $this->assertSame($productId, (int) $updated->linked_product_id);
        $this->assertDatabaseHas('industry_workflow_items', [
            'id' => $part->getKey(),
            'linked_product_id' => $productId,
        ]);

        try {
            $service->updateDetails(
                $workspace,
                $branch,
                $updated,
                $owner,
                ['store_warehouse_id' => $warehouseId],
                2,
                'industry-workflow.auto-parts.permission-store-field-update.0001',
            );
            $this->fail('Workflow-only roles cannot read or change Store warehouse metadata.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('industry_workflow_items', [
                'id' => $part->getKey(),
                'linked_product_id' => $productId,
            ]);
        }
    }

    private function grantBranchScopedIndustryWorkflowAccess(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        User $user,
    ): void {
        DB::table('branch_memberships')->updateOrInsert(
            [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'user_id' => $user->getKey(),
            ],
            [
                'role' => 'employee',
                'status' => 'active',
                'is_default' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );
    }

    private function autoServiceCaseData(string $idempotencyKey): array
    {
        return [
            'record_type' => 'service_order',
            'title' => 'سرویس دوره‌ای خودرو',
            'contact_name' => 'مشتری آزمون',
            'contact_phone' => '+491234567',
            'idempotency_key' => $idempotencyKey,
            'details' => [
                'vehicle_plate' => 'HH-AB-1234',
                'vehicle_model' => 'خودروی نمونه',
                'odometer' => 45000,
                'service_summary' => 'بررسی عمومی و سرویس دوره‌ای',
            ],
        ];
    }

    public function test_car_wash_planned_orders_require_a_complete_slot_and_assigned_resource(): void
    {
        [$owner, , $workspace, $branch] = $this->industryWorkspace('commercial.car_wash');
        $service = app(WorkspaceIndustryWorkflowService::class);
        $baseDetails = [
            'vehicle_plate' => 'HH-AA-4001',
            'vehicle_type' => 'سواری',
            'service_name' => 'شست‌وشوی کامل',
        ];

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'service_order',
                'title' => 'نوبت ناقص بدون مدت',
                'idempotency_key' => 'industry-workflow.car-wash-slot.missing-duration.0001',
                'details' => [
                    ...$baseDetails,
                    'bay_name' => 'جایگاه کارواش چهار',
                    'scheduled_at' => '2027-01-15 10:00:00',
                ],
            ]);
            $this->fail('A scheduled car-wash order must include its duration.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.duration_minutes', $exception->errors());
        }

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'service_order',
                'title' => 'نوبت ناقص بدون زمان',
                'idempotency_key' => 'industry-workflow.car-wash-slot.missing-start.0001',
                'details' => [
                    ...$baseDetails,
                    'bay_name' => 'جایگاه کارواش چهار',
                    'duration_minutes' => 45,
                ],
            ]);
            $this->fail('A car-wash duration must have a scheduled start.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.scheduled_at', $exception->errors());
        }

        try {
            $service->create($workspace, $branch, $owner, [
                'record_type' => 'service_order',
                'title' => 'نوبت بدون منبع',
                'idempotency_key' => 'industry-workflow.car-wash-slot.missing-resource.0001',
                'details' => [
                    ...$baseDetails,
                    'scheduled_at' => '2027-01-15 10:00:00',
                    'duration_minutes' => 45,
                ],
            ]);
            $this->fail('A scheduled car-wash order must identify its bay or wash-staff reference.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('details.bay_name', $exception->errors());
        }

        $scheduled = $service->create($workspace, $branch, $owner, [
            'record_type' => 'service_order',
            'title' => 'نوبت با مسئول مشخص',
            'idempotency_key' => 'industry-workflow.car-wash-slot.staff-only.0001',
            'details' => [
                ...$baseDetails,
                'wash_staff_reference' => 'WASH-STAFF-ONLY-001',
                'scheduled_at' => '2027-01-15 10:00:00',
                'duration_minutes' => 45,
            ],
        ]);

        $this->assertSame(
            '2027-01-15 10:00:00',
            $scheduled->scheduled_at?->format('Y-m-d H:i:s'),
        );
        $this->assertSame(45, (int) $scheduled->details['duration_minutes']);

        $serviceOrderFields = IndustryWorkflowCatalog::forRecordType(
            'car_wash',
            'service_order',
        )['fields'];
        $exportFields = IndustryWorkflowCatalog::reportExportFields('car_wash', 'service_order');
        $this->assertArrayHasKey('bay_name', $serviceOrderFields);
        $this->assertArrayHasKey('duration_minutes', $exportFields);
        $this->assertArrayNotHasKey('bay_name', $exportFields);
        $this->assertArrayNotHasKey('wash_staff_reference', $exportFields);
    }

    private function createIndustryTraceabilityIdentity(
        int $tenantId,
        int $workspaceId,
        int $productId,
        int $warehouseId,
        string $kind,
        string $identifier,
        ?string $expiresOn,
        User $actor,
    ): int {
        $now = now();
        $attributes = [
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'tracking_mode' => $kind,
            'lot_number' => $kind === 'lot' ? $identifier : null,
            'serial_number' => $kind === 'serial' ? $identifier : null,
            'expires_on' => $expiresOn,
            'received_quantity' => '0.0000',
            'remaining_quantity' => '0.0000',
            'origin_unit_id' => null,
            'source_type' => 'industry_workflow_test',
            'source_id' => null,
            'source_item_id' => null,
            'kind' => $kind,
            'identifier' => $identifier,
            'identifier_hash' => hash('sha256', $identifier),
            'lot_code' => $kind === 'lot' ? $identifier : null,
            'expiry_ai' => $expiresOn === null ? null : CarbonImmutable::parse($expiresOn)->format('ymd'),
            'production_ai' => null,
            'packaging_ai' => null,
            'best_before_ai' => null,
            'sell_by_ai' => null,
            'created_by' => $actor->getKey(),
            'received_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        $columns = Schema::getColumnListing('operations_inventory_traceability_units');
        $attributes = array_intersect_key($attributes, array_flip($columns));

        return (int) DB::table('operations_inventory_traceability_units')->insertGetId($attributes);
    }

    private function recordIndustryTraceabilityMovement(
        int $tenantId,
        int $workspaceId,
        int $warehouseId,
        int $productId,
        int $traceabilityUnitId,
        string $quantity,
        string $idempotencyKey,
        User $actor,
    ): void {
        $movementId = (int) DB::table('operations_inventory_movements')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'type' => str_starts_with($quantity, '-') ? 'adjustment_out' : 'purchase_receipt',
            'quantity' => $quantity,
            'reference_type' => 'industry_test',
            'reference_id' => null,
            'idempotency_key' => 'industry-traceability:'.hash('sha256', $idempotencyKey),
            'created_by' => $actor->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $isOutbound = str_starts_with($quantity, '-');
        $allocationQuantity = $isOutbound ? substr($quantity, 1) : $quantity;

        if (Schema::hasTable('operations_inventory_traceability_events')) {
            DB::table('operations_inventory_traceability_events')->insert([
                'tenant_id' => $tenantId,
                'workspace_id' => $workspaceId,
                'traceability_unit_id' => $traceabilityUnitId,
                'inventory_movement_id' => $movementId,
                'event_type' => $isOutbound ? 'adjustment_out' : 'receipt',
                'quantity' => $allocationQuantity,
                'from_warehouse_id' => $isOutbound ? $warehouseId : null,
                'to_warehouse_id' => $isOutbound ? null : $warehouseId,
                'source_type' => 'industry_test',
                'source_id' => null,
                'source_item_id' => null,
                'reverses_event_id' => null,
                'idempotency_key' => hash('sha256', 'industry-traceability-event:'.$idempotencyKey),
                'created_by' => $actor->getKey(),
                'occurred_at' => now(),
                'created_at' => now(),
            ]);
        } else {
            // Compatibility for legacy test schemas that still expose the allocation table.
            DB::table('operations_inventory_movement_traceability')->insert([
                'tenant_id' => $tenantId,
                'workspace_id' => $workspaceId,
                'product_id' => $productId,
                'movement_id' => $movementId,
                'traceability_unit_id' => $traceabilityUnitId,
                'quantity' => $allocationQuantity,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
            ]);
        }
        // The operational schema keeps the current balance on the traceability unit;
        // event rows are its immutable audit history. Keep the test snapshot in sync.
        if (
            Schema::hasColumn('operations_inventory_traceability_units', 'warehouse_id')
            && Schema::hasColumn('operations_inventory_traceability_units', 'remaining_quantity')
            && Schema::hasColumn('operations_inventory_traceability_units', 'received_quantity')
        ) {
            $unit = DB::table('operations_inventory_traceability_units')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('id', $traceabilityUnitId)
                ->first(['warehouse_id', 'received_quantity', 'remaining_quantity']);

            if ($unit !== null && (int) $unit->warehouse_id === $warehouseId) {
                $nextRemaining = $isOutbound
                    ? Decimal::subtract((string) $unit->remaining_quantity, $allocationQuantity)
                    : Decimal::add((string) $unit->remaining_quantity, $allocationQuantity);
                $nextReceived = $isOutbound
                    ? (string) $unit->received_quantity
                    : Decimal::add((string) $unit->received_quantity, $allocationQuantity);

                DB::table('operations_inventory_traceability_units')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->where('id', $traceabilityUnitId)
                    ->update([
                        'received_quantity' => $nextReceived,
                        'remaining_quantity' => $nextRemaining,
                        'updated_at' => now(),
                    ]);
            }
        }

    }
}
