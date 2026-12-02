<?php

namespace App\Services\Financial;

use App\Models\PersonalSavingGoal;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;

class SetPersonalSavingGoalStatus
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
    ) {
    }

    public function execute(Workspace $workspace, PersonalSavingGoal $goal, User $actor, bool $isActive): PersonalSavingGoal
    {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($tenant, $workspace, $goal, $actor, $isActive): PersonalSavingGoal {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('type', 'personal')
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);

            $lockedGoal = PersonalSavingGoal::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($goal->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedGoal->is_active !== $isActive) {
                $before = $lockedGoal->is_active;
                $lockedGoal->update(['is_active' => $isActive]);

                $this->auditEvents->execute(
                    $tenant,
                    $lockedWorkspace,
                    $actor,
                    'financial.saving_goal.status_changed',
                    (int) $lockedGoal->getKey(),
                    ['before' => $before, 'after' => $isActive],
                );
            }

            return $lockedGoal->refresh();
        });
    }
}
