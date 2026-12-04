<?php

namespace App\Services\Payroll;

use App\Models\PayrollRuleSet;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class CreatePayrollRuleSet
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly PayrollAuthorization $authorization,
        private readonly PayrollRuleSetRules $ruleValidator,
        private readonly RecordAuditEvent $audit,
    ) {}

    /**
     * Every new statutory rule is deliberately created as Draft.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(Workspace $workspace, User $actor, array $data): PayrollRuleSet
    {
        $validated = Validator::make($data, [
            'rule_type' => ['required', 'string', 'in:income_tax,social_insurance'],
            'version' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9._-]+$/'],
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
            'source_authority' => ['nullable', 'string', 'max:160'],
            'source_reference' => ['nullable', 'string', 'max:160'],
            'source_url' => ['nullable', 'url', 'max:2000'],
            'source_document_date' => ['nullable', 'date_format:Y-m-d'],
            'rules' => ['required', 'array'],
        ])->validate();

        $ruleType = (string) $validated['rule_type'];
        $rules = $this->ruleValidator->validate($ruleType, $validated['rules']);
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspace, $actor, $validated, $rules, $ruleType, $tenant): PayrollRuleSet {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertBranchAccess(
                $lockedWorkspace,
                $actor,
                'payroll.manage',
                null,
                true,
            );

            $versionExists = PayrollRuleSet::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('rule_type', $ruleType)
                ->where('version', $validated['version'])
                ->exists();

            if ($versionExists) {
                throw ValidationException::withMessages([
                    'version' => 'این نسخه از قواعد در فضای کاری قبلاً ثبت شده است.',
                ]);
            }

            $ruleSet = PayrollRuleSet::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'rule_type' => $ruleType,
                'version' => trim($validated['version']),
                'name' => trim($validated['name']),
                'effective_from' => $validated['effective_from'],
                'effective_to' => $validated['effective_to'] ?? null,
                'source_authority' => isset($validated['source_authority'])
                    ? trim($validated['source_authority'])
                    : null,
                'source_reference' => isset($validated['source_reference'])
                    ? trim($validated['source_reference'])
                    : null,
                'source_url' => isset($validated['source_url'])
                    ? trim($validated['source_url'])
                    : null,
                'source_document_date' => $validated['source_document_date'] ?? null,
                'rules' => $rules,
                'status' => 'draft',
                'created_by' => $actor->getKey(),
            ]);

            $this->audit->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'payroll.rule_set.created',
                (int) $ruleSet->getKey(),
                [
                    'rule_type' => $ruleType,
                    'version' => $ruleSet->version,
                    'effective_from' => $ruleSet->effective_from->toDateString(),
                    'effective_to' => $ruleSet->effective_to?->toDateString(),
                ],
            );

            return $ruleSet;
        });
    }
}
