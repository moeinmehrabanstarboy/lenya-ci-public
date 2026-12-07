<?php

namespace App\Services\Tax;

use App\Models\TaxpayerProfile;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RegisterTaxpayerProfile
{
    public function __construct(
        private readonly TaxWorkspaceAccess $access,
        private readonly RecordAuditEvent $audit,
        private readonly TaxIdentifierBlindIndex $blindIndex,
    ) {}

    public function execute(
        Workspace $workspace,
        User $actor,
        string $sellerLegalName,
        string $taxpayerIdentifier,
        ?string $economicCode = null,
    ): TaxpayerProfile {
        return DB::transaction(function () use (
            $workspace,
            $actor,
            $sellerLegalName,
            $taxpayerIdentifier,
            $economicCode,
        ): TaxpayerProfile {
            $context = $this->access->requireManage($workspace, $actor, null, true);
            $tenant = $context['tenant'];
            $lockedWorkspace = $context['workspace'];
            $identifier = trim($taxpayerIdentifier);

            if ($identifier === '') {
                throw ValidationException::withMessages([
                    'taxpayer_identifier' => 'شناسه مؤدی الزامی است.',
                ]);
            }

            $profiles = TaxpayerProfile::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->lockForUpdate()
                ->get(['id', 'taxpayer_identifier']);

            foreach ($profiles as $profile) {
                $existingIdentifier = trim((string) $profile->taxpayer_identifier);

                if (hash_equals($existingIdentifier, $identifier)) {
                    throw ValidationException::withMessages([
                        'taxpayer_identifier' => 'این شناسه مؤدی قبلاً در همین فضای کاری ثبت شده است.',
                    ]);
                }
            }

            $this->blindIndex->assertAvailable(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                'taxpayer',
                $identifier,
                'taxpayer_identifier',
                'این شناسه مؤدی قبلاً در همین فضای کاری ثبت شده است.',
            );

            $profile = TaxpayerProfile::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'seller_legal_name' => trim($sellerLegalName),
                'taxpayer_identifier' => $identifier,
                'economic_code' => filled($economicCode) ? trim((string) $economicCode) : null,
                'status' => 'draft',
                'created_by' => $actor->getKey(),
            ]);

            $this->blindIndex->store(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                'taxpayer',
                (int) $profile->getKey(),
                $identifier,
            );

            $this->audit->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'taxpayer.profile.created',
                (int) $profile->getKey(),
                ['status' => 'draft'],
            );

            return $profile;
        });
    }
}
