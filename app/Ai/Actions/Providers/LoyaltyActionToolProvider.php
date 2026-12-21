<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Loyalty\LoyaltyService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LoyaltyActionToolProvider implements ExecutableAiToolProvider
{
    private const TOOLS = [
        'loyalty.tier.create' => 'ایجاد سطح وفاداری',
        'loyalty.reward.create' => 'ایجاد پاداش وفاداری',
        'loyalty.reward.status.set' => 'تغییر وضعیت پاداش وفاداری',
        'loyalty.campaign.draft.create' => 'ایجاد پیش‌نویس کمپین وفاداری',
    ];

    public function __construct(
        private readonly LoyaltyService $loyalty,
        private readonly CurrentTenant $tenantContext,
        private readonly CurrentWorkspace $workspaceContext,
    ) {}

    /** @param array<string, mixed> $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext = []): array
    {
        if ($trustedContext !== [] && $this->workspaceScope($trustedContext) === null) {
            return [];
        }

        $base = [
            'version' => '1.0.0',
            'risk' => 'medium',
            'operation' => 'write',
            'permissions' => ['operations.manage'],
            'scope' => 'workspace',
            'sensitivity' => 'business_write',
            'requires_approval' => true,
            'timeout_ms' => 15_000,
            'rate_limit_per_minute' => 5,
            'idempotency' => 'required',
            'preview_schema' => $this->previewSchema(),
            'output_schema' => $this->outputSchema(),
        ];

        $schemas = [
            'loyalty.tier.create' => [
                'required' => ['code', 'name', 'minimum_points'],
                'properties' => [
                    'code' => ['type' => 'string', 'pattern' => '^[A-Z0-9_-]{2,24}$'],
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100],
                    'minimum_points' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 1000000000],
                    'minimum_lifetime_spend' => ['type' => 'string', 'pattern' => '^[0-9]{1,16}(?:\\.[0-9]{1,4})?$'],
                    'sort_order' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000],
                    'benefits' => ['type' => 'array', 'maxItems' => 20, 'items' => ['type' => 'string', 'maxLength' => 180]],
                    'is_active' => ['type' => 'boolean'],
                ],
            ],
            'loyalty.reward.create' => [
                'required' => ['code', 'name', 'points_cost', 'discount_amount', 'currency'],
                'properties' => [
                    'code' => ['type' => 'string', 'pattern' => '^[A-Z0-9_-]{2,24}$'],
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                    'points_cost' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1000000000],
                    'discount_amount' => ['type' => 'string', 'pattern' => '^[0-9]{1,16}(?:\\.[0-9]{1,4})?$'],
                    'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                    'usage_limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100000000],
                    'starts_at' => ['type' => 'string', 'format' => 'date-time'],
                    'ends_at' => ['type' => 'string', 'format' => 'date-time'],
                    'is_active' => ['type' => 'boolean'],
                ],
            ],
            'loyalty.reward.status.set' => [
                'required' => ['reward_id', 'is_active'],
                'properties' => [
                    'reward_id' => ['type' => 'integer', 'minimum' => 1],
                    'is_active' => ['type' => 'boolean'],
                ],
            ],
            'loyalty.campaign.draft.create' => [
                'required' => ['name', 'bonus_points'],
                'properties' => [
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                    'description' => ['type' => 'string', 'maxLength' => 2000],
                    'bonus_points' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100000000],
                    'starts_at' => ['type' => 'string', 'format' => 'date-time'],
                    'ends_at' => ['type' => 'string', 'format' => 'date-time'],
                    'audience' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'properties' => [
                            'tier_ids' => ['type' => 'array', 'maxItems' => 50, 'items' => ['type' => 'integer', 'minimum' => 1]],
                            'minimum_lifetime_spend' => ['type' => 'string', 'pattern' => '^[0-9]{1,16}(?:\\.[0-9]{1,4})?$'],
                            'minimum_points_balance' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 1000000000],
                        ],
                    ],
                ],
            ],
        ];

        $definitions = [];
        foreach (self::TOOLS as $key => $title) {
            $schema = $schemas[$key];
            $definitions[] = [
                ...$base,
                'key' => $key,
                'title' => $title,
                'description' => 'Manage loyalty program configuration within the active workspace. Campaign creation is draft-only and does not award points or send member communications. Requires explicit preview and approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => $schema['required'],
                    'properties' => $schema['properties'],
                ],
            ];
        }

        return $definitions;
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        if (! isset(self::TOOLS[$toolKey])) {
            throw new AuthorizationException('The requested loyalty action is unavailable.');
        }

        [, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $subject = match ($toolKey) {
            'loyalty.tier.create', 'loyalty.reward.create', 'loyalty.campaign.draft.create' => (string) $arguments['name'],
            'loyalty.reward.status.set' => 'پاداش شماره '.(int) $arguments['reward_id'],
            default => '',
        };
        $subject = trim($subject);
        if ($subject === '') {
            throw ValidationException::withMessages(['name' => 'نام رکورد الزامی است.']);
        }

        return [
            'operation' => $toolKey,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr($subject, 0, 180, 'UTF-8'),
            'summary' => mb_substr(self::TOOLS[$toolKey].' «'.$subject.'»', 0, 400, 'UTF-8'),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $workspaceId = (int) $workspace->getKey();

        $recordId = match ($toolKey) {
            'loyalty.tier.create' => $this->loyalty->storeTier($workspaceId, $actor, $arguments),
            'loyalty.reward.create' => $this->loyalty->storeReward($workspaceId, $actor, $arguments),
            'loyalty.reward.status.set' => (function () use ($workspaceId, $actor, $arguments): int {
                $this->loyalty->setRewardActive($workspaceId, (int) $arguments['reward_id'], $actor, (bool) $arguments['is_active']);

                return (int) $arguments['reward_id'];
            })(),
            'loyalty.campaign.draft.create' => $this->loyalty->storeCampaign($workspaceId, $actor, $arguments),
            default => throw new AuthorizationException('The requested loyalty action is unavailable.'),
        };

        $name = match ($toolKey) {
            'loyalty.tier.create', 'loyalty.reward.create', 'loyalty.campaign.draft.create' => (string) $arguments['name'],
            'loyalty.reward.status.set' => 'پاداش شماره '.(int) $arguments['reward_id'],
            default => '',
        };

        return [
            'record_id' => (int) $recordId,
            'name' => mb_substr(trim($name), 0, 180, 'UTF-8'),
            'kind' => str_starts_with($toolKey, 'loyalty.tier') ? 'tier'
                : (str_starts_with($toolKey, 'loyalty.reward') ? 'reward' : 'campaign'),
            'status' => $toolKey === 'loyalty.campaign.draft.create' ? 'draft_created'
                : (str_ends_with($toolKey, '.status.set') ? 'updated' : 'created'),
        ];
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

        $workspaceIsAvailable = DB::table('workspaces')
            ->where('id', $workspace->getKey())
            ->where('tenant_id', $tenant->getKey())
            ->where('type', 'business')
            ->whereNull('archived_at')
            ->exists();
        $accountIsEnabled = DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists();
        $tenantMembershipIsActive = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists();
        $workspaceMembershipIsActive = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists();

        if (! $workspaceIsAvailable || ! $accountIsEnabled || ! $tenantMembershipIsActive || ! $workspaceMembershipIsActive) {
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
            ?? throw new AuthorizationException('A trusted active business workspace is required.');
    }

    /** @return array<string, mixed> */
    private function previewSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['operation', 'workspace_name', 'subject_name', 'summary'],
            'properties' => [
                'operation' => ['type' => 'string', 'maxLength' => 100],
                'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                'subject_name' => ['type' => 'string', 'maxLength' => 180],
                'summary' => ['type' => 'string', 'maxLength' => 400],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function outputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['record_id', 'name', 'kind', 'status'],
            'properties' => [
                'record_id' => ['type' => 'integer', 'minimum' => 1],
                'name' => ['type' => 'string', 'maxLength' => 180],
                'kind' => ['type' => 'string', 'enum' => ['tier', 'reward', 'campaign']],
                'status' => ['type' => 'string', 'enum' => ['created', 'draft_created', 'updated']],
            ],
        ];
    }
}
