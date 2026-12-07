<?php

namespace App\Services\Tax;

use App\Models\TaxFiscalMemory;
use App\Models\TaxpayerProfile;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RegisterTaxFiscalMemory
{
    public function __construct(
        private readonly TaxWorkspaceAccess $access,
        private readonly RecordAuditEvent $audit,
        private readonly TaxIdentifierBlindIndex $blindIndex,
    ) {}

    public function execute(
        Workspace $workspace,
        User $actor,
        int $taxpayerProfileId,
        ?int $branchId,
        string $fiscalMemoryIdentifier,
        ?string $label = null,
    ): TaxFiscalMemory {
        return DB::transaction(function () use (
            $workspace,
            $actor,
            $taxpayerProfileId,
            $branchId,
            $fiscalMemoryIdentifier,
            $label,
        ): TaxFiscalMemory {
            $context = $this->access->requireManage($workspace, $actor, $branchId);
            $tenant = $context['tenant'];
            $lockedWorkspace = $context['workspace'];
            $identifier = trim($fiscalMemoryIdentifier);

            if (mb_strlen($identifier) < 2 || mb_strlen($identifier) > 512) {
                throw ValidationException::withMessages([
                    'fiscal_memory_identifier' => 'شناسه حافظه مالیاتی باید بین ۲ تا ۵۱۲ نویسه باشد.',
                ]);
            }

            if (filled($label) && mb_strlen(trim((string) $label)) > 120) {
                throw ValidationException::withMessages([
                    'label' => 'عنوان حافظه مالیاتی نمی‌تواند بیش از ۱۲۰ نویسه باشد.',
                ]);
            }

            $taxpayer = TaxpayerProfile::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($taxpayerProfileId)
                ->lockForUpdate()
                ->firstOrFail();

            $memories = TaxFiscalMemory::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->lockForUpdate()
                ->get(['id', 'fiscal_memory_identifier']);

            foreach ($memories as $memory) {
                $existingIdentifier = trim((string) $memory->fiscal_memory_identifier);

                if (hash_equals($existingIdentifier, $identifier)) {
                    throw ValidationException::withMessages([
                        'fiscal_memory_identifier' => 'این شناسه حافظه مالیاتی قبلاً در همین فضای کاری ثبت شده است.',
                    ]);
                }
            }

            $this->blindIndex->assertAvailable(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                'fiscal_memory',
                $identifier,
                'fiscal_memory_identifier',
                'این شناسه حافظه مالیاتی قبلاً در همین فضای کاری ثبت شده است.',
            );

            $memory = TaxFiscalMemory::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'taxpayer_profile_id' => $taxpayer->getKey(),
                'branch_id' => $branchId,
                'fiscal_memory_identifier' => $identifier,
                'label' => filled($label) ? trim((string) $label) : null,
                'status' => 'draft',
                'created_by' => $actor->getKey(),
            ]);

            $this->blindIndex->store(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                'fiscal_memory',
                (int) $memory->getKey(),
                $identifier,
            );

            $this->audit->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'tax.fiscal_memory.created',
                (int) $memory->getKey(),
                [
                    'taxpayer_profile_id' => (int) $taxpayer->getKey(),
                    'branch_id' => $branchId,
                    'status' => 'draft',
                ],
            );

            return $memory;
        });
    }
}
