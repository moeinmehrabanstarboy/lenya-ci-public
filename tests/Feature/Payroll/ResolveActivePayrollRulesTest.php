<?php

namespace Tests\Feature\Payroll;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Payroll\ActivatePayrollRuleSet;
use App\Services\Payroll\CreatePayrollRuleSet;
use App\Services\Payroll\ResolveActivePayrollRules;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class ResolveActivePayrollRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_exactly_one_active_tax_and_insurance_set_is_resolved_for_the_date(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('Resolve active rules');
        app(CurrentTenant::class)->set($tenant);

        $creator = app(CreatePayrollRuleSet::class);
        $activate = app(ActivatePayrollRuleSet::class);
        $reviewer = $this->createIndependentReviewer($tenant, $workspace);

        $tax = $creator->execute($workspace, $owner, [
            'rule_type' => 'income_tax',
            'version' => 'tax-resolve-1',
            'name' => 'Tax resolver fixture',
            'effective_from' => '2026-03-21',
            'source_authority' => 'Tax Administration',
            'source_reference' => '1405/01/01',
            'source_document_date' => '2026-03-21',
            'source_url' => 'https://tax.gov.ir/rule-document',
            'rules' => [
                'basis' => 'year_to_date',
                'exemption' => '0',
                'base_salary_taxable' => true,
                'brackets' => [
                    ['up_to' => null, 'rate' => '0'],
                ],
            ],
        ]);

        $insurance = $creator->execute($workspace, $owner, [
            'rule_type' => 'social_insurance',
            'version' => 'insurance-resolve-1',
            'name' => 'Insurance resolver fixture',
            'effective_from' => '2026-03-21',
            'source_authority' => 'Social Security Organization',
            'source_reference' => '5000/1405/01',
            'source_document_date' => '2026-03-21',
            'source_url' => 'https://tamin.ir/rule-document',
            'rules' => [
                'base_salary_insurable' => true,
                'employee_rate' => '0',
                'employer_rate' => '0',
            ],
        ]);

        $activate->execute($workspace, $reviewer, (int) $tax->getKey());
        $activate->execute($workspace, $reviewer, (int) $insurance->getKey());

        $resolved = app(ResolveActivePayrollRules::class)->execute(
            $workspace,
            $owner,
            '2026-04-01',
        );

        $this->assertSame($tax->getKey(), $resolved['tax_rule_set']->getKey());
        $this->assertSame($insurance->getKey(), $resolved['insurance_rule_set']->getKey());
        $this->assertSame('year_to_date', $resolved['tax_rules']['basis']);
        $this->assertTrue($resolved['insurance_rules']['base_salary_insurable']);
    }

    public function test_resolver_rejects_dates_without_a_complete_active_rule_pair(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('Resolve missing rules');
        app(CurrentTenant::class)->set($tenant);

        $this->expectException(ValidationException::class);

        app(ResolveActivePayrollRules::class)->execute(
            $workspace,
            $owner,
            '2026-04-01',
        );
    }

    public function test_active_rule_set_is_immutable_after_approval(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('Immutable active rules');
        app(CurrentTenant::class)->set($tenant);

        $ruleSet = app(CreatePayrollRuleSet::class)->execute($workspace, $owner, [
            'rule_type' => 'social_insurance',
            'version' => 'insurance-immutable',
            'name' => 'Immutable test',
            'effective_from' => '2026-03-21',
            'source_authority' => 'Social Security Organization',
            'source_reference' => '5000/1405/03',
            'source_document_date' => '2026-03-21',
            'source_url' => 'https://tamin.ir/rule-document',
            'rules' => [
                'base_salary_insurable' => true,
                'employee_rate' => '0',
                'employer_rate' => '0',
            ],
        ]);

        $reviewer = $this->createIndependentReviewer($tenant, $workspace);
        $active = app(ActivatePayrollRuleSet::class)->execute(
            $workspace,
            $reviewer,
            (int) $ruleSet->getKey(),
        );

        $this->expectException(LogicException::class);
        $active->name = 'Tampered after approval';
        $active->save();
    }

    private function createIndependentReviewer(Tenant $tenant, Workspace $workspace): User
    {
        $reviewer = User::factory()->create();
        $tenant->users()->attach($reviewer->getKey(), ['role' => 'member']);
        $workspace->users()->attach($reviewer->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'owner',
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
