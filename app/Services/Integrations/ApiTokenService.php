<?php

namespace App\Services\Integrations;

use App\Models\AuditEvent;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspaceWideAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ApiTokenService
{
    public const SCOPES = [
        'parties:read',
        'parties:write',
        'products:read',
        'products:write',
        'sales:read',
        'loyalty:read',
        'loyalty:write',
        'imports:read',
        'imports:write',
        'exports:request',
        'exports:read',
        'webhooks:manage',
    ];

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspacePermission $permissions,
        private readonly WorkspaceWideAccess $workspaceWideAccess,
    ) {}

    /**
     * Lock the actor's current identity and Workspace membership before an
     * API mutation locks its token row. The controller/service must still
     * enforce the operation-specific permission inside the same transaction.
     *
     * @return array{0: \App\Models\Tenant, 1: Workspace}
     */
    public function lockMutationIdentity(int $workspaceId, User $actor): array
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('API token mutation authorization must run inside a transaction.');
        }

        [$tenant, $workspace] = $this->identityContext($workspaceId, $actor, true);

        return [$tenant, $workspace];
    }

    private function context(int $workspaceId, User $actor, bool $write = true): array
    {
        [$tenant, $workspace, $role] = $this->identityContext(
            $workspaceId,
            $actor,
            $write && DB::transactionLevel() > 0,
        );

        $this->permissions->assert(
            $role,
            $write ? 'operations.manage' : 'operations.view',
            (int) $workspace->getKey(),
        );
        $this->workspaceWideAccess->assert(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            (int) $actor->getKey(),
            $role,
            $write,
        );

        return [$tenant, $workspace];
    }

    /**
     * Shared actor-first identity lock order used by token create/revoke and
     * request-scoped mutation guards:
     * User -> Tenant membership -> Workspace -> Workspace membership.
     *
     * @return array{0: \App\Models\Tenant, 1: Workspace, 2: string}
     */
    private function identityContext(int $workspaceId, User $actor, bool $lock): array
    {
        $tenant = $this->currentTenant->require();

        $accountQuery = DB::table('users')->where('id', $actor->getKey());
        if ($lock) {
            $accountQuery->lockForUpdate();
        }
        $account = $accountQuery->first(['disabled_at']);
        $accountIsEnabled = $account !== null && $account->disabled_at === null;

        $tenantMembershipQuery = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');
        if ($lock) {
            $tenantMembershipQuery->lockForUpdate();
        }
        $tenantMembership = $accountIsEnabled && $tenantMembershipQuery->first(['user_id']) !== null;

        if (! $tenantMembership) {
            throw new AuthorizationException('حساب فعال و عضویت فعال در Tenant و Workspace لازم است.');
        }

        $workspaceQuery = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId);
        if ($lock) {
            $workspaceQuery->lockForUpdate();
        }
        $workspace = $workspaceQuery->firstOrFail();
        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);

        $membershipQuery = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');
        if ($lock) {
            $membershipQuery->lockForUpdate();
        }
        $membership = $membershipQuery->first(['role']);

        if (! $membership) {
            throw new AuthorizationException('عضویت فعال در این فضای کاری لازم است.');
        }

        return [$tenant, $workspace, (string) $membership->role];
    }

    private function audit(int $tenantId, int $workspaceId, int $actorId, string $event, int $tokenId, array $metadata = []): void
    {
        AuditEvent::query()->create([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'actor_user_id' => $actorId,
            'event_key' => $event,
            'subject_type' => 'api_token',
            'subject_id' => $tokenId,
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
    }

    public function index(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace] = $this->context($workspaceId, $actor, false);

        return DB::table('api_tokens')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->orderByDesc('id')
            ->get([
                'id',
                'name',
                'token_prefix',
                'scopes',
                'last_used_at',
                'expires_at',
                'revoked_at',
                'created_at',
            ])
            ->map(static function (object $token): array {
                return [
                    'id' => (int) $token->id,
                    'name' => $token->name,
                    'prefix' => $token->token_prefix,
                    'scopes' => is_array($token->scopes) ? $token->scopes : (json_decode((string) $token->scopes, true) ?: []),
                    'lastUsedAt' => $token->last_used_at,
                    'expiresAt' => $token->expires_at,
                    'revokedAt' => $token->revoked_at,
                    'createdAt' => $token->created_at,
                ];
            })
            ->all();
    }

    /**
     * Return aggregate token lifecycle counts without exposing token metadata or secrets.
     *
     * @return array{workspace_name: string, total_tokens: int, active_tokens: int, revoked_tokens: int, expired_tokens: int, expiring_within_30_days: int, recently_used_tokens: int, created_within_30_days: int}
     */
    public function assistantStatusSummary(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace] = $this->context($workspaceId, $actor, false);
        $now = now();
        $cutoff = $now->copy()->subDays(30);
        $expiringCutoff = $now->copy()->addDays(30);

        $summary = DB::table('api_tokens')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->selectRaw('COUNT(*) AS total_tokens')
            ->selectRaw('SUM(CASE WHEN revoked_at IS NOT NULL THEN 1 ELSE 0 END) AS revoked_tokens')
            ->selectRaw('SUM(CASE WHEN revoked_at IS NULL AND expires_at IS NOT NULL AND expires_at <= ? THEN 1 ELSE 0 END) AS expired_tokens', [$now])
            ->selectRaw('SUM(CASE WHEN revoked_at IS NULL AND (expires_at IS NULL OR expires_at > ?) AND expires_at IS NOT NULL AND expires_at <= ? THEN 1 ELSE 0 END) AS expiring_within_30_days', [$now, $expiringCutoff])
            ->selectRaw('SUM(CASE WHEN last_used_at IS NOT NULL AND last_used_at >= ? THEN 1 ELSE 0 END) AS recently_used_tokens', [$cutoff])
            ->selectRaw('SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) AS created_within_30_days', [$cutoff])
            ->first();

        $total = (int) ($summary->total_tokens ?? 0);
        $revoked = (int) ($summary->revoked_tokens ?? 0);
        $expired = (int) ($summary->expired_tokens ?? 0);

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'total_tokens' => $total,
            'active_tokens' => max(0, $total - $revoked - $expired),
            'revoked_tokens' => $revoked,
            'expired_tokens' => $expired,
            'expiring_within_30_days' => (int) ($summary->expiring_within_30_days ?? 0),
            'recently_used_tokens' => (int) ($summary->recently_used_tokens ?? 0),
            'created_within_30_days' => (int) ($summary->created_within_30_days ?? 0),
        ];
    }

    /**
     * @return array{token:string,record_id:int}
     */
    public function create(int $workspaceId, User $actor, string $name, array $scopes, ?string $expiresAt): array
    {
        $unknownScopes = array_values(array_diff($scopes, self::SCOPES));
        if ($unknownScopes !== []) {
            throw ValidationException::withMessages(['scopes' => 'یکی از Scopeهای انتخاب‌شده پشتیبانی نمی‌شود.']);
        }

        if ($scopes === []) {
            throw ValidationException::withMessages(['scopes' => 'حداقل یک Scope انتخاب کنید.']);
        }

        return DB::transaction(function () use ($workspaceId, $actor, $name, $scopes, $expiresAt): array {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);

            $secret = Str::random(64);
            $prefix = Str::lower(Str::random(12));

            $id = (int) DB::table('api_tokens')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $actor->getKey(),
                'name' => trim($name),
                'token_prefix' => $prefix,
                'token_hash' => Hash::make($secret),
                'scopes' => json_encode(array_values(array_unique($scopes)), JSON_THROW_ON_ERROR),
                'expires_at' => $expiresAt,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'api.token.created', $id, [
                'name' => trim($name),
                'scopes' => array_values(array_unique($scopes)),
                'expires_at' => $expiresAt,
            ]);

            return [
                'record_id' => $id,
                'token' => $prefix.'.'.$secret,
            ];
        });
    }

    public function revoke(int $workspaceId, int $tokenId, User $actor): void
    {
        DB::transaction(function () use ($workspaceId, $tokenId, $actor): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
            $token = DB::table('api_tokens')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $tokenId)
                ->lockForUpdate()
                ->first();

            abort_unless($token, 404);

            if ($token->revoked_at !== null) {
                return;
            }

            DB::table('api_tokens')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $tokenId)
                ->update(['revoked_at' => now(), 'updated_at' => now()]);

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'api.token.revoked', $tokenId, [
                'name' => $token->name,
                'token_prefix' => $token->token_prefix,
            ]);
        });
    }
}
