<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Invitations\ReadWorkspaceInvitationSummary;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Auth\Access\AuthorizationException;

final class WorkspaceInvitationSummaryReadToolProvider implements ExecutableAiToolProvider
{
    private const KEY = 'workspace.invitations.summary.read';

    public function __construct(
        private readonly ReadWorkspaceInvitationSummary $invitations,
        private readonly WorkspaceAuthorization $authorization,
        private readonly CurrentTenant $currentTenant,
        private readonly CurrentWorkspace $currentWorkspace,
    ) {}

    /** @param array<string, mixed> $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext = []): array
    {
        if ($trustedContext !== [] && $this->workspaceScope($trustedContext) === null) {
            return [];
        }

        return [[
            'key' => self::KEY,
            'version' => '1.0.0',
            'title' => 'خلاصه وضعیت دعوت اعضا',
            'description' => 'Read aggregate Workspace invitation counts for a user with members.view. Returns only total, pending, accepted, revoked, declined and expired counts. Never returns invitee emails, inviter/recipient identities, invitation IDs, token hashes, acceptance URLs or delivery details. This is read-only and cannot create, resend, accept, decline or revoke an invitation.',
            'operation' => 'read',
            'permissions' => ['members.view'],
            'scope' => 'workspace',
            'sensitivity' => 'workspace_membership_metadata',
            'risk' => 'low',
            'requires_approval' => false,
            'timeout_ms' => 10_000,
            'rate_limit_per_minute' => 8,
            'idempotency' => 'not_required',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => [],
                'properties' => [],
            ],
            'output_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => [
                    'workspace_name',
                    'total',
                    'pending',
                    'accepted',
                    'revoked',
                    'declined',
                    'expired',
                ],
                'properties' => [
                    'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                    'total' => ['type' => 'integer', 'minimum' => 0],
                    'pending' => ['type' => 'integer', 'minimum' => 0],
                    'accepted' => ['type' => 'integer', 'minimum' => 0],
                    'revoked' => ['type' => 'integer', 'minimum' => 0],
                    'declined' => ['type' => 'integer', 'minimum' => 0],
                    'expired' => ['type' => 'integer', 'minimum' => 0],
                ],
            ],
        ]];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        if ($toolKey !== self::KEY) {
            throw new AuthorizationException('The requested Workspace invitation reader is unavailable.');
        }

        [$actor, $tenant, $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $this->authorization->assertCanManage(
            $workspace,
            $tenant,
            $actor,
            false,
            'members.view',
        );

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            ...$this->invitations->execute($tenant, $workspace),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        throw new AuthorizationException('Workspace invitation readers cannot execute write operations.');
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}|null
     */
    private function workspaceScope(array $trustedContext): ?array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (($trustedContext['conversation_scope'] ?? null) !== 'workspace'
            || ! $actor instanceof User
            || ! $tenant instanceof Tenant
            || ! $workspace instanceof Workspace
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || $this->currentTenant->id() !== (int) $tenant->getKey()
            || $this->currentWorkspace->id() !== (int) $workspace->getKey()) {
            return null;
        }

        $activeWorkspace = Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspace->getKey())
            ->first();

        if (! $activeWorkspace || ! $activeWorkspace->isBusiness() || $activeWorkspace->isArchived()) {
            return null;
        }

        return [$actor, $tenant, $activeWorkspace];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function workspaceScopeOrFail(array $trustedContext): array
    {
        return $this->workspaceScope($trustedContext)
            ?? throw new AuthorizationException('A trusted active business Workspace is required.');
    }
}
