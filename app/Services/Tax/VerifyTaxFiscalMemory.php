<?php

namespace App\Services\Tax;

use App\Models\TaxFiscalMemory;
use App\Models\TaxpayerProfile;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class VerifyTaxFiscalMemory
{
    public function __construct(
        private readonly TaxWorkspaceAccess $access,
        private readonly CurrentTenant $currentTenant,
        private readonly RecordAuditEvent $audit,
    ) {}

    public function execute(
        Workspace $workspace,
        User $actor,
        int $fiscalMemoryId,
    ): TaxFiscalMemory {
        return DB::transaction(function () use ($workspace, $actor, $fiscalMemoryId): TaxFiscalMemory {
            $tenant = $this->currentTenant->require();

            $memory = TaxFiscalMemory::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey($fiscalMemoryId)
                ->firstOrFail();

            $context = $this->access->requireManage(
                $workspace,
                $actor,
                $memory->branch_id === null ? null : (int) $memory->branch_id,
                true,
            );
            $tenant = $context['tenant'];
            $lockedWorkspace = $context['workspace'];

            $memory = TaxFiscalMemory::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($fiscalMemoryId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($memory->status === 'active'
                && $memory->verified_by !== null
                && $memory->verified_at !== null) {
                return $memory;
            }

            if (! in_array($memory->status, ['draft', 'active'], true)) {
                throw ValidationException::withMessages([
                    'fiscal_memory' => 'فقط حافظه مالیاتی در وضعیت پیش‌نویس قابل تأیید داخلی است.',
                ]);
            }

            $taxpayer = TaxpayerProfile::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($memory->taxpayer_profile_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($taxpayer->status !== 'active'
                || $taxpayer->verified_by === null
                || $taxpayer->verified_at === null) {
                throw ValidationException::withMessages([
                    'fiscal_memory' => 'ابتدا پروفایل مؤدی باید توسط مالک یا مدیر تأیید داخلی شود.',
                ]);
            }

            $memory->forceFill([
                'status' => 'active',
                'verified_by' => $actor->getKey(),
                'verified_at' => now(),
                'updated_by' => $actor->getKey(),
            ])->save();

            $this->audit->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'tax.fiscal_memory.verified',
                (int) $memory->getKey(),
                [
                    'taxpayer_profile_id' => (int) $taxpayer->getKey(),
                    'branch_id' => $memory->branch_id === null ? null : (int) $memory->branch_id,
                    'status' => 'active',
                    'verification_method' => 'owner_attested',
                ],
            );

            return $memory->refresh();
        });
    }
}
