<?php

namespace App\Services\Payroll;

use App\Models\PayrollRuleSet;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ResolveActivePayrollRules
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly PayrollAuthorization $authorization,
    ) {}

    /**
     * @return array{
     *   tax_rule_set: PayrollRuleSet,
     *   insurance_rule_set: PayrollRuleSet,
     *   tax_rules: array<string, mixed>,
     *   insurance_rules: array<string, mixed>
     * }
     */
    public function execute(Workspace $workspace, User $actor, string $effectiveDate, ?int $branchId = null): array
    {
        $validated = Validator::make(
            ['effective_date' => $effectiveDate],
            ['effective_date' => ['required', 'date_format:Y-m-d']],
        )->validate();

        $tenant = $this->currentTenant->require();
        $this->authorization->assertBranchAccess(
            $workspace,
            $actor,
            'payroll.manage',
            $branchId,
            false,
        );

        $ruleSets = PayrollRuleSet::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->whereDate('effective_from', '<=', $validated['effective_date'])
            ->where(function ($query) use ($validated): void {
                $query->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $validated['effective_date']);
            })
            ->whereIn('rule_type', ['income_tax', 'social_insurance'])
            ->orderBy('rule_type')
            ->get();

        $taxRuleSets = $ruleSets->where('rule_type', 'income_tax')->values();
        $insuranceRuleSets = $ruleSets->where('rule_type', 'social_insurance')->values();

        if ($taxRuleSets->count() !== 1 || $insuranceRuleSets->count() !== 1) {
            throw ValidationException::withMessages([
                'rules' => 'برای تاریخ موردنظر دقیقاً یک نسخه فعال مالیات و یک نسخه فعال بیمه لازم است.',
            ]);
        }

        $taxRuleSet = $taxRuleSets->first();
        $insuranceRuleSet = $insuranceRuleSets->first();

        return [
            'tax_rule_set' => $taxRuleSet,
            'insurance_rule_set' => $insuranceRuleSet,
            'tax_rules' => $taxRuleSet->rules ?? [],
            'insurance_rules' => $insuranceRuleSet->rules ?? [],
        ];
    }
}
