<?php

namespace App\Services\Financial;

use App\Models\PersonalSavingGoal;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Financial\DecimalAmount;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdatePersonalSavingGoal
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
    ) {}

    public static function revisionFingerprint(PersonalSavingGoal $goal): string
    {
        return hash('sha256', json_encode([
            'id' => (int) $goal->getKey(),
            'tenant_id' => (int) $goal->tenant_id,
            'workspace_id' => (int) $goal->workspace_id,
            'financial_account_id' => (int) $goal->financial_account_id,
            'created_by' => (int) $goal->created_by,
            'name' => (string) $goal->name,
            'target_amount' => DecimalAmount::format((string) $goal->target_amount),
            'target_date' => $goal->target_date?->toDateString(),
            'is_active' => (bool) $goal->is_active,
            'updated_at' => $goal->updated_at?->toIso8601String(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    public function execute(
        Workspace $workspace,
        PersonalSavingGoal $goal,
        User $actor,
        string $expectedRevision,
        string $name,
        string $targetAmount,
    ): PersonalSavingGoal {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($tenant, $workspace, $goal, $actor, $expectedRevision, $name, $targetAmount): PersonalSavingGoal {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('personal_tenant_id', $tenant->getKey())
                ->where('type', 'personal')
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);

            if (preg_match('/^[a-f0-9]{64}$/D', $expectedRevision) !== 1) {
                throw ValidationException::withMessages(['expected_revision' => 'نسخه هدف پس‌انداز معتبر نیست.']);
            }

            $lockedGoal = PersonalSavingGoal::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($goal->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! hash_equals(self::revisionFingerprint($lockedGoal), $expectedRevision)) {
                throw ValidationException::withMessages([
                    'expected_revision' => 'هدف پس‌انداز پس از پیش‌نمایش تغییر کرده است؛ فهرست را تازه‌سازی و پیش‌نمایش جدید بسازید.',
                ]);
            }

            $name = trim($name);
            if ($name === '' || mb_strlen($name, 'UTF-8') > 120) {
                throw ValidationException::withMessages(['name' => 'نام هدف پس‌انداز باید بین ۱ تا ۱۲۰ نویسه باشد.']);
            }

            if (preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/D', $targetAmount) !== 1
                || ! preg_match('/[1-9]/', $targetAmount)) {
                throw ValidationException::withMessages(['target_amount' => 'مبلغ هدف باید بیشتر از صفر و حداکثر با چهار رقم اعشار باشد.']);
            }

            $targetAmount = DecimalAmount::format($targetAmount);
            if ((string) $lockedGoal->name === $name
                && DecimalAmount::format((string) $lockedGoal->target_amount) === $targetAmount) {
                throw ValidationException::withMessages(['target_amount' => 'هیچ تغییری در هدف پس‌انداز درخواست نشده است.']);
            }

            $lockedGoal->update([
                'name' => $name,
                'target_amount' => $targetAmount,
            ]);

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'financial.saving_goal.updated',
                (int) $lockedGoal->getKey(),
                ['changed_fields' => ['name', 'target_amount']],
            );

            return $lockedGoal->refresh();
        });
    }
}
