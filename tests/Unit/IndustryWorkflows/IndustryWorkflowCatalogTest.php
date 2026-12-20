<?php

namespace Tests\Unit\IndustryWorkflows;

use App\Support\IndustryWorkflows\IndustryWorkflowCatalog;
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
                ['vehicle_plate' => '12A345'],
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
}
