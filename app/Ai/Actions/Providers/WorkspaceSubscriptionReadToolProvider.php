<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Plans\PlanPresentation;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class WorkspaceSubscriptionReadToolProvider implements ExecutableAiToolProvider
{
    private const CURRENT_KEY = 'subscription.current.summary.read';

    private const PLANS_KEY = 'subscription.plans.catalog.read';

    public function __construct(
        private readonly EntitlementService $entitlements,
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

        return [
            [
                'key' => self::CURRENT_KEY,
                'version' => '1.0.0',
                'title' => 'وضعیت اشتراک و سهمیه‌ها',
                'description' => 'Read the active Tenant subscription summary for its owner only. Requires an authenticated Tenant owner, an active business Workspace conversation and subscription.manage. Returns plan name/code, subscription status and dates, cancellation-at-period-end flag, personal-finance availability and business-workspace quota usage. Never returns Tenant/Workspace/Subscription/Plan IDs, payment history, invoices, provider identifiers, payment credentials or writable Workspace IDs. This is read-only and cannot change, cancel, renew or pay for a subscription.',
                'operation' => 'read',
                'permissions' => ['subscription.manage'],
                'allowed_roles' => ['owner'],
                'scope' => 'workspace',
                'sensitivity' => 'billing_read',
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
                    'required' => [
                        'has_subscription',
                        'is_effective',
                        'plan_code',
                        'plan_name',
                        'plan_tagline',
                        'plan_level',
                        'status',
                        'starts_at',
                        'ends_at',
                        'cancel_at_period_end',
                        'personal_finance_enabled',
                        'business_workspace_quota_mode',
                        'business_workspace_quota_limit',
                        'business_workspaces_used',
                        'business_workspaces_remaining',
                        'business_workspace_quota_exceeded',
                    ],
                    'properties' => [
                        'has_subscription' => ['type' => 'boolean'],
                        'is_effective' => ['type' => 'boolean'],
                        'plan_code' => ['type' => 'string', 'maxLength' => 80],
                        'plan_name' => ['type' => 'string', 'maxLength' => 160],
                        'plan_tagline' => ['type' => 'string', 'maxLength' => 240],
                        'plan_level' => ['type' => 'integer', 'minimum' => 0],
                        'status' => ['type' => 'string', 'maxLength' => 32],
                        'starts_at' => ['type' => 'string', 'maxLength' => 40],
                        'ends_at' => ['type' => 'string', 'maxLength' => 40],
                        'cancel_at_period_end' => ['type' => 'boolean'],
                        'personal_finance_enabled' => ['type' => 'boolean'],
                        'business_workspace_quota_mode' => ['type' => 'string', 'enum' => ['none', 'limited', 'multi']],
                        'business_workspace_quota_limit' => ['type' => 'string', 'maxLength' => 32],
                        'business_workspaces_used' => ['type' => 'integer', 'minimum' => 0],
                        'business_workspaces_remaining' => ['type' => 'string', 'maxLength' => 32],
                        'business_workspace_quota_exceeded' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                'key' => self::PLANS_KEY,
                'version' => '1.0.0',
                'title' => 'مقایسه پلن‌های منتشرشده',
                'description' => 'Read the currently active and published subscription plan catalogue for the authenticated Tenant owner. Includes user-facing plan name/description, level, monthly and yearly prices in their stored currency, business-workspace quota and personal-finance availability. The current plan remains visible even if it is no longer published. Payment-provider settings, checkout availability, gateway identifiers, plan/entitlement IDs and purchase URLs are excluded. This tool cannot purchase, switch, downgrade or cancel a plan.',
                'operation' => 'read',
                'permissions' => ['subscription.manage'],
                'allowed_roles' => ['owner'],
                'scope' => 'workspace',
                'sensitivity' => 'billing_read',
                'risk' => 'low',
                'requires_approval' => false,
                'timeout_ms' => 15_000,
                'rate_limit_per_minute' => 4,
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
                    'required' => ['total', 'returned', 'truncated', 'current_plan_code', 'plans'],
                    'properties' => [
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'returned' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 20],
                        'truncated' => ['type' => 'boolean'],
                        'current_plan_code' => ['type' => 'string', 'maxLength' => 80],
                        'plans' => [
                            'type' => 'array',
                            'maxItems' => 20,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => [
                                    'code',
                                    'name',
                                    'tagline',
                                    'description',
                                    'level',
                                    'monthly_price_amount',
                                    'yearly_price_amount',
                                    'currency',
                                    'tax_inclusive',
                                    'business_workspace_quota_mode',
                                    'business_workspace_quota_limit',
                                    'personal_finance_enabled',
                                    'is_current',
                                ],
                                'properties' => [
                                    'code' => ['type' => 'string', 'maxLength' => 80],
                                    'name' => ['type' => 'string', 'maxLength' => 160],
                                    'tagline' => ['type' => 'string', 'maxLength' => 240],
                                    'description' => ['type' => 'string', 'maxLength' => 2000],
                                    'level' => ['type' => 'integer', 'minimum' => 0],
                                    'monthly_price_amount' => ['type' => 'integer', 'minimum' => 0],
                                    'yearly_price_amount' => ['type' => 'integer', 'minimum' => 0],
                                    'currency' => ['type' => 'string', 'maxLength' => 3],
                                    'tax_inclusive' => ['type' => 'boolean'],
                                    'business_workspace_quota_mode' => ['type' => 'string', 'enum' => ['none', 'limited', 'multi']],
                                    'business_workspace_quota_limit' => ['type' => 'string', 'maxLength' => 32],
                                    'personal_finance_enabled' => ['type' => 'boolean'],
                                    'is_current' => ['type' => 'boolean'],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        if (! in_array($toolKey, [self::CURRENT_KEY, self::PLANS_KEY], true)) {
            throw new AuthorizationException('The requested subscription reader is unavailable.');
        }

        [$actor, $tenant, $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $this->authorization->assertCanManage(
            $workspace,
            $tenant,
            $actor,
            false,
            'subscription.manage',
        );

        $snapshot = $this->entitlements->snapshotForTenant($tenant);

        return $toolKey === self::CURRENT_KEY
            ? $this->currentSubscriptionSummary($snapshot)
            : $this->publishedPlansSummary($snapshot);
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        throw new AuthorizationException('Subscription readers cannot execute write operations.');
    }

    /** @param array<string, mixed> $snapshot
     * @return array<string, mixed>
     */
    private function currentSubscriptionSummary(array $snapshot): array
    {
        $subscription = is_array($snapshot['subscription'] ?? null)
            ? $snapshot['subscription']
            : [];
        $isEffective = ($subscription['is_effective'] ?? false) === true;
        $plan = $isEffective && is_array($subscription['plan'] ?? null)
            ? $subscription['plan']
            : [];
        $quota = is_array($snapshot['quotas'][EntitlementService::QUOTA_BUSINESS_WORKSPACES] ?? null)
            ? $snapshot['quotas'][EntitlementService::QUOTA_BUSINESS_WORKSPACES]
            : [];
        $mode = in_array($quota['mode'] ?? null, ['none', 'limited', 'multi'], true)
            ? $quota['mode']
            : 'none';
        $limit = $quota['limit'] ?? 0;
        $remaining = $quota['remaining'] ?? 0;
        $features = is_array($snapshot['features'] ?? null) ? $snapshot['features'] : [];
        $personalFinance = is_array($features[EntitlementService::FEATURE_PERSONAL_FINANCE] ?? null)
            ? $features[EntitlementService::FEATURE_PERSONAL_FINANCE]
            : [];

        return [
            'has_subscription' => $subscription !== [],
            'is_effective' => $isEffective,
            'plan_code' => mb_substr((string) ($plan['code'] ?? ''), 0, 80, 'UTF-8'),
            'plan_name' => mb_substr((string) ($plan['name'] ?? ''), 0, 160, 'UTF-8'),
            'plan_tagline' => mb_substr((string) ($plan['tagline'] ?? ''), 0, 240, 'UTF-8'),
            'plan_level' => max(0, (int) ($plan['level'] ?? 0)),
            'status' => mb_substr((string) ($subscription['status'] ?? ''), 0, 32, 'UTF-8'),
            'starts_at' => (string) ($subscription['starts_at'] ?? ''),
            'ends_at' => (string) ($subscription['ends_at'] ?? ''),
            'cancel_at_period_end' => ($subscription['cancel_at_period_end'] ?? false) === true,
            'personal_finance_enabled' => $this->entitlementEnabled($personalFinance),
            'business_workspace_quota_mode' => $mode,
            'business_workspace_quota_limit' => $limit === null ? 'نامحدود' : (string) max(0, (int) $limit),
            'business_workspaces_used' => max(0, (int) ($quota['used'] ?? 0)),
            'business_workspaces_remaining' => $remaining === null ? 'نامحدود' : (string) max(0, (int) $remaining),
            'business_workspace_quota_exceeded' => ($quota['exceeded'] ?? false) === true,
        ];
    }

    /** @param array<string, mixed> $snapshot
     * @return array<string, mixed>
     */
    private function publishedPlansSummary(array $snapshot): array
    {
        $subscription = is_array($snapshot['subscription'] ?? null)
            ? $snapshot['subscription']
            : [];
        $isEffective = ($subscription['is_effective'] ?? false) === true;
        $currentPlan = $isEffective && is_array($subscription['plan'] ?? null)
            ? $subscription['plan']
            : [];
        $currentPlanCode = (string) ($currentPlan['code'] ?? '');
        $currentPlanId = isset($currentPlan['id'])
            ? (int) $currentPlan['id']
            : null;

        $query = Plan::query()
            ->where('is_active', true)
            ->where(function ($query) use ($currentPlanId): void {
                $query->where('is_published', true);

                if ($currentPlanId !== null) {
                    $query->orWhereKey($currentPlanId);
                }
            });

        $total = (clone $query)->count();
        $plans = $query
            ->with('entitlements')
            ->orderBy('sort_order')
            ->orderBy('level')
            ->limit(20)
            ->get();

        return [
            'total' => $total,
            'returned' => $plans->count(),
            'truncated' => $total > $plans->count(),
            'current_plan_code' => $currentPlanCode,
            'plans' => $plans->map(function (Plan $plan) use ($currentPlanCode): array {
                $presentation = PlanPresentation::resolve($plan);
                $businessQuota = $plan->entitlements
                    ->firstWhere('feature_key', EntitlementService::QUOTA_BUSINESS_WORKSPACES)?->value;
                $quotaMode = ($businessQuota['mode'] ?? null) === 'multi'
                    ? 'multi'
                    : (((int) ($businessQuota['limit'] ?? 0)) > 0 ? 'limited' : 'none');
                $personalFinance = $plan->entitlements
                    ->firstWhere('feature_key', EntitlementService::FEATURE_PERSONAL_FINANCE)?->value;
                $limit = $businessQuota['limit'] ?? 0;

                return [
                    'code' => mb_substr((string) $plan->code, 0, 80, 'UTF-8'),
                    'name' => mb_substr((string) $presentation['name'], 0, 160, 'UTF-8'),
                    'tagline' => mb_substr((string) ($presentation['tagline'] ?? ''), 0, 240, 'UTF-8'),
                    'description' => mb_substr((string) ($presentation['description'] ?? ''), 0, 2000, 'UTF-8'),
                    'level' => max(0, (int) $plan->level),
                    'monthly_price_amount' => max(0, (int) $plan->price_amount),
                    'yearly_price_amount' => max(0, (int) $plan->yearly_price_amount),
                    'currency' => strtoupper((string) $plan->price_currency),
                    'tax_inclusive' => (bool) $plan->tax_inclusive,
                    'business_workspace_quota_mode' => $quotaMode,
                    'business_workspace_quota_limit' => $quotaMode === 'multi'
                        ? 'نامحدود'
                        : (string) max(0, (int) $limit),
                    'personal_finance_enabled' => $this->entitlementEnabled(
                        is_array($personalFinance) ? $personalFinance : [],
                    ),
                    'is_current' => $currentPlanCode !== '' && $currentPlanCode === (string) $plan->code,
                ];
            })->values()->all(),
        ];
    }

    /** @param array<string, mixed> $entitlement */
    private function entitlementEnabled(array $entitlement): bool
    {
        if (array_key_exists('enabled', $entitlement)) {
            return $entitlement['enabled'] === true;
        }

        if (($entitlement['mode'] ?? null) === 'multi') {
            return true;
        }

        return isset($entitlement['limit']) && is_numeric($entitlement['limit'])
            && (int) $entitlement['limit'] > 0;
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

        $accountIsEnabled = DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists();

        $tenantOwner = $accountIsEnabled && DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('role', 'owner')
            ->where('status', 'active')
            ->exists();

        if (! $tenantOwner) {
            return null;
        }

        $activeWorkspace = Workspace::query()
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
            ?? throw new AuthorizationException('A trusted active Tenant-owner Workspace is required.');
    }
}
