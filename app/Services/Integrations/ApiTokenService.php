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

    private function context(int $workspaceId, User $actor, bool $write = true): array
    {
        $tenant = $this->currentTenant->require();
        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId)
            ->firstOrFail();

        $actorQuery = DB::table('users')->where('id', $actor->getKey());

        if (DB::transactionLevel() > 0) {
            $actorQuery->lockForUpdate();
        }

        $actorRecord = $actorQuery->first(['disabled_at']);

        if (! $actorRecord || $actorRecord->disabled_at !== null) {
            throw new AuthorizationException('An active account is required to manage API tokens.');
        }

        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);

        $tenantMembership = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists();

        $membership = $tenantMembership
            ? DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->first()
            : null;

        if (! $membership) {
            throw new AuthorizationException('عضویت فعال در این فضای کاری لازم است.');
        }

        $role = (string) $membership->role;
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
        );

        return [$tenant, $workspace];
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
