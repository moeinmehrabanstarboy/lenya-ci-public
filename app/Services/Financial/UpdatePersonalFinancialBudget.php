<?php

namespace App\Services\Financial;

use App\Models\FinancialBudget;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Financial\DecimalAmount;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdatePersonalFinancialBudget
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
    ) {}

    public static function revisionFingerprint(FinancialBudget $budget): string
    {
        return hash('sha256', json_encode([
            'id' => (int) $budget->getKey(),
            'tenant_id' => (int) $budget->tenant_id,
            'workspace_id' => (int) $budget->workspace_id,
            'branch_id' => $budget->branch_id === null ? null : (int) $budget->branch_id,
            'category_id' => (int) $budget->category_id,
            'name' => (string) $budget->name,
            'target_amount' => DecimalAmount::format((string) $budget->target_amount),
            'currency' => (string) $budget->currency,
            'starts_on' => $budget->starts_on?->toDateString(),
            'ends_on' => $budget->ends_on?->toDateString(),
            'is_active' => (bool) $budget->is_active,
            'updated_at' => $budget->updated_at?->toIso8601String(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    public function execute(
        Workspace $workspace,
        FinancialBudget $budget,
        User $actor,
        string $expectedRevision,
        string $name,
        string $targetAmount,
    ): FinancialBudget {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($tenant, $workspace, $budget, $actor, $expectedRevision, $name, $targetAmount): FinancialBudget {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('personal_tenant_id', $tenant->getKey())
                ->where('type', 'personal')
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);

            if (preg_match('/^[a-f0-9]{64}$/D', $expectedRevision) !== 1) {
                throw ValidationException::withMessages(['expected_revision' => 'نسخه بودجه معتبر نیست.']);
            }

            $lockedBudget = FinancialBudget::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereNull('branch_id')
                ->whereKey($budget->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! hash_equals(self::revisionFingerprint($lockedBudget), $expectedRevision)) {
                throw ValidationException::withMessages([
                    'expected_revision' => 'بودجه پس از پیش‌نمایش تغییر کرده است؛ فهرست را تازه‌سازی و پیش‌نمایش جدید بسازید.',
                ]);
            }

            $name = trim($name);
            if ($name === '' || mb_strlen($name, 'UTF-8') > 120) {
                throw ValidationException::withMessages(['name' => 'نام بودجه باید بین ۱ تا ۱۲۰ نویسه باشد.']);
            }

            if (preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/D', $targetAmount) !== 1
                || ! preg_match('/[1-9]/', $targetAmount)) {
                throw ValidationException::withMessages(['target_amount' => 'سقف بودجه باید بیشتر از صفر و حداکثر با چهار رقم اعشار باشد.']);
            }

            $targetAmount = DecimalAmount::format($targetAmount);
            if ((string) $lockedBudget->name === $name
                && DecimalAmount::format((string) $lockedBudget->target_amount) === $targetAmount) {
                throw ValidationException::withMessages(['target_amount' => 'هیچ تغییری در بودجه درخواست نشده است.']);
            }

            $lockedBudget->update([
                'name' => $name,
                'target_amount' => $targetAmount,
            ]);

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'financial.budget.updated',
                (int) $lockedBudget->getKey(),
                ['changed_fields' => ['name', 'target_amount']],
            );

            return $lockedBudget->refresh();
        });
    }
}
