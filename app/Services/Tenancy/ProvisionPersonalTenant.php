<?php

namespace App\Services\Tenancy;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;

class ProvisionPersonalTenant
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
    ) {
    }

    public function execute(User $user): Tenant
    {
        return DB::transaction(function () use ($user): Tenant {
            $tenant = Tenant::create([
                'name' => $user->name,
                'created_by' => $user->id,
            ]);

            $tenant->users()->attach($user->id, [
                'role' => 'owner',
            ]);

            $this->currentTenant->set($tenant);

            $workspace = Workspace::create([
                'tenant_id' => $tenant->id,
                'type' => 'personal',
                'name' => 'فضای شخصی',
                'slug' => 'personal',
                'personal_tenant_id' => $tenant->id,
            ]);

            $workspace->users()->attach($user->id, [
                'tenant_id' => $tenant->id,
                'role' => 'owner',
                'status' => 'active',
            ]);

            $personalPlan = Plan::query()
                ->where('code', 'personal')
                ->where('is_active', true)
                ->firstOrFail();

            $subscription = $tenant->subscription()->create([
                'plan_id' => $personalPlan->id,
                'status' => Subscription::STATUS_ACTIVE,
                'starts_at' => now(),
            ]);

            $subscription->events()->create([
                'event_type' => 'provisioned',
                'from_plan_id' => null,
                'to_plan_id' => $personalPlan->id,
                'actor_user_id' => $user->id,
                'metadata' => ['source' => 'registration'],
                'occurred_at' => now(),
            ]);

            return $tenant;
        });
    }
}
