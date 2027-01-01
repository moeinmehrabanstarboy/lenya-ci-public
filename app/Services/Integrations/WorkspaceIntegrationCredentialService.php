<?php

namespace App\Services\Integrations;

use App\Models\AuditEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class WorkspaceIntegrationCredentialService
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspacePermission $permissions,
    ) {}

    /**
     * Store or rotate one Workspace-scoped provider secret.
     * Plaintext is accepted only at this boundary and is never returned.
     */
    public function store(
        int $workspaceId,
        User $actor,
        string $provider,
        string $credentialKey,
        string $secret,
    ): int {
        $this->validateIdentity($provider, $credentialKey);
        $this->validateSecret($secret);

        return DB::transaction(function () use (
            $workspaceId,
            $actor,
            $provider,
            $credentialKey,
            $secret,
        ): int {
            [$tenant, $workspace] = $this->authorizedWorkspace(
                $workspaceId,
                $actor,
                'integrations.manage',
            );

            // Salt the fingerprint with the complete ownership/key identity.
            // Matching secrets in different Workspaces therefore cannot be
            // correlated from a database-only disclosure.
            $fingerprint = hash_hmac(
                'sha256',
                implode("\0", [
                    (string) $tenant->getKey(),
                    (string) $workspace->getKey(),
                    $provider,
                    $credentialKey,
                    $secret,
                ]),
                $this->encryptionKey(),
            );
            $ciphertext = Crypt::encryptString($secret);

            $existing = DB::table('workspace_integration_credentials')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('provider', $provider)
                ->where('credential_key', $credentialKey)
                ->lockForUpdate()
                ->first();

            $now = now();
            if ($existing === null) {
                $id = (int) DB::table('workspace_integration_credentials')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'provider' => $provider,
                    'credential_key' => $credentialKey,
                    'secret_ciphertext' => $ciphertext,
                    'secret_fingerprint' => $fingerprint,
                    'version' => 1,
                    'status' => 'active',
                    'rotated_at' => $now,
                    'revoked_at' => null,
                    'created_by' => $actor->getKey(),
                    'updated_by' => $actor->getKey(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $this->audit(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    (int) $actor->getKey(),
                    'integrations.credential.created',
                    $id,
                    ['provider' => $provider, 'credential_key' => $credentialKey, 'version' => 1],
                );

                return $id;
            }

            $id = (int) $existing->id;
            $sameSecret = hash_equals((string) $existing->secret_fingerprint, $fingerprint);
            if ($sameSecret && $existing->status === 'active') {
                return $id;
            }

            $version = (int) $existing->version;
            $event = 'integrations.credential.reactivated';
            $changes = [
                'status' => 'active',
                'revoked_at' => null,
                'updated_by' => $actor->getKey(),
                'updated_at' => $now,
            ];

            if (! $sameSecret) {
                if ($version >= 65535) {
                    throw ValidationException::withMessages([
                        'secret' => 'نسخه اعتبارنامه به سقف مجاز رسیده است؛ یک شناسه اعتبارنامه جدید ایجاد کنید.',
                    ]);
                }

                $version++;
                $event = 'integrations.credential.rotated';
                $changes += [
                    'secret_ciphertext' => $ciphertext,
                    'secret_fingerprint' => $fingerprint,
                    'version' => $version,
                    'rotated_at' => $now,
                ];
            }

            DB::table('workspace_integration_credentials')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $id)
                ->update($changes);

            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                $event,
                $id,
                ['provider' => $provider, 'credential_key' => $credentialKey, 'version' => $version],
            );

            return $id;
        }, 3);
    }

    /**
     * Revoke without deleting encrypted evidence. A later store() may reactivate
     * the same key or rotate it, with a separate audit event.
     */
    public function revoke(int $workspaceId, int $credentialId, User $actor): void
    {
        DB::transaction(function () use ($workspaceId, $credentialId, $actor): void {
            [$tenant, $workspace] = $this->authorizedWorkspace(
                $workspaceId,
                $actor,
                'integrations.manage',
            );

            $credential = DB::table('workspace_integration_credentials')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $credentialId)
                ->lockForUpdate()
                ->first();

            abort_unless($credential, 404);
            if ($credential->status === 'revoked') {
                return;
            }

            $now = now();
            DB::table('workspace_integration_credentials')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $credentialId)
                ->update([
                    'status' => 'revoked',
                    'revoked_at' => $now,
                    'updated_by' => $actor->getKey(),
                    'updated_at' => $now,
                ]);

            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'integrations.credential.revoked',
                $credentialId,
                [
                    'provider' => (string) $credential->provider,
                    'credential_key' => (string) $credential->credential_key,
                    'version' => (int) $credential->version,
                ],
            );
        }, 3);
    }

    /**
     * Safe metadata only. Ciphertext, fingerprints and secret material are
     * deliberately excluded from every user-facing projection.
     *
     * @return array{workspace: array{id:int,name:string}, canManage:bool, credentials:list<array<string,mixed>>}
     */
    public function overview(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace, $membership] = $this->authorizedWorkspace(
            $workspaceId,
            $actor,
            'integrations.view',
        );

        $credentials = DB::table('workspace_integration_credentials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->orderBy('provider')
            ->orderBy('credential_key')
            ->get([
                'id',
                'provider',
                'credential_key',
                'status',
                'version',
                'rotated_at',
                'revoked_at',
                'updated_at',
            ])
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'provider' => (string) $row->provider,
                'credential_key' => (string) $row->credential_key,
                'status' => (string) $row->status,
                'version' => (int) $row->version,
                'rotated_at' => $row->rotated_at,
                'revoked_at' => $row->revoked_at,
                'updated_at' => $row->updated_at,
            ])
            ->values()
            ->all();

        return [
            'workspace' => [
                'id' => (int) $workspace->getKey(),
                'name' => (string) $workspace->name,
            ],
            'canManage' => $this->permissions->allows(
                (string) $membership->role,
                'integrations.manage',
                (int) $workspace->getKey(),
            ),
            'credentials' => $credentials,
        ];
    }

    /**
     * Internal adapter/worker boundary. Callers must already have established
     * the tenant, workspace and permission scope for the operation.
     *
     * @return array<string,string> credential key => plaintext secret
     */
    public function credentialsForProvider(int $tenantId, int $workspaceId, string $provider): array
    {
        $this->validateIdentity($provider, 'api_key');

        // Adapter execution must run inside the same authenticated tenant context
        // established by the queue worker. Never trust raw tenant/workspace IDs
        // supplied by an arbitrary caller.
        if ($tenantId < 1 || $workspaceId < 1 || $this->currentTenant->id() !== $tenantId) {
            throw new AuthorizationException('Active tenant scope does not match the requested integration credentials.');
        }

        $workspace = Workspace::query()
            ->where('tenant_id', $tenantId)
            ->whereKey($workspaceId)
            ->firstOrFail();
        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->first(['status']);
        if (! $organization || $organization->status !== 'active') {
            throw new AuthorizationException('Integration credentials are unavailable for an inactive organization.');
        }

        $rows = DB::table('workspace_integration_credentials')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('provider', $provider)
            ->where('status', 'active')
            ->orderBy('credential_key')
            ->get(['credential_key', 'secret_ciphertext']);

        $resolved = [];
        foreach ($rows as $row) {
            try {
                $resolved[(string) $row->credential_key] = Crypt::decryptString((string) $row->secret_ciphertext);
            } catch (Throwable) {
                throw new AuthorizationException('An active integration credential could not be authenticated.');
            }
        }

        return $resolved;
    }

    /**
     * @return array{0:Tenant,1:Workspace,2:object}
     */
    private function authorizedWorkspace(int $workspaceId, User $actor, string $permission): array
    {
        $tenant = $this->currentTenant->require();
        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId)
            ->firstOrFail();

        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);

        $tenantMember = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->exists();
        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first(['role']);

        if (! $tenantMember || $membership === null) {
            throw new AuthorizationException('عضویت فعال در این Tenant و Workspace لازم است.');
        }

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['status']);
        if (! $organization || $organization->status !== 'active') {
            throw new AuthorizationException('مدیریت اعتبارنامه در سازمان غیرفعال مجاز نیست.');
        }

        $this->permissions->assert((string) $membership->role, $permission, (int) $workspace->getKey());

        return [$tenant, $workspace, $membership];
    }

    private function validateIdentity(string $provider, string $credentialKey): void
    {
        if (preg_match('/^[a-z][a-z0-9_-]{1,59}$/D', $provider) !== 1) {
            throw ValidationException::withMessages([
                'provider' => 'شناسه Provider معتبر نیست.',
            ]);
        }

        if (preg_match('/^[a-z][a-z0-9_.-]{1,79}$/D', $credentialKey) !== 1) {
            throw ValidationException::withMessages([
                'credential_key' => 'نام کلید اعتبارنامه معتبر نیست.',
            ]);
        }
    }

    private function validateSecret(string $secret): void
    {
        if (trim($secret) === '' || strlen($secret) > 8192 || str_contains($secret, "\0")) {
            throw ValidationException::withMessages([
                'secret' => 'اعتبارنامه باید غیرخالی و حداکثر ۸۱۹۲ بایت باشد.',
            ]);
        }
    }

    private function encryptionKey(): string
    {
        $key = (string) config('app.key');
        if ($key === '') {
            throw new RuntimeException('Application encryption is not configured.');
        }

        return $key;
    }

    private function audit(
        int $tenantId,
        int $workspaceId,
        int $actorId,
        string $eventKey,
        int $credentialId,
        array $metadata,
    ): void {
        AuditEvent::query()->create([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'actor_user_id' => $actorId,
            'event_key' => $eventKey,
            'subject_type' => 'workspace_integration_credential',
            'subject_id' => $credentialId,
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
    }
}
