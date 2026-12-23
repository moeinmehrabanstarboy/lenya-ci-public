<?php

namespace Tests\Feature\Payroll;

use App\Models\AuditEvent;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Payroll\ActivatePayrollRuleSet;
use App\Services\Payroll\CreatePayrollRuleSet;
use App\Services\Payroll\PayrollRuleSetRules;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

        $reviewer = $this->createIndependentReviewer($tenant, $workspace);

        try {
            app(ActivatePayrollRuleSet::class)->execute($workspace, $reviewer, (int) $ruleSet->getKey());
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

        $reviewer = $this->createIndependentReviewer($tenant, $workspace);

        try {
            app(ActivatePayrollRuleSet::class)->execute($workspace, $reviewer, (int) $ruleSet->getKey());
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
        $reviewer = $this->createIndependentReviewer($tenant, $workspace);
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

        app(ActivatePayrollRuleSet::class)->execute($workspace, $reviewer, (int) $first->getKey());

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
            app(ActivatePayrollRuleSet::class)->execute($workspace, $reviewer, (int) $second->getKey());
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

    public function test_database_rejects_direct_activation_without_review_evidence_or_active_inserts(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('Payroll database rule insert guard');
        app(CurrentTenant::class)->set($tenant);

        $draft = app(CreatePayrollRuleSet::class)->execute($workspace, $owner, [
            'rule_type' => 'social_insurance',
            'version' => 'database-draft-transition',
            'name' => 'قواعد پیش‌نویس بیمه',
            'effective_from' => '2026-03-21',
            'rules' => [
                'base_salary_insurable' => true,
                'employee_rate' => '0',
                'employer_rate' => '0',
            ],
        ]);

        try {
            DB::table('payroll_rule_sets')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $draft->getKey())
                ->update(['status' => 'active']);
            $this->fail('A draft cannot be activated by a raw database write without reviewer and official source evidence.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('review', strtolower($exception->getMessage()));
        }

        $this->assertDatabaseHas('payroll_rule_sets', [
            'id' => $draft->getKey(),
            'status' => 'draft',
            'reviewed_by' => null,
        ]);

        try {
            DB::table('payroll_rule_sets')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $draft->getKey())
                ->update([
                    'status' => 'active',
                    'source_authority' => 'سازمان تأمین اجتماعی',
                    'source_reference' => 'PAYROLL-DIRECT-REVIEW',
                    'source_url' => 'https://tamin.ir/official-rule',
                    'source_document_date' => '2026-03-21',
                    'reviewed_by' => $owner->getKey(),
                    'reviewed_at' => now(),
                ]);
            $this->fail('A raw database transition must not allow the creator to self-approve statutory rules.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('independent reviewer', strtolower($exception->getMessage()));
        }

        try {
            DB::table('payroll_rule_sets')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'rule_type' => 'income_tax',
                'version' => 'database-direct-active-insert',
                'name' => 'ثبت مستقیم نسخه فعال',
                'effective_from' => '2026-03-21',
                'source_authority' => 'Official authority',
                'source_reference' => 'OFFICIAL-1',
                'source_url' => 'https://tax.gov.ir/official-rule',
                'source_document_date' => '2026-03-21',
                'rules' => json_encode([
                    'basis' => 'period',
                    'exemption' => '0',
                    'base_salary_taxable' => true,
                    'brackets' => [['up_to' => null, 'rate' => '0']],
                ], JSON_THROW_ON_ERROR),
                'status' => 'active',
                'reviewed_by' => $owner->getKey(),
                'reviewed_at' => now(),
                'created_by' => $owner->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('Statutory rule sets must be inserted as drafts even if a raw writer supplies active status.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('draft', strtolower($exception->getMessage()));
        }

        $this->assertDatabaseMissing('payroll_rule_sets', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'version' => 'database-direct-active-insert',
        ]);
    }

    public function test_database_prevents_raw_updates_and_deletes_of_active_rule_sets(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('Payroll database rule immutability');
        app(CurrentTenant::class)->set($tenant);

        $ruleSet = app(CreatePayrollRuleSet::class)->execute($workspace, $owner, [
            'rule_type' => 'social_insurance',
            'version' => 'database-immutable-active',
            'name' => 'قواعد بیمه فعال',
            'effective_from' => '2026-03-21',
            'source_authority' => 'سازمان تأمین اجتماعی',
            'source_reference' => '5000/1405/database',
            'source_document_date' => '2026-03-21',
            'source_url' => 'https://tamin.ir/official-rule',
            'rules' => [
                'base_salary_insurable' => true,
                'employee_rate' => '0',
                'employer_rate' => '0',
            ],
        ]);

        $reviewer = $this->createIndependentReviewer($tenant, $workspace);
        $active = app(ActivatePayrollRuleSet::class)->execute($workspace, $reviewer, (int) $ruleSet->getKey());
        $this->assertSame('active', $active->status);

        try {
            DB::table('payroll_rule_sets')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $ruleSet->getKey())
                ->update(['name' => 'تغییر غیرمجاز مستقیم']);
            $this->fail('An active statutory rule set must not be changed by a raw database update.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('immutable', strtolower($exception->getMessage()));
        }

        try {
            DB::table('payroll_rule_sets')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $ruleSet->getKey())
                ->delete();
            $this->fail('An active statutory rule set must not be deleted by a raw database write.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('immutable', strtolower($exception->getMessage()));
        }

        $this->assertDatabaseHas('payroll_rule_sets', [
            'id' => $ruleSet->getKey(),
            'status' => 'active',
            'name' => 'قواعد بیمه فعال',
        ]);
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

    public function test_income_tax_rules_reject_unsupported_top_level_fields(): void
    {
        $this->expectException(ValidationException::class);

        app(PayrollRuleSetRules::class)->validate('income_tax', [
            'basis' => 'period',
            'exemption' => '0',
            'base_salary_taxable' => true,
            'brackets' => [
                ['up_to' => null, 'rate' => '0'],
            ],
            'unreviewed_special_rate' => '0.5',
        ]);
    }

    public function test_income_tax_brackets_reject_unsupported_fields(): void
    {
        $this->expectException(ValidationException::class);

        app(PayrollRuleSetRules::class)->validate('income_tax', [
            'basis' => 'period',
            'exemption' => '0',
            'base_salary_taxable' => true,
            'brackets' => [
                [
                    'up_to' => null,
                    'rate' => '0',
                    'employee_category' => 'unverified',
                ],
            ],
        ]);
    }

    public function test_social_insurance_rules_reject_unsupported_fields(): void
    {
        $this->expectException(ValidationException::class);

        app(PayrollRuleSetRules::class)->validate('social_insurance', [
            'base_salary_insurable' => true,
            'employee_rate' => '0',
            'employer_rate' => '0',
            'overtime_exemption' => true,
        ]);
    }

    public function test_workspace_admin_cannot_activate_statutory_rules_without_owner_approval(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('Payroll owner-only statutory review');
        app(CurrentTenant::class)->set($tenant);

        $ruleSet = app(CreatePayrollRuleSet::class)->execute($workspace, $owner, [
            'rule_type' => 'social_insurance',
            'version' => 'insurance-owner-only-review-denied',
            'name' => 'قواعد بیمه نیازمند تأیید مالک',
            'effective_from' => '2026-03-21',
            'source_authority' => 'سازمان تأمین اجتماعی',
            'source_reference' => 'PAYROLL-OWNER-ONLY-DENIED',
            'source_document_date' => '2026-03-21',
            'source_url' => 'https://tamin.ir/official-rule',
            'rules' => [
                'base_salary_insurable' => true,
                'employee_rate' => '0',
                'employer_rate' => '0',
            ],
        ]);

        $admin = $this->createIndependentReviewer($tenant, $workspace, 'member', 'admin');

        try {
            app(ActivatePayrollRuleSet::class)->execute($workspace, $admin, (int) $ruleSet->getKey());
            $this->fail('A workspace admin must not activate statutory rules without owner approval.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('reviewed_by', $exception->errors());
        }

        $this->assertDatabaseHas('payroll_rule_sets', [
            'id' => $ruleSet->getKey(),
            'status' => 'draft',
            'reviewed_by' => null,
        ]);
    }

    public function test_rule_creator_cannot_activate_own_statutory_rules(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('Payroll self approval prevention');
        app(CurrentTenant::class)->set($tenant);

        $ruleSet = app(CreatePayrollRuleSet::class)->execute($workspace, $owner, [
            'rule_type' => 'social_insurance',
            'version' => 'insurance-self-review-denied',
            'name' => 'قواعد بیمه نیازمند بررسی مستقل',
            'effective_from' => '2026-03-21',
            'source_authority' => 'سازمان تأمین اجتماعی',
            'source_reference' => 'PAYROLL-SELF-REVIEW',
            'source_document_date' => '2026-03-21',
            'source_url' => 'https://tamin.ir/official-rule',
            'rules' => [
                'base_salary_insurable' => true,
                'employee_rate' => '0',
                'employer_rate' => '0',
            ],
        ]);

        try {
            app(ActivatePayrollRuleSet::class)->execute($workspace, $owner, (int) $ruleSet->getKey());
            $this->fail('The rule creator must not activate their own statutory rule set.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('reviewed_by', $exception->errors());
        }

        $this->assertDatabaseHas('payroll_rule_sets', [
            'id' => $ruleSet->getKey(),
            'status' => 'draft',
            'reviewed_by' => null,
        ]);
    }

    private function createIndependentReviewer(
        Tenant $tenant,
        Workspace $workspace,
        string $tenantRole = 'owner',
        string $workspaceRole = 'admin',
    ): User {
        $reviewer = User::factory()->create();
        $tenant->users()->attach($reviewer->getKey(), ['role' => $tenantRole]);
        $workspace->users()->attach($reviewer->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => $workspaceRole,
            'status' => 'active',
        ]);

        return $reviewer;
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
