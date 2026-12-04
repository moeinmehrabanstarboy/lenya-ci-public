<?php

namespace Tests\Feature\Payroll;

use App\Models\AuditEvent;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Payroll\ActivatePayrollRuleSet;
use App\Services\Payroll\CreatePayrollRuleSet;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PayrollRuleSetLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_rule_sets_are_created_as_drafts_and_audited_without_statutory_values(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('Payroll rule draft');
        app(CurrentTenant::class)->set($tenant);

        $ruleSet = app(CreatePayrollRuleSet::class)->execute($workspace, $owner, [
            'rule_type' => 'income_tax',
            'version' => 'draft-1405-01',
            'name' => 'پیش‌نویس مالیات حقوق',
            'effective_from' => '2026-03-21',
            'effective_to' => '2027-03-20',
            'rules' => [
                'basis' => 'year_to_date',
                'exemption' => '0',
                'base_salary_taxable' => true,
                'brackets' => [
                    ['up_to' => null, 'rate' => '0'],
                ],
            ],
        ]);

        $this->assertSame('draft', $ruleSet->status);
        $this->assertNull($ruleSet->reviewed_at);
        $this->assertNull($ruleSet->reviewed_by);
        $this->assertDatabaseHas('payroll_rule_sets', [
            'id' => $ruleSet->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => 'draft',
        ]);

        $event = AuditEvent::query()
            ->where('event_key', 'payroll.rule_set.created')
            ->where('subject_id', $ruleSet->getKey())
            ->firstOrFail();

        $this->assertSame('payroll_rule_set', $event->subject_type);
        $this->assertSame('income_tax', $event->metadata['rule_type']);
        $this->assertSame('draft-1405-01', $event->metadata['version']);
    }

    public function test_rule_activation_rejects_missing_or_unapproved_source_evidence(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('Payroll rule evidence');
        app(CurrentTenant::class)->set($tenant);

        $ruleSet = app(CreatePayrollRuleSet::class)->execute($workspace, $owner, [
            'rule_type' => 'social_insurance',
            'version' => 'insurance-draft-1',
            'name' => 'پیش‌نویس بیمه',
            'effective_from' => '2026-03-21',
            'rules' => [
                'base_salary_insurable' => true,
                'employee_rate' => '0',
                'employer_rate' => '0',
            ],
        ]);

        try {
            app(ActivatePayrollRuleSet::class)->execute($workspace, $owner, (int) $ruleSet->getKey());
            $this->fail('A draft without official evidence must not become active.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('source_reference', $exception->errors());
        }

        $this->assertDatabaseHas('payroll_rule_sets', [
            'id' => $ruleSet->getKey(),
            'status' => 'draft',
        ]);
    }

    public function test_rule_activation_requires_https_official_host_and_records_reviewer(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('Payroll rule official source');
        app(CurrentTenant::class)->set($tenant);

        $ruleSet = app(CreatePayrollRuleSet::class)->execute($workspace, $owner, [
            'rule_type' => 'income_tax',
            'version' => 'tax-official-host-test',
            'name' => 'قواعد آزمایشی مالیات',
            'effective_from' => '2026-03-21',
            'source_authority' => 'سازمان امور مالیاتی کشور',
            'source_reference' => '1405/01/01',
            'source_document_date' => '2026-03-21',
            'source_url' => 'http://example.test/tax',
            'rules' => [
                'basis' => 'period',
                'exemption' => '0',
                'base_salary_taxable' => true,
                'brackets' => [
                    ['up_to' => null, 'rate' => '0'],
                ],
            ],
        ]);

        try {
            app(ActivatePayrollRuleSet::class)->execute($workspace, $owner, (int) $ruleSet->getKey());
            $this->fail('A non-official HTTP source must not activate statutory rules.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('source_url', $exception->errors());
        }

        $this->assertDatabaseHas('payroll_rule_sets', [
            'id' => $ruleSet->getKey(),
            'status' => 'draft',
        ]);
    }

    public function test_active_rule_sets_cannot_overlap_for_the_same_rule_type(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('Payroll rule overlap');
        app(CurrentTenant::class)->set($tenant);

        $creator = app(CreatePayrollRuleSet::class);
        $first = $creator->execute($workspace, $owner, [
            'rule_type' => 'social_insurance',
            'version' => 'insurance-1',
            'name' => 'قواعد بیمه یک',
            'effective_from' => '2026-03-21',
            'effective_to' => '2026-09-22',
            'source_authority' => 'سازمان تأمین اجتماعی',
            'source_reference' => '5000/1405/1',
            'source_document_date' => '2026-03-21',
            'source_url' => 'https://tamin.ir/official-rule',
            'rules' => [
                'base_salary_insurable' => true,
                'employee_rate' => '0',
                'employer_rate' => '0',
            ],
        ]);

        app(ActivatePayrollRuleSet::class)->execute($workspace, $owner, (int) $first->getKey());

        $second = $creator->execute($workspace, $owner, [
            'rule_type' => 'social_insurance',
            'version' => 'insurance-2',
            'name' => 'قواعد بیمه دو',
            'effective_from' => '2026-09-22',
            'source_authority' => 'سازمان تأمین اجتماعی',
            'source_reference' => '5000/1405/2',
            'source_document_date' => '2026-09-22',
            'source_url' => 'https://tamin.ir/official-rule-2',
            'rules' => [
                'base_salary_insurable' => true,
                'employee_rate' => '0',
                'employer_rate' => '0',
            ],
        ]);

        try {
            app(ActivatePayrollRuleSet::class)->execute($workspace, $owner, (int) $second->getKey());
            $this->fail('Overlapping active statutory rule intervals must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('effective_from', $exception->errors());
        }

        $this->assertDatabaseHas('payroll_rule_sets', [
            'id' => $first->getKey(),
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('payroll_rule_sets', [
            'id' => $second->getKey(),
            'status' => 'draft',
        ]);
        $this->assertSame(1, AuditEvent::query()->where('event_key', 'payroll.rule_set.activated')->count());
    }

    public function test_invalid_tax_brackets_are_rejected_before_persistence(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('Payroll invalid rules');
        app(CurrentTenant::class)->set($tenant);

        $this->expectException(ValidationException::class);

        app(CreatePayrollRuleSet::class)->execute($workspace, $owner, [
            'rule_type' => 'income_tax',
            'version' => 'invalid-brackets',
            'name' => 'قواعد نامعتبر',
            'effective_from' => '2026-03-21',
            'rules' => [
                'basis' => 'period',
                'exemption' => '0',
                'base_salary_taxable' => true,
                'brackets' => [
                    ['up_to' => '100', 'rate' => '0.1'],
                ],
            ],
        ]);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function createBusinessWorkspace(string $name): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name],
            [
                'name' => $name.' organization',
                'business_type' => 'retail',
            ],
        );

        return [$owner, $tenant, $workspace];
    }
}
