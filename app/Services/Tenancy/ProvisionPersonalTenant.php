<?php

namespace App\Services\Tenancy;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\PlatformIntelligence\RecordPlatformIntelligenceEvent;
use App\Services\PlatformMissions\MissionEvaluator;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProvisionPersonalTenant
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
    ) {}

    /**
     * Resolve or provision exactly one personal Tenant and Workspace.
     *
     * The user row is locked before checking the unique personal owner key so
     * concurrent registration retries serialize on MySQL. The database unique
     * key remains the final invariant if requests race on another driver.
     */
    public function execute(User $user): Tenant
    {
        $createdPersonalWorkspace = false;

        $tenant = DB::transaction(function () use ($user, &$createdPersonalWorkspace): Tenant {
            $lockedUser = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedUser->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot provision or resolve a personal Tenant.');
            }

            $tenant = Tenant::query()
                ->where('personal_owner_id', $lockedUser->getKey())
                ->first();

            if ($tenant) {
                $this->currentTenant->set($tenant);
                $workspace = $tenant->personalWorkspace()->first();

                if (
                    ! $workspace
                    || (int) $workspace->personal_tenant_id !== (int) $tenant->getKey()
                    || ! $tenant->users()
                        ->whereKey($lockedUser->getKey())
                        ->wherePivot('role', 'owner')
                        ->exists()
                    || ! $workspace->users()
                        ->whereKey($lockedUser->getKey())
                        ->wherePivot('tenant_id', $tenant->getKey())
                        ->wherePivot('role', 'owner')
                        ->wherePivot('status', 'active')
                        ->exists()
                ) {
                    throw ValidationException::withMessages([
                        'personal_workspace' => 'مالکیت فضای شخصی موجود کامل یا معتبر نیست؛ برای جلوگیری از ساخت فضای تکراری، ابتدا سوابق مالکیت را بررسی کنید.',
                    ]);
                }

                $this->ensurePersonalSubscription($tenant, $lockedUser);
                $this->currentTenant->set($tenant);

                return $tenant;
            }

            // Do not infer a personal owner from ordinary Tenant membership.
            // Legacy personal Tenants must have been backfilled by the guarded
            // migration before this service can create a new one.
            $tenant = Tenant::create([
                'name' => $lockedUser->name,
                'created_by' => $lockedUser->getKey(),
                'personal_owner_id' => $lockedUser->getKey(),
            ]);

            $createdPersonalWorkspace = true;

            $tenant->users()->attach($lockedUser->getKey(), [
                'role' => 'owner',
            ]);

            $this->currentTenant->set($tenant);

            $workspace = Workspace::create([
                'tenant_id' => $tenant->getKey(),
                'type' => 'personal',
                'name' => 'فضای شخصی',
                'slug' => 'personal',
                'personal_tenant_id' => $tenant->getKey(),
            ]);

            $workspace->users()->attach($lockedUser->getKey(), [
                'tenant_id' => $tenant->getKey(),
                'role' => 'owner',
                'status' => 'active',
            ]);

            $intelligence = app(RecordPlatformIntelligenceEvent::class);
            $intelligence->record(
                eventName: 'workspace.created',
                userId: (int) $lockedUser->getKey(),
                tenantId: (int) $tenant->getKey(),
                workspaceId: (int) $workspace->getKey(),
                module: 'workspace',
                properties: ['workspace_type' => 'personal'],
            );
            $intelligence->record(
                eventName: 'feature.used',
                userId: (int) $lockedUser->getKey(),
                tenantId: (int) $tenant->getKey(),
                workspaceId: (int) $workspace->getKey(),
                module: 'workspace',
                properties: ['feature_key' => 'workspace.personal.provision'],
            );

            $this->ensurePersonalSubscription($tenant, $lockedUser);

            return $tenant;
        });

        if ($createdPersonalWorkspace) {
            app(MissionEvaluator::class)->evaluate($user, 'user.personal_workspace_provisioned', (int) $tenant->getKey());
        }

        return $tenant;
    }

    private function ensurePersonalSubscription(Tenant $tenant, User $owner): void
    {
        if ($tenant->subscription()->exists()) {
            return;
        }

        $personalPlan = Plan::query()
            ->where('code', 'personal')
            ->where('is_active', true)
            ->firstOrFail();

        $subscription = $tenant->subscription()->create([
            'plan_id' => $personalPlan->getKey(),
            'status' => Subscription::STATUS_ACTIVE,
            'starts_at' => now(),
        ]);

        $subscription->events()->create([
            'event_type' => 'provisioned',
            'from_plan_id' => null,
            'to_plan_id' => $personalPlan->getKey(),
            'actor_user_id' => $owner->getKey(),
            'metadata' => ['source' => 'registration'],
            'occurred_at' => now(),
        ]);

        DB::afterCommit(static function () use ($tenant, $owner, $personalPlan): void {
            app(RecordPlatformIntelligenceEvent::class)->record(
                eventName: 'subscription.activated',
                userId: (int) $owner->getKey(),
                tenantId: (int) $tenant->getKey(),
                workspaceId: null,
                module: 'subscriptions',
                properties: ['plan_code' => (string) $personalPlan->code],
            );
        });
    }
}
