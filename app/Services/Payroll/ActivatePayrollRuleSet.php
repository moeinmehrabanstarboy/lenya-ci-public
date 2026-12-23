<?php

namespace App\Services\Payroll;

use App\Models\PayrollRuleSet;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ActivatePayrollRuleSet
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly PayrollAuthorization $authorization,
        private readonly PayrollRuleSetRules $ruleValidator,
        private readonly RecordAuditEvent $audit,
    ) {}

    public function execute(Workspace $workspace, User $actor, int $ruleSetId): PayrollRuleSet
    {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspace, $actor, $ruleSetId, $tenant): PayrollRuleSet {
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

            $ruleSet = PayrollRuleSet::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($ruleSetId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($ruleSet->status !== 'draft') {
                throw ValidationException::withMessages([
                    'rule_set' => 'فقط مجموعه قواعد پیش‌نویس قابل فعال‌سازی است.',
                ]);
            }

            if ((int) $ruleSet->created_by === (int) $actor->getKey()) {
                throw ValidationException::withMessages([
                    'reviewed_by' => 'سازنده مجموعه قواعد نمی‌تواند همان نسخه را فعال کند؛ تأییدکننده مستقل انتخاب کنید.',
                ]);
            }

            // Statutory rules require approval by a separate Tenant owner.
            // Their Workspace role may be admin; Workspace ownership itself is
            // reserved for the single, explicit ownership-transfer lifecycle.
            $isTenantOwner = DB::table('tenant_user as membership')
                ->join('users', 'users.id', '=', 'membership.user_id')
                ->where('membership.tenant_id', $tenant->getKey())
                ->where('membership.user_id', $actor->getKey())
                ->where('membership.status', 'active')
                ->where('membership.role', 'owner')
                ->whereNull('users.disabled_at')
                ->exists();

            if (! $isTenantOwner) {
                throw ValidationException::withMessages([
                    'reviewed_by' => 'فعال‌سازی قواعد قانونی فقط با تأیید مستقل یک مالک فعال Tenant مجاز است.',
                ]);
            }

            $this->ruleValidator->validate((string) $ruleSet->rule_type, $ruleSet->rules ?? []);

            $authority = trim((string) $ruleSet->source_authority);
            $reference = trim((string) $ruleSet->source_reference);
            $sourceUrl = trim((string) $ruleSet->source_url);
            $documentDate = $ruleSet->source_document_date?->toDateString();

            if ($authority === '' || $reference === '' || $documentDate === '' || $sourceUrl === '') {
                throw ValidationException::withMessages([
                    'source_reference' => 'برای فعال‌سازی، مرجع صادرکننده، شماره سند، تاریخ سند و نشانی رسمی الزامی است.',
                ]);
            }

            if (preg_match('/^[A-Za-z0-9._\/-]{2,160}$/', $reference) !== 1) {
                throw ValidationException::withMessages([
                    'source_reference' => 'شناسه یا شماره سند مرجع معتبر نیست.',
                ]);
            }

            $parts = parse_url($sourceUrl);
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));
            $allowedHosts = config('payroll.official_rule_source_hosts.'.((string) $ruleSet->rule_type), []);

            if ($scheme !== 'https'
                || $host === ''
                || ! is_array($allowedHosts)
                || ! in_array($host, $allowedHosts, true)
                || (isset($parts['port']) && (int) $parts['port'] !== 443)
                || isset($parts['user'])
                || isset($parts['pass'])) {
                throw ValidationException::withMessages([
                    'source_url' => 'نشانی سند باید HTTPS و متعلق به دامنه رسمی مجاز همان مرجع باشد.',
                ]);
            }

            if ($ruleSet->effective_to !== null
                && $ruleSet->effective_to->lt($ruleSet->effective_from)) {
                throw ValidationException::withMessages([
                    'effective_to' => 'پایان اعتبار نمی‌تواند پیش از آغاز اعتبار باشد.',
                ]);
            }

            $overlap = PayrollRuleSet::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('rule_type', $ruleSet->rule_type)
                ->where('status', 'active')
                ->whereDate('effective_from', '<=', $ruleSet->effective_to?->toDateString() ?? '9999-12-31')
                ->where(function ($query) use ($ruleSet): void {
                    $query->whereNull('effective_to')
                        ->orWhereDate('effective_to', '>=', $ruleSet->effective_from->toDateString());
                })
                ->exists();

            if ($overlap) {
                throw ValidationException::withMessages([
                    'effective_from' => 'بازه اعتبار این نسخه با یک مجموعه قواعد فعال هم‌پوشانی دارد.',
                ]);
            }

            $ruleSet->forceFill([
                'status' => 'active',
                'reviewed_by' => $actor->getKey(),
                'reviewed_at' => now(),
            ])->save();

            $this->audit->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'payroll.rule_set.activated',
                (int) $ruleSet->getKey(),
                [
                    'rule_type' => (string) $ruleSet->rule_type,
                    'version' => (string) $ruleSet->version,
                    'source_authority' => $authority,
                    'source_reference' => $reference,
                    'effective_from' => $ruleSet->effective_from->toDateString(),
                    'effective_to' => $ruleSet->effective_to?->toDateString(),
                ],
            );

            return $ruleSet->refresh();
        });
    }
}
