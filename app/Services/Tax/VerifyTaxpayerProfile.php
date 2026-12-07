<?php

namespace App\Services\Tax;

use App\Models\TaxpayerProfile;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class VerifyTaxpayerProfile
{
    public function __construct(
        private readonly TaxWorkspaceAccess $access,
        private readonly RecordAuditEvent $audit,
    ) {}

    public function execute(
        Workspace $workspace,
        User $actor,
        int $taxpayerProfileId,
    ): TaxpayerProfile {
        return DB::transaction(function () use ($workspace, $actor, $taxpayerProfileId): TaxpayerProfile {
            $context = $this->access->requireManage($workspace, $actor, null, true);
            $tenant = $context['tenant'];
            $lockedWorkspace = $context['workspace'];

            $profile = TaxpayerProfile::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($taxpayerProfileId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($profile->status === 'active'
                && $profile->verified_by !== null
                && $profile->verified_at !== null) {
                return $profile;
            }

            if (! in_array($profile->status, ['draft', 'active'], true)) {
                throw ValidationException::withMessages([
                    'taxpayer' => 'فقط پروفایل مؤدی در وضعیت پیش‌نویس قابل تأیید داخلی است.',
                ]);
            }

            $profile->forceFill([
                'status' => 'active',
                'verified_by' => $actor->getKey(),
                'verified_at' => now(),
                'updated_by' => $actor->getKey(),
            ])->save();

            $this->audit->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'taxpayer.profile.verified',
                (int) $profile->getKey(),
                [
                    'status' => 'active',
                    'verification_method' => 'owner_attested',
                ],
            );

            return $profile->refresh();
        });
    }
}
