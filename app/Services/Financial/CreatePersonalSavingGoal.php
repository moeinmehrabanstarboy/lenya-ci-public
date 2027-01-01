<?php

namespace App\Services\Financial;

use App\Models\FinancialAccount;
use App\Models\PersonalSavingGoal;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\PlatformIntelligence\RecordPlatformIntelligenceEvent;
use App\Support\Financial\DecimalAmount;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreatePersonalSavingGoal
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
    ) {
    }

    public function execute(Workspace $workspace, User $actor, array $data): PersonalSavingGoal
    {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($tenant, $workspace, $actor, $data): PersonalSavingGoal {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->where('type', 'personal')
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);

            $amountInput = $data['target_amount'] ?? null;

            if (! is_string($amountInput) && ! is_int($amountInput)) {
                throw ValidationException::withMessages([
                    'target_amount' => 'مبلغ هدف باید به‌صورت مقدار ده‌دهی دقیق ارسال شود.',
                ]);
            }

            $amount = trim((string) $amountInput);
            if (
                ! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', $amount)
                || ! preg_match('/[1-9]/', $amount)
            ) {
                throw ValidationException::withMessages([
                    'target_amount' => 'مبلغ هدف باید بزرگ‌تر از صفر و حداکثر با چهار رقم اعشار باشد.',
                ]);
            }

            $amount = DecimalAmount::format($amount);

            $account = FinancialAccount::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('is_active', true)
                ->whereKey((int) $data['financial_account_id'])
                ->lockForUpdate()
                ->first();

            if (! $account || $account->branch_id !== null) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'برای هدف شخصی باید یک حساب فعال و بدون محدودیت شعبه انتخاب کنید.',
                ]);
            }

            if (PersonalSavingGoal::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('financial_account_id', $account->getKey())
                ->exists()) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'این حساب قبلاً به یک هدف پس‌انداز اختصاص داده شده است.',
                ]);
            }

            $goal = PersonalSavingGoal::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'financial_account_id' => $account->getKey(),
                'created_by' => $actor->getKey(),
                'name' => trim($data['name']),
                'target_amount' => $amount,
                'target_date' => $data['target_date'] ?? null,
                'is_active' => true,
            ]);

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'financial.saving_goal.created',
                (int) $goal->getKey(),
                ['currency' => $account->currency, 'has_target_date' => $goal->target_date !== null],
            );

            app(RecordPlatformIntelligenceEvent::class)->record(
                eventName: 'feature.used',
                userId: (int) $actor->getKey(),
                tenantId: (int) $tenant->getKey(),
                workspaceId: (int) $lockedWorkspace->getKey(),
                module: 'personal-finance',
                properties: ['feature_key' => 'personal-finance.saving-goal.create'],
            );

            return $goal;
        });
    }
}
