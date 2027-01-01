<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Integrations\WebhookService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;

final class WorkspaceWebhookStatusReadToolProvider implements ExecutableAiToolProvider
{
    private const KEY = 'integrations.webhook.delivery.summary.read';

    public function __construct(
        private readonly WebhookService $webhooks,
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
            'title' => 'خلاصه وضعیت تحویل Webhookها',
            'description' => 'Read aggregate counts of webhook deliveries in the last 30 days. Requires operations.view and Workspace-wide access. Endpoint URLs, event subscriptions, signing secrets, payloads, response codes, error text and per-delivery identifiers are never returned. This read tool cannot create, disable, rotate, retry or send a webhook.',
            'operation' => 'read',
            'permissions' => ['operations.view'],
            'allowed_roles' => ['owner', 'admin', 'manager'],
            'scope' => 'workspace',
            'sensitivity' => 'business_operational',
            'risk' => 'low',
            'requires_approval' => false,
            'timeout_ms' => 10_000,
            'rate_limit_per_minute' => 6,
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
                'required' => ['workspace_name', 'period_days', 'total_deliveries', 'by_status'],
                'properties' => [
                    'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                    'period_days' => ['type' => 'integer', 'enum' => [30]],
                    'total_deliveries' => ['type' => 'integer', 'minimum' => 0],
                    'by_status' => [
                        'type' => 'array',
                        'minItems' => 5,
                        'maxItems' => 6,
                        'items' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['status', 'count'],
                            'properties' => [
                                'status' => ['type' => 'string', 'enum' => ['queued', 'sending', 'retrying', 'delivered', 'failed', 'other']],
                                'count' => ['type' => 'integer', 'minimum' => 0],
                            ],
                        ],
                    ],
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
            throw new AuthorizationException('The requested Webhook status tool is unavailable.');
        }

        [, , $workspace] = $this->workspaceScopeOrFail($trustedContext);

        return $this->webhooks->assistantDeliveryStatusSummary(
            (int) $workspace->getKey(),
            $trustedContext['user'],
        );
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        throw new AuthorizationException('Webhook status readers cannot execute write operations.');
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
            || ! $workspace->isBusiness()
            || $workspace->isArchived()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || $this->currentTenant->id() !== (int) $tenant->getKey()
            || $this->currentWorkspace->id() !== (int) $workspace->getKey()) {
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
            ?? throw new AuthorizationException('A trusted active business Workspace is required.');
    }
}
