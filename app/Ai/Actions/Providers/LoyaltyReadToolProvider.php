<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Contracts\AiToolProvider;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Loyalty\LoyaltyService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspaceWideAccess;
use App\Support\Workspaces\WorkspaceProfileAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

final class LoyaltyReadToolProvider implements AiToolProvider
{
    public function __construct(
        private readonly LoyaltyService $loyalty,
        private readonly CurrentTenant $tenantContext,
        private readonly CurrentWorkspace $workspaceContext,
        private readonly WorkspacePermission $permissions,
        private readonly WorkspaceProfileAccess $profileAccess,
        private readonly WorkspaceWideAccess $workspaceWideAccess,
    ) {}

    /** @param array<string, mixed> $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext): array
    {
        if ($trustedContext !== [] && $this->workspaceScope($trustedContext) === null) {
            return [];
        }

        $definitions = [[
            'key' => 'loyalty.overview.read',
            'description' => 'Read the active Workspace loyalty program, tiers, reward definitions, campaign status and aggregate points analytics. Never returns member records, party identities, contact details, private balances by member or internal database IDs.',
            'operation' => 'read',
            'permissions' => ['operations.view'],
            'scope' => 'workspace',
            'sensitivity' => 'business_aggregates',
            'requires_approval' => false,
            'timeout_ms' => 15_000,
            'rate_limit_per_minute' => 6,
            'idempotency' => 'not_required',
            'parameters' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => [],
                'properties' => [],
            ],
        ]];

        if ($trustedContext !== [] && $this->workspaceManagerScope($trustedContext) !== null) {
            $definitions[] = [
                'key' => 'loyalty.member.balance.read',
                'description' => 'Read the balance and tier status for one exact loyalty member number. This manager-only lookup requires operations.manage and workspace-wide access. It returns member number, membership status, points balance, tier label and join date only; never returns customer name, phone, email, party or membership IDs, ledger entries, redemption details or monetary information. Do not search by customer name or contact details.',
                'operation' => 'read',
                'permissions' => ['operations.manage'],
                'scope' => 'workspace',
                'sensitivity' => 'business_sensitive',
                'requires_approval' => false,
                'timeout_ms' => 10_000,
                'rate_limit_per_minute' => 8,
                'idempotency' => 'not_required',
                'parameters' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['member_number'],
                    'properties' => [
                        'member_number' => [
                            'type' => 'string',
                            'minLength' => 15,
                            'maxLength' => 15,
                            'pattern' => '^LC-[A-F0-9]{12}
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        if ($toolKey === 'loyalty.member.balance.read') {
            [$actor, $tenant, $workspace] = $this->workspaceManagerScopeOrFail($trustedContext);
            $memberNumber = $arguments['member_number'] ?? null;

            if (
                array_keys($arguments) !== ['member_number']
                || ! is_string($memberNumber)
                || preg_match('/^LC-[A-F0-9]{12}$/D', strtoupper(trim($memberNumber))) !== 1
            ) {
                throw ValidationException::withMessages([
                    'member_number' => 'شماره عضویت معتبر باشگاه لازم است.',
                ]);
            }

            $rateLimitKey = implode(':', [
                'ai-loyalty-member-balance',
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
            ]);

            if (RateLimiter::tooManyAttempts($rateLimitKey, 8)) {
                throw ValidationException::withMessages([
                    'member_number' => 'محدودیت موقت بررسی موجودی اعضای باشگاه فعال شده است.',
                ]);
            }

            RateLimiter::hit($rateLimitKey, 60);

            return $this->loyalty->assistantMemberBalance(
                (int) $workspace->getKey(),
                strtoupper(trim($memberNumber)),
                $actor,
            );
        }

        if ($toolKey !== 'loyalty.overview.read') {
            throw new AuthorizationException('The requested loyalty read is unavailable.');
        }

        [, , $workspace] = $this->workspaceScopeOrFail($trustedContext);

        return $this->loyalty->assistantOverview(
            (int) $workspace->getKey(),
            $trustedContext['user'],
        );
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}|null
     */
    private function workspaceScope(array $trustedContext): ?array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (
            ($trustedContext['conversation_scope'] ?? null) !== 'workspace'
            || ! $actor instanceof User
            || ! $tenant instanceof Tenant
            || ! $workspace instanceof Workspace
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || (int) ($trustedContext['tenant_id'] ?? 0) !== (int) $tenant->getKey()
            || (int) ($trustedContext['workspace_id'] ?? 0) !== (int) $workspace->getKey()
            || $this->tenantContext->id() !== (int) $tenant->getKey()
            || $this->workspaceContext->id() !== (int) $workspace->getKey()
            || ! $workspace->isBusiness()
            || $workspace->isArchived()
        ) {
            return null;
        }

        try {
            $this->profileAccess->assertSupportsModule($workspace, 'operations');
        } catch (AuthorizationException) {
            return null;
        }

        $tenantMember = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->exists();

        $membership = $tenantMember
            ? DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->first()
            : null;

        if (
            ! $membership
            || ! $this->permissions->allows(
                (string) $membership->role,
                'operations.view',
                (int) $workspace->getKey(),
            )
        ) {
            return null;
        }

        return [$actor, $tenant, $workspace];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}|null
     */
    private function workspaceManagerScope(array $trustedContext): ?array
    {
        $scope = $this->workspaceScope($trustedContext);

        if ($scope === null) {
            return null;
        }

        [$actor, $tenant, $workspace] = $scope;
        $role = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');

        if (! is_string($role)
            || ! $this->permissions->allows($role, 'operations.manage', (int) $workspace->getKey())) {
            return null;
        }

        try {
            $this->workspaceWideAccess->assert(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                $role,
            );
        } catch (AuthorizationException) {
            return null;
        }

        return $scope;
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function workspaceManagerScopeOrFail(array $trustedContext): array
    {
        return $this->workspaceManagerScope($trustedContext)
            ?? throw new AuthorizationException('Workspace-wide loyalty member access requires operations.manage.');
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function workspaceScopeOrFail(array $trustedContext): array
    {
        return $this->workspaceScope($trustedContext)
            ?? throw new AuthorizationException('A trusted authorized loyalty Workspace is required.');
    }
}
,
                        ],
                    ],
                ],
            ];
        }

        return $definitions;
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        if ($toolKey !== 'loyalty.overview.read') {
            throw new AuthorizationException('The requested loyalty read is unavailable.');
        }

        [, , $workspace] = $this->workspaceScopeOrFail($trustedContext);

        return $this->loyalty->assistantOverview(
            (int) $workspace->getKey(),
            $trustedContext['user'],
        );
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}|null
     */
    private function workspaceScope(array $trustedContext): ?array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (
            ($trustedContext['conversation_scope'] ?? null) !== 'workspace'
            || ! $actor instanceof User
            || ! $tenant instanceof Tenant
            || ! $workspace instanceof Workspace
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || (int) ($trustedContext['tenant_id'] ?? 0) !== (int) $tenant->getKey()
            || (int) ($trustedContext['workspace_id'] ?? 0) !== (int) $workspace->getKey()
            || $this->tenantContext->id() !== (int) $tenant->getKey()
            || $this->workspaceContext->id() !== (int) $workspace->getKey()
            || ! $workspace->isBusiness()
            || $workspace->isArchived()
        ) {
            return null;
        }

        try {
            $this->profileAccess->assertSupportsModule($workspace, 'operations');
        } catch (AuthorizationException) {
            return null;
        }

        $tenantMember = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->exists();

        $membership = $tenantMember
            ? DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->first()
            : null;

        if (
            ! $membership
            || ! $this->permissions->allows(
                (string) $membership->role,
                'operations.view',
                (int) $workspace->getKey(),
            )
        ) {
            return null;
        }

        return [$actor, $tenant, $workspace];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function workspaceScopeOrFail(array $trustedContext): array
    {
        return $this->workspaceScope($trustedContext)
            ?? throw new AuthorizationException('A trusted authorized loyalty Workspace is required.');
    }
}
