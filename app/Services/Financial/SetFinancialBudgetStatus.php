<?php

namespace App\Services\Financial;

use App\Models\FinancialBudget;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SetFinancialBudgetStatus
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
    ) {}

    public function execute(
        Workspace $workspace,
        FinancialBudget $budget,
        User $actor,
        bool $isActive,
        ?bool $expectedIsActive = null,
    ): FinancialBudget {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $budget,
            $actor,
            $isActive,
            $expectedIsActive,
        ): FinancialBudget {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);

            $lockedBudget = FinancialBudget::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($budget->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($expectedIsActive !== null && (bool) $lockedBudget->is_active !== $expectedIsActive) {
                throw ValidationException::withMessages([
                    'expected_is_active' => 'وضعیت بودجه تغییر کرده است؛ فهرست را دوباره بخوانید و پیش‌نمایش تازه بسازید.',
                ]);
            }

            $this->authorization->assertCanAccessBranch(
                $lockedWorkspace,
                $tenant,
                $actor,
                $lockedBudget->branch_id === null ? null : (int) $lockedBudget->branch_id,
            );

            if ($isActive && ! $lockedBudget->is_active) {
                $overlap = FinancialBudget::query()
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('category_id', $lockedBudget->category_id)
                    ->where('currency', $lockedBudget->currency)
                    ->where('is_active', true)
                    ->where('id', '<>', $lockedBudget->getKey())
                    ->whereDate('starts_on', '<=', $lockedBudget->ends_on)
                    ->whereDate('ends_on', '>=', $lockedBudget->starts_on);

                if ($lockedBudget->branch_id === null) {
                    $overlap->whereNull('branch_id');
                } else {
                    $overlap->where('branch_id', $lockedBudget->branch_id);
                }

                if ($overlap->lockForUpdate()->exists()) {
                    throw ValidationException::withMessages([
                        'is_active' => 'برای این دسته‌بندی، ارز و شعبه در این بازه بودجه‌ی فعال دیگری وجود دارد.',
                    ]);
                }
            }

            if ($lockedBudget->is_active !== $isActive) {
                $before = $lockedBudget->is_active;
                $lockedBudget->update(['is_active' => $isActive]);

                $this->auditEvents->execute(
                    $tenant,
                    $lockedWorkspace,
                    $actor,
                    'financial.budget.status_changed',
                    (int) $lockedBudget->getKey(),
                    [
                        'before' => $before,
                        'after' => $isActive,
                    ],
                );
            }

            return $lockedBudget->refresh();
        });
    }
}
