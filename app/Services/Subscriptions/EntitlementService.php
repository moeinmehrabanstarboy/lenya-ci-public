<?php

namespace App\Services\Subscriptions;

use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class EntitlementService
{
    /**
     * Enforce a business-workspace quota inside the caller's transaction.
     * The tenant's subscription row is locked to serialize quota checks.
     */
    public function assertCanCreateBusinessWorkspace(Tenant $tenant): void
    {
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

        $entitlement = $subscription->plan->entitlements
            ->firstWhere('feature_key', 'business_workspaces');

        $value = $entitlement?->value;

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
     * Return the current workspace member quota for the management screen.
     *
     * @return array{limit: int|null, used: int, remaining: int|null}
     */
    public function workspaceMemberQuota(Tenant $tenant, Workspace $workspace): array
    {
        if (
            (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || ! $workspace->isBusiness()
        ) {
            throw new AuthorizationException(
                'Workspace membership is only available in a business workspace of the active tenant.'
            );
        }

        $subscription = Subscription::withoutGlobalScopes()
            ->with(['plan.entitlements'])
            ->where('tenant_id', $tenant->getKey())
            ->where('status', Subscription::STATUS_ACTIVE)
            ->where('starts_at', '<=', now())
            ->where(function ($query): void {
                $query->whereNull('ends_at')
                    ->orWhere('ends_at', '>', now());
            })
            ->first();

        $value = $subscription?->plan?->entitlements
            ->firstWhere('feature_key', 'workspace_members')?->value;
        $limit = is_array($value) && is_int($value['limit'] ?? null) && $value['limit'] > 0
            ? $value['limit']
            : null;

        $used = \\Illuminate\\Support\\Facades\\DB::table('workspace_user')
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
     * Enforce the active plan's per-workspace member limit.
     *
     * Call inside the caller's transaction after locking the workspace.
     * The owner is included in the active membership count. Pending invitations
     * are not counted; acceptance rechecks the limit under the same lock order.
     */
    public function assertCanAddWorkspaceMember(Tenant $tenant, Workspace $workspace): void
    {
        if (
            (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || ! $workspace->isBusiness()
        ) {
            throw new AuthorizationException(
                'Workspace membership is only available in a business workspace of the active tenant.'
            );
        }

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

        $value = $subscription?->plan?->entitlements
            ->firstWhere('feature_key', 'workspace_members')?->value;

        if (! is_array($value)) {
            throw ValidationException::withMessages([
                'plan' => 'سهمیه اعضای فضای کاری برای پلن فعلی تعریف نشده است.',
            ]);
        }

        $limit = $value['limit'] ?? null;

        if (! is_int($limit) || $limit < 1) {
            throw ValidationException::withMessages([
                'plan' => 'تنظیم سهمیه اعضای پلن معتبر نیست؛ با پشتیبانی تماس بگیرید.',
            ]);
        }

        $activeMembers = \Illuminate\Support\Facades\DB::table('workspace_user')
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
     * Return business workspaces that retain write access under the active
     * plan. Older workspaces are retained first, with ID as a stable tie-break.
     *
     * @return Collection<int, int>
     */
    public function writableBusinessWorkspaceIds(
        Tenant $tenant,
        bool $lockSubscription = false,
    ): Collection {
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
        $entitlement = $subscription?->plan?->entitlements
            ->firstWhere('feature_key', 'business_workspaces')?->value;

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
        bool $forWrite = false,
    ): void {
        if (
            (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || ! $workspace->isPersonal()
        ) {
            throw new AuthorizationException(
                'Personal finance is only available in the active tenant personal workspace.'
            );
        }

        $subscriptionQuery = Subscription::withoutGlobalScopes()
            ->with(['plan.entitlements'])
            ->where('tenant_id', $tenant->getKey())
            ->where('status', Subscription::STATUS_ACTIVE)
            ->where('starts_at', '<=', now())
            ->where(function ($query): void {
                $query->whereNull('ends_at')
                    ->orWhere('ends_at', '>', now());
            });

        if ($forWrite) {
            $subscriptionQuery->lockForUpdate();
        }

        $subscription = $subscriptionQuery->first();
        $value = $subscription?->plan?->entitlements
            ->firstWhere('feature_key', 'personal_finance')?->value;

        if (! is_array($value) || ($value['enabled'] ?? false) !== true) {
            throw new AuthorizationException(
                'Personal finance is not included in the active subscription.'
            );
        }
    }

    /**
     * Enforce read-only behavior for business workspaces outside the current
     * plan quota. Call inside the caller's transaction after locking the target.
     */
    public function assertCanWriteBusinessWorkspace(Tenant $tenant, Workspace $workspace): void
    {
        if ((int) $workspace->tenant_id !== (int) $tenant->getKey()) {
            throw new AuthorizationException(
                'Workspace does not belong to the active tenant.'
            );
        }

        if (! $workspace->isBusiness()) {
            return;
        }

        $writableWorkspaceIds = $this->writableBusinessWorkspaceIds($tenant, true);

        if (! $writableWorkspaceIds->contains((int) $workspace->getKey())) {
            throw new AuthorizationException(
                'This business workspace is read-only because the active plan quota has been exceeded.'
            );
        }
    }
}
