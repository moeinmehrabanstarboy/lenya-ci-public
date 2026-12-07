<?php

namespace App\Services\Tax;

use App\Models\TaxCredential;
use App\Models\TaxFiscalMemory;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class RegisterTaxCredentialReference
{
    public function __construct(
        private readonly TaxWorkspaceAccess $access,
        private readonly RecordAuditEvent $audit,
    ) {}

    /**
     * Register metadata and a reference to an external secret.
     * Secret material is never accepted by this service or stored in this database.
     *
     * @param array{
     *   secret_provider: string,
     *   secret_reference: string,
     *   public_certificate_fingerprint?: string|null,
     *   certificate_serial?: string|null,
     *   valid_from?: string|null,
     *   valid_until?: string|null
     * } $data
     */
    public function execute(
        Workspace $workspace,
        User $actor,
        int $fiscalMemoryId,
        array $data,
    ): TaxCredential {
        return DB::transaction(function () use ($workspace, $actor, $fiscalMemoryId, $data): TaxCredential {
            $memory = TaxFiscalMemory::query()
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

            $secretProvider = trim($data['secret_provider']);
            $secretReference = trim($data['secret_reference']);
            $fingerprint = isset($data['public_certificate_fingerprint'])
                ? strtolower(trim($data['public_certificate_fingerprint']))
                : null;

            if (preg_match('/\A[a-z][a-z0-9._-]{1,39}\z/i', $secretProvider) !== 1) {
                throw ValidationException::withMessages([
                    'secret_provider' => 'شناسه ارائه‌دهنده Secret Manager معتبر نیست.',
                ]);
            }

            if (preg_match('/\A[a-z][a-z0-9+.-]{1,39}:[^\s]+\z/i', $secretReference) !== 1
                || preg_match('/-----BEGIN .*PRIVATE KEY-----/i', $secretReference) === 1) {
                throw ValidationException::withMessages([
                    'secret_reference' => 'فقط URI یا ARN ارجاع به Secret Manager مجاز است؛ محتوای کلید خصوصی را وارد نکنید.',
                ]);
            }

            if ($fingerprint !== null && preg_match('/\A[a-f0-9]{64}\z/', $fingerprint) !== 1) {
                throw ValidationException::withMessages([
                    'public_certificate_fingerprint' => 'اثر انگشت گواهی باید SHA-256 هگزادسیمال ۶۴ کاراکتری باشد.',
                ]);
            }

            $validFrom = $this->parseOptionalDate($data['valid_from'] ?? null, 'valid_from');
            $validUntil = $this->parseOptionalDate($data['valid_until'] ?? null, 'valid_until');

            if ($validFrom !== null
                && $validUntil !== null
                && $validUntil->getTimestamp() <= $validFrom->getTimestamp()) {
                throw ValidationException::withMessages([
                    'valid_until' => 'پایان اعتبار گواهی باید بعد از شروع اعتبار باشد.',
                ]);
            }

            $credential = TaxCredential::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'fiscal_memory_id' => $memory->getKey(),
                'secret_provider' => $secretProvider,
                'secret_reference' => $secretReference,
                'public_certificate_fingerprint' => $fingerprint,
                'certificate_serial' => filled($data['certificate_serial'] ?? null)
                    ? trim((string) $data['certificate_serial'])
                    : null,
                'valid_from' => $validFrom,
                'valid_until' => $validUntil,
                'status' => 'draft',
                'created_by' => $actor->getKey(),
            ]);

            $this->audit->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'tax.credential.reference_registered',
                (int) $credential->getKey(),
                [
                    'fiscal_memory_id' => (int) $memory->getKey(),
                    'secret_provider' => $secretProvider,
                    'status' => 'draft',
                    'certificate_fingerprint_present' => $fingerprint !== null,
                ],
            );

            return $credential;
        });
    }

    private function parseOptionalDate(mixed $value, string $field): ?\DateTimeImmutable
    {
        if (! filled($value)) {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($value);
        }

        if (! is_string($value) || trim($value) === '') {
            throw ValidationException::withMessages([
                $field => 'تاریخ اعتبار گواهی معتبر نیست.',
            ]);
        }

        try {
            return new \DateTimeImmutable(trim($value), new \DateTimeZone('UTC'));
        } catch (Throwable) {
            throw ValidationException::withMessages([
                $field => 'تاریخ اعتبار گواهی معتبر نیست.',
            ]);
        }
    }

}
