<?php

namespace App\Services\Tax;

use App\Models\TaxCredential;
use App\Models\TaxFiscalMemory;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RevokeTaxCredential
{
    private const REASONS = [
        'operator_request',
        'credential_compromised',
        'key_rotation',
        'certificate_expired',
        'taxpayer_offboarding',
    ];

    public function __construct(
        private readonly TaxWorkspaceAccess $access,
        private readonly RecordAuditEvent $audit,
    ) {}

    public function execute(
        Workspace $workspace,
        User $actor,
        int $credentialId,
        string $reasonCode,
    ): TaxCredential {
        if (! in_array($reasonCode, self::REASONS, true)) {
            throw ValidationException::withMessages([
                'reason_code' => 'علت غیرفعال‌سازی اعتبارنامه معتبر نیست.',
            ]);
        }

        return DB::transaction(function () use (
            $workspace,
            $actor,
            $credentialId,
            $reasonCode,
        ): TaxCredential {
            $memory = TaxFiscalMemory::query()
                ->where('workspace_id', $workspace->getKey())
                ->whereHas('credentials', fn ($query) => $query->whereKey($credentialId))
                ->first();

            if (! $memory) {
                abort(404);
            }

            $context = $this->access->requireManage(
                $workspace,
                $actor,
                $memory->branch_id === null ? null : (int) $memory->branch_id,
                true,
            );

            $credential = TaxCredential::query()
                ->where('tenant_id', $context['tenant']->getKey())
                ->where('workspace_id', $context['workspace']->getKey())
                ->where('fiscal_memory_id', $memory->getKey())
                ->whereKey($credentialId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($credential->status === 'revoked') {
                return $credential;
            }

            $previousStatus = (string) $credential->status;

            $credential->forceFill([
                'status' => 'revoked',
                'revoked_at' => now(),
                'updated_by' => $actor->getKey(),
            ])->save();

            $this->audit->execute(
                $context['tenant'],
                $context['workspace'],
                $actor,
                'tax.credential.revoked',
                (int) $credential->getKey(),
                [
                    'fiscal_memory_id' => (int) $memory->getKey(),
                    'previous_status' => $previousStatus,
                    'reason_code' => $reasonCode,
                ],
            );

            return $credential;
        });
    }
}
