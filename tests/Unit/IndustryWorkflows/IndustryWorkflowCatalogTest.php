<?php

namespace Tests\Unit\IndustryWorkflows;

use App\Support\IndustryWorkflows\IndustryWorkflowCatalog;
use App\Support\Workspaces\OrganizationBusinessType;
use App\Support\Workspaces\WorkspaceProfileCatalog;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class IndustryWorkflowCatalogTest extends TestCase
{
    #[Test]
    public function every_registered_domain_has_a_complete_status_graph_and_schema(): void
    {
        $domains = IndustryWorkflowCatalog::domains();

        $this->assertContains(
            'auto_service',
            array_keys($domains),
        );
        $this->assertContains('sports_facility', array_keys($domains));
        $this->assertContains('medical_practice', array_keys($domains));
        $this->assertContains('beauty_clinic', array_keys($domains));
        $this->assertContains('bakery_grains', array_keys($domains));
        $this->assertContains('recycling', array_keys($domains));
        $this->assertContains('insurance_agency', array_keys($domains));
        $this->assertContains('wood_mdf', array_keys($domains));
        $this->assertContains('distribution', array_keys($domains));
        $this->assertContains('stone_processing', array_keys($domains));
        $this->assertContains('currency_exchange', array_keys($domains));
        $this->assertContains('general_service', array_keys($domains));
        $this->assertContains('general_manufacturing', array_keys($domains));

        foreach ($domains as $domainKey => $domain) {
            $this->assertNotEmpty($domain['record_types'], $domainKey);

            foreach ($domain['record_types'] as $recordType => $record) {
                $statuses = array_keys($record['statuses']);
                $this->assertContains($record['initial_status'], $statuses, $domainKey.'.'.$recordType);
                $this->assertSame(
                    $statuses,
                    array_keys($record['transitions']),
                    $domainKey.'.'.$recordType.' must define transitions for every status.',
                );

                foreach ($record['transitions'] as $from => $targets) {
                    $this->assertContains($from, $statuses);
                    foreach ($targets as $target) {
                        $this->assertContains(
                            $target,
                            $statuses,
                            $domainKey.'.'.$recordType.' has an unknown transition target.',
                        );
                        $this->assertNotSame($from, $target, $domainKey.'.'.$recordType);
                    }
                }

                foreach ($record['fields'] as $fieldKey => $field) {
                    $this->assertNotSame('', $field['label'], $domainKey.'.'.$recordType.'.'.$fieldKey);
                    $this->assertIsArray($field['rules'], $domainKey.'.'.$recordType.'.'.$fieldKey);
                    $this->assertNotEmpty($field['rules'], $domainKey.'.'.$recordType.'.'.$fieldKey);

                    if ($field['type'] === 'select') {
                        if (
                            $domainKey === 'auto_service'
                            && (
                                ($recordType === 'part_request' && $fieldKey === 'store_warehouse_id')
                                || (
                                    $recordType === 'service_order'
                                    && in_array($fieldKey, ['service_bay_resource_id', 'technician_resource_id'], true)
                                )
                            )
                        ) {
                            // These selectors are populated at runtime from active resources
                            // the signed-in user can access in the current branch. Keeping
                            // their static catalogue lists empty prevents cross-branch leakage.
                            $this->assertSame([], $field['options']);
                            $this->assertSame([], $field['option_labels']);

                            continue;
                        }

                        $this->assertNotEmpty($field['options'] ?? [], $domainKey.'.'.$recordType.'.'.$fieldKey);
                        $this->assertSame(
                            $field['options'],
                            array_keys($field['option_labels'] ?? []),
                            $domainKey.'.'.$recordType.'.'.$fieldKey.' must label every select option.',
                        );
                        foreach ($field['option_labels'] as $label) {
                            $this->assertNotSame('', $label, $domainKey.'.'.$recordType.'.'.$fieldKey);
                        }
                    }
                }
            }
        }
    }

    #[Test]
    public function every_workspace_profile_that_declares_a_workflow_resolves_to_a_registered_domain(): void
    {
        $profiles = WorkspaceProfileCatalog::all();
        $workflowProfiles = 0;

        foreach ($profiles as $profile) {
            if (! isset($profile['workflow_domain'])) {
                continue;
            }

            $workflowProfiles++;
            $definition = IndustryWorkflowCatalog::forProfile($profile);
            $this->assertSame($profile['workflow_domain'], $definition['key']);
            $this->assertNotEmpty($definition['record_types']);
        }

        $this->assertGreaterThanOrEqual(15, $workflowProfiles);
    }

    #[Test]
    public function medical_practice_schema_is_administrative_and_excludes_clinical_records(): void
    {
        $appointment = IndustryWorkflowCatalog::forRecordType('medical_practice', 'appointment');
        $fieldNames = array_keys($appointment['fields']);

        foreach (['diagnosis', 'prescription', 'clinical_notes', 'medical_history', 'treatment_plan'] as $sensitiveField) {
            $this->assertNotContains($sensitiveField, $fieldNames);
        }

        $this->assertContains('practitioner', $fieldNames);
        $this->assertContains('scheduled_at', $fieldNames);
        $this->assertContains('appointment_type', $fieldNames);
        $this->assertContains('confirmation_reference', $fieldNames);
        $this->assertContains('attendance_reference', $fieldNames);
        $sportsBookingFields = array_keys(IndustryWorkflowCatalog::forRecordType('sports_facility', 'facility_booking')['fields']);
        $this->assertContains('booking_reference', $sportsBookingFields);
        $this->assertContains('attendance_reference', $sportsBookingFields);

        $sportsAttendance = IndustryWorkflowCatalog::forRecordType('sports_facility', 'attendance_entry');
        $sportsAttendanceFields = array_keys($sportsAttendance['fields']);
        $this->assertContains('booking_reference', $sportsAttendanceFields);
        $this->assertContains('member_reference', $sportsAttendanceFields);
        $this->assertContains('attendance_date', $sportsAttendanceFields);
        $this->assertContains('attendance_result', $sportsAttendanceFields);
        $this->assertSame([], $sportsAttendance['transitions']['recorded']);
        $this->assertSame(
            ['prohibited'],
            IndustryWorkflowCatalog::createRules('sports_facility', 'attendance_entry')['title'],
        );
        $this->assertSame(
            ['prohibited'],
            IndustryWorkflowCatalog::createRules('sports_facility', 'attendance_entry')['contact_name'],
        );
        $attendanceExportFields = IndustryWorkflowCatalog::reportExportFields('sports_facility', 'attendance_entry');
        $this->assertArrayHasKey('booking_reference', $attendanceExportFields);
        $this->assertArrayHasKey('attendance_date', $attendanceExportFields);
        $this->assertArrayHasKey('attendance_result', $attendanceExportFields);
        $this->assertArrayNotHasKey('member_reference', $attendanceExportFields);

        $beautyFields = array_keys(IndustryWorkflowCatalog::forRecordType('beauty_clinic', 'appointment')['fields']);
        $this->assertContains('consent_reference', $beautyFields);
        $this->assertContains('service_completion_reference', $beautyFields);
        $this->assertSame('uuid', $appointment['fields']['patient_reference']['rules'][1]);
        $this->assertSame(
            ['مشاوره', 'پیگیری', 'اداری', 'سایر'],
            $appointment['fields']['appointment_type']['options'],
        );
    }

    #[Test]
    public function auto_service_part_requests_are_structured_and_do_not_expose_inventory_posting_fields(): void
    {
        $record = IndustryWorkflowCatalog::forRecordType('auto_service', 'part_request');
        $fields = array_keys($record['fields']);

        foreach ([
            'service_order_reference',
            'part_reference',
            'store_sku',
            'requested_quantity',
            'unit',
            'required_by_stage',
        ] as $field) {
            $this->assertContains($field, $fields);
        }

        $this->assertSame('requested', $record['initial_status']);
        $this->assertSame(
            ['required', 'numeric', 'gt:0', 'decimal:0,4', 'max:1000000'],
            $record['fields']['requested_quantity']['rules'],
        );
        $this->assertSame(['reserved', 'cancelled'], $record['transitions']['requested']);
        $this->assertSame(['consumed', 'cancelled'], $record['transitions']['reserved']);
        $this->assertSame([], $record['transitions']['cancelled']);
        $this->assertSame(['in_service', 'quality_check'], $record['fields']['required_by_stage']['options']);
        $this->assertSame(['required', 'string', 'in:in_service,quality_check'], $record['fields']['required_by_stage']['rules']);
        $rules = IndustryWorkflowCatalog::createRules('auto_service', 'part_request');
        $this->assertSame(['prohibited'], $rules['title']);
        $this->assertSame(['prohibited'], $rules['contact_name']);
        $this->assertSame(['prohibited'], $rules['contact_phone']);

        $export = IndustryWorkflowCatalog::reportExportFields('auto_service', 'part_request');
        $this->assertArrayHasKey('service_order_reference', $export);
        $this->assertArrayHasKey('part_reference', $export);
        $this->assertArrayHasKey('requested_quantity', $export);
        $this->assertArrayHasKey('unit', $export);
        $this->assertArrayHasKey('required_by_stage', $export);
        $this->assertArrayNotHasKey('store_sku', $export);
    }

    #[Test]
    public function auto_service_labor_entries_are_bounded_manager_approved_and_excluded_from_exports(): void
    {
        $record = IndustryWorkflowCatalog::forRecordType('auto_service', 'labor_entry');

        $this->assertSame('draft', $record['initial_status']);
        $this->assertSame(['submitted', 'cancelled'], $record['transitions']['draft']);
        $this->assertSame(['approved', 'rejected'], $record['transitions']['submitted']);
        $this->assertSame([], $record['transitions']['approved']);

        foreach ([
            'service_order_reference',
            'technician',
            'work_type',
            'started_at',
            'ended_at',
            'break_minutes',
            'work_summary',
        ] as $field) {
            $this->assertArrayHasKey($field, $record['fields']);
        }

        $rules = IndustryWorkflowCatalog::createRules('auto_service', 'labor_entry');
        $this->assertSame(['prohibited'], $rules['title']);
        $this->assertSame(['prohibited'], $rules['contact_name']);
        $this->assertSame(['prohibited'], $rules['contact_phone']);
        $export = IndustryWorkflowCatalog::reportExportFields('auto_service', 'labor_entry');
        $this->assertSame(['service_order_reference'], array_keys($export));
        foreach (['technician', 'work_type', 'started_at', 'ended_at', 'break_minutes', 'work_summary'] as $privateField) {
            $this->assertArrayNotHasKey($privateField, $export);
        }
    }

    #[Test]
    public function currency_service_catalog_does_not_expose_exchange_execution_or_settlement(): void
    {
        $definition = IndustryWorkflowCatalog::forRecordType('currency_exchange', 'exchange_service_case');
        $fieldNames = array_keys($definition['fields']);
        $allStatuses = array_keys($definition['statuses']);

        $this->assertContains('compliance_reference', $fieldNames);
        $this->assertNotContains('exchange_rate', $fieldNames);
        $this->assertNotContains('cash_account_id', $fieldNames);
        $this->assertNotContains('settlement_amount', $fieldNames);
        $this->assertNotContains('executed', $allStatuses);
        $this->assertNotContains('settled', $allStatuses);
    }

    #[Test]
    public function recycling_materials_are_allow_listed_and_do_not_include_hazardous_categories(): void
    {
        $field = IndustryWorkflowCatalog::forRecordType('recycling', 'material_lot')['fields']['material_group'];

        $this->assertSame(
            ['paper', 'cardboard', 'glass', 'plastic', 'ferrous_metal', 'non_ferrous_metal'],
            $field['options'],
        );
        $this->assertStringContainsString('in:paper,cardboard,glass,plastic,ferrous_metal,non_ferrous_metal', implode('|', $field['rules']));
    }

    #[Test]
    public function detail_normalization_rejects_unknown_fields_and_transitions_are_closed(): void
    {
        $this->assertSame(
            ['vehicle_plate' => '12A345'],
            IndustryWorkflowCatalog::normalizeDetails(
                'auto_service',
                'service_order',
                ['vehicle_plate' => ' 12A345 '],
            ),
        );

        $this->assertSame(
            [
                'scheduled_at' => '2027-01-15 10:30:00',
                'duration_minutes' => 60,
            ],
            IndustryWorkflowCatalog::normalizeDetails(
                'sports_facility',
                'facility_booking',
                ['scheduled_at' => '2027-01-15T10:30', 'duration_minutes' => '60'],
            ),
        );
        $this->assertSame(
            ['planned_quantity' => '100.0000', 'actual_quantity' => '96.5000'],
            IndustryWorkflowCatalog::normalizeDetails(
                'bakery_grains',
                'production_batch',
                ['planned_quantity' => '100', 'actual_quantity' => '96.5'],
            ),
        );

        $this->expectException(InvalidArgumentException::class);
        IndustryWorkflowCatalog::normalizeDetails(
            'auto_service',
            'service_order',
            ['vehicle_plate' => '12A345', 'diagnosis' => 'not allowed'],
        );
    }

    #[Test]
    public function currency_service_prohibits_all_base_amount_and_settlement_fields(): void
    {
        $rules = IndustryWorkflowCatalog::createRules(
            'currency_exchange',
            'exchange_service_case',
        );

        foreach (['quantity', 'unit', 'amount', 'currency'] as $field) {
            $this->assertContains('prohibited', $rules[$field], $field);
        }
    }

    #[Test]
    public function retail_specialization_captures_catalogue_variants_without_owning_inventory(): void
    {
        $specification = IndustryWorkflowCatalog::forRecordType('retail_trade', 'item_specification');
        $keys = array_keys($specification['fields']);

        foreach (['sku_reference', 'brand', 'model', 'variant', 'size', 'color', 'material', 'grade', 'serial_number', 'warranty_reference', 'expires_on'] as $field) {
            $this->assertContains($field, $keys);
        }

        $this->assertSame(
            ['store', 'operations', 'inventory', 'finance', 'branches', 'members', 'reports'],
            array_values(array_intersect(
                ['store', 'operations', 'inventory', 'finance', 'branches', 'members', 'reports'],
                WorkspaceProfileCatalog::find('commercial.confectionery')['modules'],
            )),
        );
    }

    #[Test]
    public function wood_mdf_and_distribution_workflows_capture_orders_without_machine_or_gps_controls(): void
    {
        $wood = IndustryWorkflowCatalog::forRecordType('wood_mdf', 'production_job');
        $woodFields = array_keys($wood['fields']);
        foreach ([
            'thickness_mm',
            'length_mm',
            'width_mm',
            'sheet_count',
            'waste_percent',
            'formula_reference',
            'work_order_reference',
            'quotation_reference',
            'customer_approval_reference',
            'material_issue_reference',
            'quality_check_reference',
            'delivery_reference',
            'delivery_date',
        ] as $field) {
            $this->assertContains($field, $woodFields);
        }
        foreach (['machine_program', 'blade_speed', 'spindle_rpm', 'cutter_path'] as $unsafeControl) {
            $this->assertNotContains($unsafeControl, $woodFields);
        }

        $distribution = IndustryWorkflowCatalog::forRecordType('distribution', 'delivery_run');
        $distributionFields = array_keys($distribution['fields']);
        foreach (['route_name', 'driver_name', 'stop_count', 'order_references', 'dispatch_slip_reference', 'collection_reference'] as $field) {
            $this->assertContains($field, $distributionFields);
        }
        $this->assertNotContains('gps_coordinates', $distributionFields);
    }

    #[Test]
    public function contracting_workflow_tracks_administrative_valuations_but_not_ledger_postings(): void
    {
        $contract = IndustryWorkflowCatalog::forRecordType('contracting_projects', 'contract_record');
        $fields = array_keys($contract['fields']);

        foreach (['contract_reference', 'client_reference', 'progress_percent', 'milestone_reference', 'valuation_reference', 'approval_reference'] as $field) {
            $this->assertContains($field, $fields);
        }

        $profile = WorkspaceProfileCatalog::find('contracting.company');
        $this->assertSame('contracting_projects', $profile['workflow_domain']);
        $this->assertContains('project_accounting', $profile['modules']);
    }

    #[Test]
    public function official_specialist_extensions_cover_food_print_hvac_and_catering_records(): void
    {
        $food = IndustryWorkflowCatalog::forRecordType('food_retail', 'food_lot');
        $foodFields = array_keys($food['fields']);
        foreach (['product_reference', 'store_sku', 'supplier_code', 'lot_reference', 'received_on', 'expires_on', 'quantity_received'] as $field) {
            $this->assertContains($field, $foodFields);
        }
        $this->assertFalse($food['fields']['store_sku']['required']);
        $this->assertFalse($food['fields']['supplier_code']['required']);
        $this->assertArrayNotHasKey(
            'store_sku',
            IndustryWorkflowCatalog::reportExportFields('food_retail', 'food_lot'),
        );
        $this->assertArrayNotHasKey(
            'supplier_code',
            IndustryWorkflowCatalog::reportExportFields('food_retail', 'food_lot'),
        );

        $foodBatch = IndustryWorkflowCatalog::forRecordType('food_retail', 'food_batch');
        $this->assertArrayHasKey('store_sku', $foodBatch['fields']);
        $this->assertFalse($foodBatch['fields']['store_sku']['required']);
        $this->assertArrayNotHasKey(
            'store_sku',
            IndustryWorkflowCatalog::reportExportFields('food_retail', 'food_batch'),
        );

        $print = IndustryWorkflowCatalog::forRecordType('print_service', 'print_job');
        $printFields = array_keys($print['fields']);
        foreach (['paper_size', 'page_count', 'copy_count', 'finishing_type', 'file_reference'] as $field) {
            $this->assertContains($field, $printFields);
        }

        $hvac = IndustryWorkflowCatalog::forRecordType('hvac_service', 'service_order');
        $hvacFields = array_keys($hvac['fields']);
        foreach (['equipment_reference', 'serial_number', 'site_location', 'technician_name', 'warranty_reference'] as $field) {
            $this->assertContains($field, $hvacFields);
        }

        $catering = IndustryWorkflowCatalog::forRecordType('catering_service', 'catering_order');
        $cateringFields = array_keys($catering['fields']);
        foreach (['event_date', 'guest_count', 'menu_reference', 'service_location', 'food_safety_check_reference'] as $field) {
            $this->assertContains($field, $cateringFields);
        }

        $measuredGoods = IndustryWorkflowCatalog::forRecordType('retail_trade', 'measured_goods');
        $this->assertContains('measurement_kind', array_keys($measuredGoods['fields']));
        $this->assertContains('measured_quantity', array_keys($measuredGoods['fields']));
    }

    #[Test]
    public function every_selectable_specialty_profile_is_bound_to_a_server_owned_module_and_workflow(): void
    {
        $profiles = WorkspaceProfileCatalog::selectableProfiles();
        $workflowCatalog = IndustryWorkflowCatalog::domains();

        foreach ($profiles as $profileId => $profile) {
            if (! isset($profile['workflow_domain'])) {
                continue;
            }

            $this->assertContains(
                'industry_workflows',
                $profile['modules'],
                $profileId.' must install the workflow module.',
            );
            $this->assertSame(
                'industry_workflows',
                $profile['primary_module'],
                $profileId.' must enter the specialist workflow screen.',
            );
            $this->assertArrayHasKey(
                $profile['workflow_domain'],
                $workflowCatalog,
                $profileId.' must resolve a registered workflow definition.',
            );
        }

        foreach ([
            'commercial.iron',
            'commercial.tile_ceramic',
            'commercial.glass',
            'commercial.paint_tools',
            'commercial.building_materials',
            'commercial.clothing',
            'commercial.bags_shoes',
            'commercial.eyewear',
            'commercial.textile_trade',
            'commercial.cosmetics',
            'commercial.auto_parts',
            'commercial.tire',
            'commercial.battery',
            'commercial.computer_mobile',
            'commercial.home_appliances',
            'commercial.electronics',
            'commercial.watch',
            'commercial.gold_jewelry',
            'commercial.stationery',
            'commercial.bedding',
            'commercial.carpet',
            'commercial.safety_equipment',
            'commercial.haberdashery',
            'commercial.medical_supplies',
            'commercial.trading_company',
        ] as $retailProfile) {
            $this->assertSame(
                'retail_trade',
                $profiles[$retailProfile]['workflow_domain'],
                $retailProfile,
            );
        }

        foreach ([
            'commercial.confectionery',
            'commercial.supermarket',
            'commercial.protein_foods',
            'commercial.produce_market',
        ] as $foodProfile) {
            $this->assertSame('food_retail', $profiles[$foodProfile]['workflow_domain']);
        }

        foreach ([
            'industrial.factory',
            'industrial.workshop',
            'industrial.production_unit',
            'industrial.assembly_unit',
            'industrial.other_manufacturing',
            'industrial.tannery',
        ] as $industrialProfile) {
            $this->assertSame('general_manufacturing', $profiles[$industrialProfile]['workflow_domain']);
        }

        foreach ([
            'contracting.independent',
            'contracting.company',
            'contracting.project_team',
        ] as $contractingProfile) {
            $this->assertSame('contracting_projects', $profiles[$contractingProfile]['workflow_domain']);
        }
    }

    #[Test]
    public function retail_profiles_expose_only_trade_relevant_record_types(): void
    {
        $clothing = IndustryWorkflowCatalog::forProfile(WorkspaceProfileCatalog::find('commercial.clothing'));
        $this->assertSame(['item_specification', 'special_order'], array_keys($clothing['record_types']));

        $autoParts = IndustryWorkflowCatalog::forProfile(WorkspaceProfileCatalog::find('commercial.auto_parts'));
        $this->assertSame(
            ['auto_part', 'item_specification', 'special_order'],
            array_keys($autoParts['record_types']),
        );
        $this->assertArrayNotHasKey('valuable_item', $autoParts['record_types']);

        $jewelry = IndustryWorkflowCatalog::forProfile(WorkspaceProfileCatalog::find('commercial.gold_jewelry'));
        $this->assertSame(['valuable_item'], array_keys($jewelry['record_types']));

        $iron = IndustryWorkflowCatalog::forProfile(WorkspaceProfileCatalog::find('commercial.iron'));
        $this->assertSame(
            ['item_specification', 'measured_goods', 'special_order'],
            array_keys($iron['record_types']),
        );

        $retailProfiles = array_filter(
            WorkspaceProfileCatalog::selectableProfiles(),
            static fn (array $profile): bool => ($profile['workflow_domain'] ?? null) === 'retail_trade',
        );
        $domainRecordTypeCount = count(IndustryWorkflowCatalog::forDomain('retail_trade')['record_types']);
        $this->assertCount(32, $retailProfiles);

        foreach ([
            'commercial.china_crystal' => ['item_specification', 'special_order'],
            'commercial.kitchenware' => ['item_specification', 'special_order'],
            'commercial.baby_goods' => ['item_specification', 'special_order'],
            'commercial.sporting_goods' => ['item_specification', 'special_order'],
            'commercial.handicrafts' => ['item_specification', 'special_order'],
            'commercial.disposable_goods' => ['item_specification', 'special_order'],
            'commercial.animal_feed' => ['item_specification', 'expiry_lot'],
        ] as $profileId => $expectedRecordTypes) {
            $profile = WorkspaceProfileCatalog::find($profileId);
            $this->assertSame('retail_trade', $profile['workflow_domain'], $profileId);
            $this->assertSame(
                $expectedRecordTypes,
                array_keys(IndustryWorkflowCatalog::forProfile($profile)['record_types']),
                $profileId,
            );
        }

        $butcher = WorkspaceProfileCatalog::find('commercial.butcher');
        $this->assertSame('food_retail', $butcher['workflow_domain']);
        $this->assertSame(['food_lot'], array_keys(IndustryWorkflowCatalog::forProfile($butcher)['record_types']));

        foreach ($retailProfiles as $profileId => $profile) {
            $profileRecordTypeCount = count(IndustryWorkflowCatalog::forProfile($profile)['record_types']);
            $this->assertGreaterThan(0, $profileRecordTypeCount, $profileId);
            $this->assertLessThan($domainRecordTypeCount, $profileRecordTypeCount, $profileId.' must not expose the entire shared retail catalogue.');
        }
    }

    #[Test]
    public function official_product_specific_record_types_cover_confectionery_claims_delivery_and_service_packages(): void
    {
        $confectionery = IndustryWorkflowCatalog::forProfile(WorkspaceProfileCatalog::find('commercial.confectionery'));
        $this->assertArrayHasKey('food_batch', $confectionery['record_types']);
        $this->assertContains('manufacturing', WorkspaceProfileCatalog::find('commercial.confectionery')['modules']);

        $supermarket = IndustryWorkflowCatalog::forProfile(WorkspaceProfileCatalog::find('commercial.supermarket'));
        $this->assertArrayNotHasKey('food_batch', $supermarket['record_types']);

        $claim = IndustryWorkflowCatalog::forProfile(WorkspaceProfileCatalog::find('commercial.insurance_agency'));
        $this->assertArrayHasKey('claim_case', $claim['record_types']);
        $this->assertNotContains('claim_amount_approved', array_keys($claim['record_types']['claim_case']['fields']));
        $this->assertNotContains('coverage_calculation', array_keys($claim['record_types']['claim_case']['fields']));

        $distribution = IndustryWorkflowCatalog::forProfile(WorkspaceProfileCatalog::find('commercial.distribution'));
        $this->assertArrayHasKey('delivery_stop', $distribution['record_types']);

        $catering = IndustryWorkflowCatalog::forProfile(WorkspaceProfileCatalog::find('commercial.catering'));
        $this->assertArrayNotHasKey('delivery_stop', $catering['record_types']);

        $salon = IndustryWorkflowCatalog::forProfile(WorkspaceProfileCatalog::find('commercial.hair_salon'));
        $this->assertArrayHasKey('service_package', $salon['record_types']);
        $this->assertContains('inventory', WorkspaceProfileCatalog::find('commercial.hair_salon')['modules']);

        $carWash = IndustryWorkflowCatalog::forProfile(WorkspaceProfileCatalog::find('commercial.car_wash'));
        $this->assertArrayHasKey('wash_membership', $carWash['record_types']);

        $computerMobile = IndustryWorkflowCatalog::forProfile(WorkspaceProfileCatalog::find('commercial.computer_mobile'));
        $this->assertArrayHasKey('assembly_job', $computerMobile['record_types']);
        $this->assertArrayNotHasKey(
            'assembly_job',
            IndustryWorkflowCatalog::forProfile(
                WorkspaceProfileCatalog::find('commercial.home_appliances'),
            )['record_types'],
        );
    }

    #[Test]
    public function additional_reseller_trade_profiles_are_bound_to_safe_shared_workflows(): void
    {
        foreach ([
            'commercial.china_crystal',
            'commercial.kitchenware',
            'commercial.baby_goods',
            'commercial.sporting_goods',
            'commercial.handicrafts',
            'commercial.disposable_goods',
            'commercial.animal_feed',
        ] as $profileId) {
            $profile = WorkspaceProfileCatalog::find($profileId);
            $this->assertNotNull($profile, $profileId);
            $this->assertSame('retail_trade', $profile['workflow_domain'], $profileId);
            $this->assertContains('industry_workflows', $profile['modules'], $profileId);
        }

        $animalFeed = IndustryWorkflowCatalog::forProfile(WorkspaceProfileCatalog::find('commercial.animal_feed'));
        $this->assertSame(['item_specification', 'expiry_lot'], array_keys($animalFeed['record_types']));

        $butcher = WorkspaceProfileCatalog::find('commercial.butcher');
        $this->assertSame('food_retail', $butcher['workflow_domain']);
        $this->assertSame(
            ['food_lot'],
            array_keys(IndustryWorkflowCatalog::forProfile($butcher)['record_types']),
        );

        foreach ([
            'commercial.china_crystal' => 'china_crystal',
            'commercial.kitchenware' => 'kitchenware',
            'commercial.baby_goods' => 'baby_goods',
            'commercial.sporting_goods' => 'sporting_goods',
            'commercial.handicrafts' => 'handicrafts',
            'commercial.disposable_goods' => 'disposable_goods',
            'commercial.animal_feed' => 'animal_feed',
            'commercial.butcher' => 'butcher',
        ] as $profileId => $businessType) {
            $this->assertSame($businessType, WorkspaceProfileCatalog::find($profileId)['business_type']);
            $this->assertArrayHasKey(
                $businessType,
                WorkspaceProfileCatalog::find($profileId) !== null
                    ? OrganizationBusinessType::options()
                    : [],
            );
        }
    }

    #[Test]
    public function delivery_stop_cancellation_is_an_explicit_pre_dispatch_terminal_state(): void
    {
        $distribution = IndustryWorkflowCatalog::forDomain('distribution');
        $stop = $distribution['record_types']['delivery_stop'];

        $this->assertArrayHasKey('cancelled', $stop['statuses']);
        $this->assertContains('cancelled', $stop['transitions']['pending']);
        $this->assertSame([], $stop['transitions']['cancelled']);
        $this->assertNotContains('cancelled', $stop['transitions']['arrived']);
        $this->assertNotContains('cancelled', $stop['transitions']['partially_delivered']);
    }

    #[Test]
    public function unsupported_domain_and_record_type_fail_closed(): void
    {
        try {
            IndustryWorkflowCatalog::forDomain('unregistered_domain');
            $this->fail('Unknown domains must be rejected.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }

        $this->expectException(InvalidArgumentException::class);
        IndustryWorkflowCatalog::forRecordType('sports_facility', 'betting_market');
    }

    #[Test]
    public function every_registered_record_type_has_a_safe_operational_report_allowlist(): void
    {
        foreach (IndustryWorkflowCatalog::domains() as $domainKey => $domain) {
            foreach ($domain['record_types'] as $recordType => $record) {
                $fields = IndustryWorkflowCatalog::reportExportFields($domainKey, $recordType);

                $this->assertNotEmpty(
                    $fields,
                    'Missing operational report allowlist for '.$domainKey.'/'.$recordType,
                );

                foreach (array_keys($fields) as $fieldKey) {
                    $this->assertArrayHasKey($fieldKey, $record['fields']);
                    $this->assertNotContains(
                        $record['fields'][$fieldKey]['type'],
                        ['textarea', 'richtext', 'file'],
                        'Unsafe report field '.$domainKey.'/'.$recordType.'/'.$fieldKey,
                    );
                }
            }
        }
    }

}
