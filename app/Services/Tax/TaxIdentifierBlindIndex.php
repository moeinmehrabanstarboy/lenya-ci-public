<?php

// CI verification marker only; no runtime behavior change.

namespace App\Services\Tax;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class TaxIdentifierBlindIndex
{
    private const SUBJECT_TYPES = ['taxpayer', 'fiscal_memory'];

    /**
     * Refuse registration until at least one independently managed HMAC key is configured.
     *
     * @return array<string, string>
     */
    public function configuredKeys(): array
    {
        $keys = config('tax.identifier_index.keys');
        $currentVersion = config('tax.identifier_index.current_version');

        if (! is_array($keys)
            || ! is_string($currentVersion)
            || preg_match('/\A[a-z0-9._-]{1,32}\z/i', $currentVersion) !== 1) {
            throw new RuntimeException('Tax identifier blind-index key configuration is invalid.');
        }

        $validated = [];

        foreach ($keys as $version => $key) {
            if (! is_string($version)
                || preg_match('/\A[a-z0-9._-]{1,32}\z/i', $version) !== 1
                || ! is_string($key)
                || strlen($key) < 32) {
                throw new RuntimeException('Each tax identifier blind-index key must have a valid version and at least 32 bytes.');
            }

            $validated[$version] = $key;
        }

        if ($validated === [] || ! array_key_exists($currentVersion, $validated)) {
            throw new RuntimeException('The current tax identifier blind-index key version is not configured.');
        }

        ksort($validated);

        return $validated;
    }

    /**
     * Check a value against every retained key version before creating its encrypted record.
     *
     * @throws ValidationException
     */
    public function assertAvailable(
        int $tenantId,
        int $workspaceId,
        string $subjectType,
        string $identifier,
        string $errorField,
        string $errorMessage,
    ): void {
        $this->assertSubjectType($subjectType);
        $this->assertCurrentVersionCoverage($tenantId, $workspaceId, $subjectType);
        $digests = $this->digests($tenantId, $workspaceId, $subjectType, $identifier);

        $query = DB::table('tax_identifier_blind_indexes')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('subject_type', $subjectType)
            ->where(function (Builder $nested) use ($digests): void {
                foreach ($digests as $version => $digest) {
                    $nested->orWhere(function (Builder $versionQuery) use ($version, $digest): void {
                        $versionQuery->where('key_version', $version)
                            ->where('digest', $digest);
                    });
                }
            });

        if ($query->exists()) {
            throw ValidationException::withMessages([
                $errorField => $errorMessage,
            ]);
        }
    }


    /**
     * Refuse new registrations while existing records are missing the current
     * key version. This prevents premature key retirement from silently
     * disabling duplicate detection for records not yet reindexed.
     */
    private function assertCurrentVersionCoverage(
        int $tenantId,
        int $workspaceId,
        string $subjectType,
    ): void {
        $currentVersion = config('tax.identifier_index.current_version');
        $sourceTable = match ($subjectType) {
            'taxpayer' => 'taxpayer_profiles',
            'fiscal_memory' => 'tax_fiscal_memories',
            default => throw new RuntimeException('Unsupported tax identifier blind-index type.'),
        };

        if (! is_string($currentVersion) || $currentVersion === '') {
            throw new RuntimeException('The current tax identifier blind-index key version is not configured.');
        }

        $missingCurrentVersion = DB::table($sourceTable.' as source_records')
            ->where('source_records.tenant_id', $tenantId)
            ->where('source_records.workspace_id', $workspaceId)
            ->whereNotExists(function (Builder $query) use ($subjectType, $currentVersion): void {
                $query->selectRaw('1')
                    ->from('tax_identifier_blind_indexes as blind_index_rows')
                    ->whereColumn('blind_index_rows.tenant_id', 'source_records.tenant_id')
                    ->whereColumn('blind_index_rows.workspace_id', 'source_records.workspace_id')
                    ->whereColumn('blind_index_rows.subject_id', 'source_records.id')
                    ->where('blind_index_rows.subject_type', $subjectType)
                    ->where('blind_index_rows.key_version', $currentVersion);
            })
            ->exists();

        if ($missingCurrentVersion) {
            throw new RuntimeException(
                'Tax identifier indexes are missing the current key version; complete the index rebuild before registering more identifiers.',
            );
        }
    }

    /**
     * Store every configured key version for one newly-created or reindexed subject.
     *
     * @throws RuntimeException When a digest already belongs to a different subject.
     */
    public function store(
        int $tenantId,
        int $workspaceId,
        string $subjectType,
        int $subjectId,
        string $identifier,
    ): void {
        $this->assertSubjectType($subjectType);

        if ($tenantId < 1 || $workspaceId < 1 || $subjectId < 1) {
            throw new RuntimeException('Tax identifier blind-index scope is invalid.');
        }

        if (DB::transactionLevel() < 1) {
            throw new RuntimeException('Tax identifier blind indexes must be stored inside a database transaction.');
        }

        $workspace = DB::table('workspaces')
            ->where('tenant_id', $tenantId)
            ->where('id', $workspaceId)
            ->lockForUpdate()
            ->first(['id']);

        if (! $workspace) {
            throw new RuntimeException('Tax identifier blind-index workspace scope does not exist.');
        }

        foreach ($this->digests($tenantId, $workspaceId, $subjectType, $identifier) as $version => $digest) {
            $existing = DB::table('tax_identifier_blind_indexes')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('subject_type', $subjectType)
                ->where('key_version', $version)
                ->where('digest', $digest)
                ->first(['subject_id']);

            if ($existing && (int) $existing->subject_id !== $subjectId) {
                throw new RuntimeException('A duplicate tax identifier was found while building a blind index.');
            }

            DB::table('tax_identifier_blind_indexes')->insertOrIgnore([
                'tenant_id' => $tenantId,
                'workspace_id' => $workspaceId,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'key_version' => $version,
                'digest' => $digest,
                'created_at' => now(),
            ]);
        }
    }

    /**
     * @return array<string, string>
     */
    private function digests(
        int $tenantId,
        int $workspaceId,
        string $subjectType,
        string $identifier,
    ): array {
        if ($tenantId < 1 || $workspaceId < 1 || trim($identifier) === '') {
            throw new RuntimeException('Tax identifier blind-index input is invalid.');
        }

        $message = implode("\0", [
            (string) $tenantId,
            (string) $workspaceId,
            $subjectType,
            trim($identifier),
        ]);
        $digests = [];

        foreach ($this->configuredKeys() as $version => $key) {
            $digests[$version] = hash_hmac('sha256', $message, $key);
        }

        return $digests;
    }

    private function assertSubjectType(string $subjectType): void
    {
        if (! in_array($subjectType, self::SUBJECT_TYPES, true)) {
            throw new RuntimeException('Unsupported tax identifier blind-index type.');
        }
    }
}
