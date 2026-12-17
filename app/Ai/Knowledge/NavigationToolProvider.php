<?php

namespace App\Ai\Knowledge;

use App\Ai\Contracts\AiToolProvider;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;

final class NavigationToolProvider implements AiToolProvider
{
    public function __construct(
        private readonly CurrentTenant $tenantContext,
        private readonly CurrentWorkspace $workspaceContext,
        private readonly NavigationTargetRegistry $registry,
    ) {}

    /** @param array<string, mixed> $trustedContext
     * @return array<int, array<string, mixed>>
     */
    public function definitions(array $trustedContext): array
    {
        $targets = $this->authorizedTargets($trustedContext);

        if ($targets === []) {
            return [];
        }

        $keys = array_values(array_filter(array_map(
            static fn (array $target): mixed => $target['key'] ?? null,
            $targets,
        ), 'is_string'));

        if ($keys === []) {
            return [];
        }

        $labels = array_values(array_filter(array_map(
            static fn (array $target): mixed => $target['label'] ?? null,
            $targets,
        ), 'is_string'));

        return [[
            'key' => 'navigation.open',
            'description' => 'Open one registered Lenya page that the current authenticated user is authorized to access. Choose only an exact target_key from the enum. The server rechecks current workspace or personal-account scope and returns an internal navigation target; it never accepts arbitrary URLs or performs a business operation.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'target_key' => [
                        'type' => 'string',
                        'enum' => $keys,
                        'description' => 'Registered destination key. Available pages: '.implode('، ', $labels),
                    ],
                ],
                'required' => ['target_key'],
            ],
            'requires_approval' => false,
        ]];
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        if ($toolKey !== 'navigation.open' || ! is_string($arguments['target_key'] ?? null)) {
            throw new AuthorizationException('A registered navigation target is required.');
        }

        $targetKey = $arguments['target_key'];

        foreach ($this->authorizedTargets($trustedContext) as $target) {
            if (($target['key'] ?? null) === $targetKey) {
                return [
                    'target' => [
                        'id' => $targetKey,
                        'label' => (string) $target['label'],
                        'scope' => (string) $target['scope'],
                    ],
                ];
            }
        }

        throw new AuthorizationException('The requested navigation target is unavailable to this user.');
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<int, array<string, mixed>>
     */
    private function authorizedTargets(array $trustedContext): array
    {
        $user = $trustedContext['user'] ?? null;

        if (! $user instanceof User) {
            return [];
        }

        $scope = $trustedContext['conversation_scope'] ?? null;

        if ($scope === 'private') {
            if (
                ($trustedContext['tenant'] ?? null) !== null
                || ($trustedContext['workspace'] ?? null) !== null
                || ($trustedContext['tenant_id'] ?? null) !== null
                || ($trustedContext['workspace_id'] ?? null) !== null
                || ($trustedContext['conversation_tenant_id'] ?? null) !== null
                || ($trustedContext['conversation_workspace_id'] ?? null) !== null
            ) {
                return [];
            }

            return $this->registry->forPrivateUser($user)['targets'];
        }

        if ($scope !== 'workspace') {
            return [];
        }

        $tenantId = $this->tenantContext->id();
        $workspaceId = $this->workspaceContext->id();

        if (
            ! $tenantId
            || ! $workspaceId
            || (int) ($trustedContext['tenant_id'] ?? 0) !== $tenantId
            || (int) ($trustedContext['workspace_id'] ?? 0) !== $workspaceId
        ) {
            return [];
        }

        try {
            $result = $this->registry->forUser($user);
        } catch (AuthorizationException) {
            return [];
        }

        return is_array($result['targets'] ?? null) ? $result['targets'] : [];
    }
}
