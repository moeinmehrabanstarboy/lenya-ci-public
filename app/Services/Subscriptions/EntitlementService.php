<?php

namespace App\Services\Subscriptions;

use App\Models\Branch;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionRewardGrant;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Plans\PlanPresentation;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EntitlementService
{
    public const FEATURE_PERSONAL_FINANCE = 'personal_finance';

    public const QUOTA_BUSINESS_WORKSPACES = 'business_workspaces';

    /**
     * Resolve the shared business workspace capacity from a central Plan record.
     *
     * @return array{mode: 'none'|'limited'|'multi', limit: int|null}
     */
    public function workspaceQuotaDefinition(Plan $plan): array
    {
        $entitlements = $plan->relationLoaded('entitlements')
            ? $plan->entitlements
            : $plan->entitlements()->get();

        $value = $entitlements
            ->firstWhere('feature_key', self::QUOTA_BUSINESS_WORKSPACES)?->value;

        if (! is_array($value)) {
            throw ValidationException::withMessages([
                'plan' => 'سهمیه فضای کسب‌وکار برای این پلن تعریف نشده یا معتبر نیست.',
            ]);
        }

        if (($value['mode'] ?? null) === 'multi') {
            return ['mode' => 'multi', 'limit' => null];
        }

        $limit = $value['limit'] ?? null;

        if (! is_int($limit) || $limit < 0) {
            throw ValidationException::withMessages([
                'plan' => 'تنظیم سهمیه فضای کسب‌وکار برای این پلن معتبر نیست.',
            ]);
        }

        return [
            'mode' => $limit === 0 ? 'none' : 'limited',
            'limit' => $limit,
        ];
    }

    /**
     * A downgrade is based on both product level and actual workspace capacity.
     * This preserves correct behavior for legacy plans whose numeric levels do
     * not describe the capacity of the new published catalog.
     */
    public function isPlanDowngrade(Plan $currentPlan, Plan $targetPlan): bool
    {
        if ((int) $targetPlan->level < (int) $currentPlan->level) {
            return true;
        }

        $current = $this->workspaceQuotaDefinition($currentPlan);
        $target = $this->workspaceQuotaDefinition($targetPlan);

        if ($current['mode'] === 'multi') {
            return $target['mode'] !== 'multi';
        }

        if ($target['mode'] === 'multi') {
            return false;
        }

        return ($target['limit'] ?? 0) < ($current['limit'] ?? 0);
    }

    /**
     * Resolve the authoritative subscription snapshot for the active Tenant.
     * Consumers should use this service instead of interpreting plan rows
     * independently in controllers or frontend-facing middleware.
     *
     * @return array<string, mixed>
     */
    public function snapshotForTenant(Tenant $tenant): array
    {
        $this->assertActiveTenant($tenant);

        $effectiveSubscription = $this->activeSubscription($tenant);
        $subscription = $effectiveSubscription
            ?? Subscription::withoutGlobalScopes()
                ->with('plan')
                ->where('tenant_id', $tenant->getKey())
                ->orderByDesc('id')
                ->first();
        $features = [];

        $features = $this->effectiveFeatures($tenant, $effectiveSubscription);

        $businessWorkspaceEntitlement = $features[self::QUOTA_BUSINESS_WORKSPACES] ?? [];
        $mode = ($businessWorkspaceEntitlement['mode'] ?? null) === 'multi'
            ? 'multi'
            : (((int) ($businessWorkspaceEntitlement['limit'] ?? 0)) > 0 ? 'limited' : 'none');
        $limit = $mode === 'multi'
            ? null
            : (isset($businessWorkspaceEntitlement['limit'])
                ? max(0, (int) $businessWorkspaceEntitlement['limit'])
                : 0);
        $businessWorkspaceIds = Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('type', 'business')
            ->orderBy('created_at')
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id);
        $used = $businessWorkspaceIds->count();
        // Honor an owner's explicit retained-workspace selection after a
        // downgrade. The snapshot is the shared source for dashboard cards,
        // reports and navigation, so it must match write authorization.
        $writableIds = $effectiveSubscription !== null
            ? $this->writableBusinessWorkspaceIds($tenant)
            : collect();

        $planPresentation = $subscription?->plan
            ? PlanPresentation::resolve($subscription->plan)
            : null;

        return [
            'tenant_id' => (int) $tenant->getKey(),
            'subscription' => $subscription ? [
                'is_effective' => $effectiveSubscription !== null,
                'id' => (int) $subscription->getKey(),
                'status' => $subscription->status,
                'plan' => $subscription->plan ? [
                    'id' => (int) $subscription->plan->getKey(),
                    'code' => $subscription->plan->code,
                    'is_published' => (bool) $subscription->plan->is_published,
                    'name' => $planPresentation['name'],
                    'tagline' => $planPresentation['tagline'],
                    'level' => (int) $subscription->plan->level,
                ] : null,
                'starts_at' => $subscription->starts_at?->toIso8601String(),
                'ends_at' => $subscription->ends_at?->toIso8601String(),
                'cancel_at_period_end' => (bool) $subscription->cancel_at_period_end,
            ] : null,
            'features' => $features,
            'writable_business_workspace_ids' => $writableIds->all(),
            'quotas' => [
                'business_workspaces' => [
                    'mode' => $mode,
                    'limit' => $limit,
                    'used' => $used,
                    'remaining' => $limit === null ? null : max(0, $limit - $used),
                    'exceeded' => $limit !== null && $used > $limit,
                ],
            ],
        ];
    }

    /**
     * Resolve one feature using the canonical server-side entitlement rules.
     */
    public function allows(
        Tenant $tenant,
        string $featureKey,
        ?Workspace $workspace = null,
        bool $forWrite = false,
    ): bool {
        $this->assertActiveTenant($tenant);

        if ($workspace && (int) $workspace->tenant_id !== (int) $tenant->getKey()) {
            throw new AuthorizationException('Workspace does not belong to the active tenant.');
        }

        $subscription = $this->activeSubscription($tenant, $forWrite);
        $value = $this->effectiveFeatures($tenant, $subscription)[$featureKey] ?? null;

        if (! is_array($value)) {
            return false;
        }

        if (array_key_exists('enabled', $value)) {
            return $value['enabled'] === true;
        }

        if (($value['mode'] ?? null) === 'multi') {
            return true;
        }

        return isset($value['limit']) && is_numeric($value['limit'])
            && (int) $value['limit'] > 0;
    }

    /**
     * Fail closed when a feature is not included in the active subscription.
     */
    public function assertFeature(
        Tenant $tenant,
        string $featureKey,
        ?Workspace $workspace = null,
        bool $forWrite = false,
    ): void {
        if (! $this->allows($tenant, $featureKey, $workspace, $forWrite)) {
            throw new AuthorizationException(
                'The requested feature is not included in the active subscription.'
            );
        }
    }

    private function activeSubscription(Tenant $tenant, bool $lock = false): ?Subscription
    {
        $query = Subscription::withoutGlobalScopes()
            ->with(['plan.entitlements'])
            ->where('tenant_id', $tenant->getKey())
            ->where('status', Subscription::STATUS_ACTIVE)
            ->where('starts_at', '<=', now())
            ->where(function ($query): void {
                $query->whereNull('ends_at')
                    ->orWhere('ends_at', '>', now());
            });

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    private function assertActiveTenant(Tenant $tenant): void
    {
        if (app(CurrentTenant::class)->id() !== (int) $tenant->getKey()) {
            throw new AuthorizationException(
                'The active tenant does not match the entitlement owner.'
            );
        }
    }

    /**
     * Enforce a business-workspace quota inside the caller's transaction.
     * The tenant's subscription row is locked to serialize quota checks.
     */
    public function assertCanCreateBusinessWorkspace(Tenant $tenant): void
    {
        $this->assertActiveTenant($tenant);

        $subscription = Subscription::withoutGlobalScopes()
            ->with(['plan.entitlements'])
            ->where('tenant_id', $tenant->getKey())
            ->where('status', Subscription::STATUS_ACTIVE)
            ->where('starts_at', '<=', now())
            ->where(function ($query): void {
                $query->whereNull('ends_at')
                    ->orWhere('ends_at', '>', now());
            })
            ->lockForUpdate()
            ->first();

        if (! $subscription || ! $subscription->plan) {
            throw ValidationException::withMessages([
                'plan' => 'برای این فضای حساب اشتراک فعال پیدا نشد.',
            ]);
        }

        $value = $this->effectiveFeatures($tenant, $subscription)[self::QUOTA_BUSINESS_WORKSPACES] ?? null;

        if (! is_array($value)) {
            throw ValidationException::withMessages([
                'plan' => 'سهمیه فضای کسب‌وکار برای پلن فعلی تعریف نشده است.',
            ]);
        }

        if (($value['mode'] ?? null) === 'multi') {
            return;
        }

        $limit = $value['limit'] ?? null;

        if (! is_int($limit) || $limit < 0) {
            throw ValidationException::withMessages([
                'plan' => 'تنظیم سهمیه پلن معتبر نیست؛ با پشتیبانی تماس بگیرید.',
            ]);
        }

        $currentCount = Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('type', 'business')
            ->count();

        if ($currentCount >= $limit) {
            throw ValidationException::withMessages([
                'plan' => 'سهمیه ایجاد فضای کسب‌وکار در پلن فعلی تکمیل شده است.',
            ]);
        }
    }

    /**
     * Return the current workspace member quota. The owner is included.
     *
     * @return array{limit: int|null, used: int, remaining: int|null}
     */
    public function workspaceMemberQuota(Tenant $tenant, Workspace $workspace): array
    {
        $this->assertQuotaWorkspace($tenant, $workspace);
        $subscription = $this->activeSubscription($tenant);
        $limit = $subscription ? $this->quotaLimitForTenant($tenant, 'workspace_members') : null;
        $used = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->count();

        return [
            'limit' => $limit,
            'used' => $used,
            'remaining' => $limit === null ? null : max(0, $limit - $used),
        ];
    }

    /**
     * Return the branch quota. Inactive branches still count toward the limit.
     *
     * @return array{limit: int|null, used: int, remaining: int|null}
     */
    public function workspaceBranchQuota(Tenant $tenant, Workspace $workspace): array
    {
        $this->assertQuotaWorkspace($tenant, $workspace);
        $subscription = $this->activeSubscription($tenant);
        $limit = $subscription ? $this->quotaLimitForTenant($tenant, 'workspace_branches') : null;
        $used = Branch::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        return [
            'limit' => $limit,
            'used' => $used,
            'remaining' => $limit === null ? null : max(0, $limit - $used),
        ];
    }

    /**
     * Enforce the member limit while holding the active Subscription row lock.
     * Pending invitations do not reserve a seat; acceptance rechecks the quota.
     */
    public function assertCanAddWorkspaceMember(Tenant $tenant, Workspace $workspace): void
    {
        $this->assertQuotaWorkspace($tenant, $workspace);
        $subscription = $this->activeSubscription($tenant, true);

        if (! $subscription || ! $subscription->plan) {
            throw ValidationException::withMessages([
                'plan' => 'برای افزودن عضو، اشتراک فعال و معتبر لازم است.',
            ]);
        }

        $limit = $this->quotaLimitForTenant($tenant, 'workspace_members');

        if ($limit === null) {
            return;
        }

        $activeMembers = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->count();

        if ($activeMembers >= $limit) {
            throw ValidationException::withMessages([
                'plan' => 'سهمیه اعضای این فضای کاری در پلن فعلی تکمیل شده است.',
            ]);
        }
    }

    /**
     * Enforce the branch limit under the Workspace and Subscription locks.
     */
    public function assertCanCreateBranch(Tenant $tenant, Workspace $workspace): void
    {
        $this->assertQuotaWorkspace($tenant, $workspace);
        $subscription = $this->activeSubscription($tenant, true);

        if (! $subscription || ! $subscription->plan) {
            throw ValidationException::withMessages([
                'plan' => 'برای ایجاد شعبه، اشتراک فعال و معتبر لازم است.',
            ]);
        }

        $limit = $this->quotaLimitForTenant($tenant, 'workspace_branches');

        if ($limit === null) {
            return;
        }

        $branchCount = Branch::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        if ($branchCount >= $limit) {
            throw ValidationException::withMessages([
                'plan' => 'سهمیه شعب این فضای کاری در پلن فعلی تکمیل شده است.',
            ]);
        }
    }

    private function assertQuotaWorkspace(Tenant $tenant, Workspace $workspace): void
    {
        $this->assertActiveTenant($tenant);

        if ((int) $workspace->tenant_id !== (int) $tenant->getKey() || ! $workspace->isBusiness()) {
            throw new AuthorizationException(
                'Workspace quotas are only available for a business workspace in the active tenant.'
            );
        }
    }

    /**
     * Merge a time-boxed reward grant with the Tenant's paid/base subscription.
     * A grant may add capability or raise a quota, but can never reduce a stronger
     * paid entitlement. Grant snapshots are immutable at issuance time.
     *
     * @return array<string, array<string, mixed>>
     */
    private function effectiveFeatures(Tenant $tenant, ?Subscription $subscription): array
    {
        $features = [];
        foreach ($subscription?->plan?->entitlements ?? collect() as $entitlement) {
            $features[$entitlement->feature_key] = is_array($entitlement->value)
                ? $entitlement->value
                : [];
        }

        $grant = $this->activeRewardGrant($tenant);
        foreach ($grant?->entitlement_snapshot ?? [] as $featureKey => $grantValue) {
            if (! is_string($featureKey) || ! is_array($grantValue)) {
                continue;
            }

            $baseValue = $features[$featureKey] ?? [];
            $merged = $baseValue;

            if (($baseValue['mode'] ?? null) === 'multi' || ($grantValue['mode'] ?? null) === 'multi') {
                $merged['mode'] = 'multi';
                unset($merged['limit']);
            } elseif (isset($grantValue['limit']) && is_numeric($grantValue['limit'])) {
                $merged['limit'] = max(
                    is_numeric($baseValue['limit'] ?? null) ? (int) $baseValue['limit'] : 0,
                    (int) $grantValue['limit'],
                );
            }

            if (array_key_exists('enabled', $grantValue)) {
                $merged['enabled'] = ($baseValue['enabled'] ?? false) === true
                    || $grantValue['enabled'] === true;
            }

            $features[$featureKey] = $merged;
        }

        return $features;
    }

    private function activeRewardGrant(Tenant $tenant, bool $lock = false): ?SubscriptionRewardGrant
    {
        $query = SubscriptionRewardGrant::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('status', 'active')
            ->whereNotNull('effective_starts_at')
            ->whereNotNull('effective_ends_at')
            ->where('effective_starts_at', '<=', now())
            ->where('effective_ends_at', '>', now())
            ->orderByDesc('effective_ends_at');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    private function quotaLimitForTenant(Tenant $tenant, string $quotaKey): ?int
    {
        $subscription = $this->activeSubscription($tenant);
        $grant = $this->activeRewardGrant($tenant);
        $basePlan = $subscription?->plan;
        $grantPlan = $grant?->plan()->first();
        $grantSuppliesQuota = $grant !== null
            && $grantPlan !== null
            && (! $basePlan || (int) $grantPlan->level > (int) $basePlan->level);

        if ($grantSuppliesQuota) {
            $quotaSnapshot = $grant->quota_snapshot;

            if (! is_array($quotaSnapshot)) {
                throw new AuthorizationException('The active reward grant is missing its quota snapshot.');
            }

            if (! array_key_exists($quotaKey, $quotaSnapshot)) {
                return null;
            }

            $snapshotLimit = $quotaSnapshot[$quotaKey];

            if (! is_int($snapshotLimit) || $snapshotLimit < 0) {
                throw new AuthorizationException('The active reward grant has an invalid quota snapshot.');
            }

            return $snapshotLimit;
        }

        return $basePlan
            ? $this->quotaLimit((int) $basePlan->getKey(), $quotaKey)
            : null;
    }

    private function quotaLimit(int $planId, string $quotaKey): ?int
    {
        $limit = DB::table('plan_quotas')
            ->where('plan_id', $planId)
            ->where('quota_key', $quotaKey)
            ->value('quota_limit');

        // An unset optional quota means no plan-specific limit is configured.
        // It is distinct from an explicitly configured zero-capacity quota.
        if ($limit === null) {
            return null;
        }

        if (! is_numeric($limit) || (int) $limit < 0) {
            throw new AuthorizationException('The active plan has an invalid quota definition.');
        }

        return (int) $limit;
    }

    /**
     * Return business workspaces that retain write access under the active
     * plan. Older workspaces are retained first, with ID as a stable tie-break.
     *
     * @return Collection<int, int>
     */
    public function writableBusinessWorkspaceIds(
        Tenant $tenant,
        bool $lockSubscription = false,
    ): Collection {
        $this->assertActiveTenant($tenant);

        $subscriptionQuery = Subscription::withoutGlobalScopes()
            ->with(['plan.entitlements'])
            ->where('tenant_id', $tenant->getKey())
            ->where('status', Subscription::STATUS_ACTIVE)
            ->where('starts_at', '<=', now())
            ->where(function ($query): void {
                $query->whereNull('ends_at')
                    ->orWhere('ends_at', '>', now());
            });

        if ($lockSubscription) {
            $subscriptionQuery->lockForUpdate();
        }

        $subscription = $subscriptionQuery->first();

        if (! $subscription) {
            return collect();
        }

        $hasExplicitSelection = DB::table('subscription_workspace_selections')
            ->where('tenant_id', $tenant->getKey())
            ->where('subscription_id', $subscription->getKey())
            ->exists();

        if ($hasExplicitSelection) {
            return DB::table('subscription_workspace_selections as selection')
                ->join('workspaces', function ($join): void {
                    $join->on('workspaces.id', '=', 'selection.workspace_id')
                        ->on('workspaces.tenant_id', '=', 'selection.tenant_id');
                })
                ->where('selection.tenant_id', $tenant->getKey())
                ->where('selection.subscription_id', $subscription->getKey())
                ->where('selection.is_writable', true)
                ->where('workspaces.type', 'business')
                ->orderBy('workspaces.created_at')
                ->orderBy('workspaces.id')
                ->pluck('selection.workspace_id')
                ->map(static fn ($id): int => (int) $id);
        }

        $entitlement = $this->effectiveFeatures($tenant, $subscription)[self::QUOTA_BUSINESS_WORKSPACES] ?? null;

        if (! is_array($entitlement)) {
            return collect();
        }

        $workspaces = Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('type', 'business')
            ->orderBy('created_at')
            ->orderBy('id');

        if (($entitlement['mode'] ?? null) === 'multi') {
            return $workspaces
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id);
        }

        $limit = $entitlement['limit'] ?? null;

        if (! is_int($limit) || $limit < 0) {
            return collect();
        }

        return $workspaces
            ->limit($limit)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id);
    }

    /**
     * Enforce the personal-finance feature entitlement for the Tenant's
     * personal Workspace. Missing or malformed entitlements fail closed.
     * When called for a mutation, lock the subscription row inside the
     * caller's transaction so a concurrent plan change cannot race the write.
     */
    public function assertCanUsePersonalFinance(
        Tenant $tenant,
        Workspace $workspace,
        User $actor,
        bool $forWrite = false,
    ): void {
        $this->assertActiveTenant($tenant);

        if (
            (int) $tenant->personal_owner_id !== (int) $actor->getKey()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || (int) $workspace->personal_tenant_id !== (int) $tenant->getKey()
            || ! $workspace->isPersonal()
            || $workspace->isArchived()
        ) {
            throw new AuthorizationException(
                'Personal finance is only available to the verified owner of their own personal workspace.'
            );
        }

        $tenantOwner = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('role', 'owner');

        $workspaceOwner = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('role', 'owner')
            ->where('status', 'active');

        if ($forWrite) {
            $tenantOwner->lockForUpdate();
            $workspaceOwner->lockForUpdate();
        }

        if (! $tenantOwner->exists() || ! $workspaceOwner->exists()) {
            throw new AuthorizationException(
                'Verified personal Tenant and Workspace ownership is required.'
            );
        }

        // Personal finance is a permanent base capability of the verified
        // personal workspace. It must not depend on the paid business plan
        // attached to the same payer Tenant.
    }

    /**
     * Enforce read-only behavior for archived business workspaces and those
     * outside the current plan quota. Check persisted archive state because a
     * caller may hold a route-bound or cached Workspace model.
     */
    public function assertCanWriteBusinessWorkspace(
        Tenant $tenant,
        Workspace $workspace,
        bool $lockSubscription = true,
    ): void {
        $this->assertActiveTenant($tenant);

        if ((int) $workspace->tenant_id !== (int) $tenant->getKey()) {
            throw new AuthorizationException(
                'Workspace does not belong to the active tenant.'
            );
        }

        if (! $workspace->isBusiness()) {
            return;
        }

        // Route-bound or service-cached Workspace models may predate a
        // concurrent archive operation. Read the persisted flag rather than
        // trusting a potentially stale in-memory model.
        $persistedWorkspaceState = DB::table('workspaces')
            ->where('tenant_id', $tenant->getKey())
            ->where('id', $workspace->getKey())
            ->first(['archived_at']);

        if (! $persistedWorkspaceState || $persistedWorkspaceState->archived_at !== null) {
            throw new AuthorizationException(
                'This business workspace is archived or unavailable and is read-only until an authorized owner restores it.'
            );
        }

        $writableWorkspaceIds = $this->writableBusinessWorkspaceIds($tenant, $lockSubscription);

        if (! $writableWorkspaceIds->contains((int) $workspace->getKey())) {
            throw new AuthorizationException(
                'This business workspace is read-only because the active plan quota has been exceeded.'
            );
        }
    }
}
