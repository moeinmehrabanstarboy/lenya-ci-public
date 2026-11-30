<?php

namespace App\Services\Tenancy;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;

class ProvisionPersonalTenant
{
    public function execute(User $user): Tenant
    {
        $tenant = Tenant::create([
            'name' => $user->name,
            'created_by' => $user->id,
        ]);

        $tenant->users()->attach($user->id, [
            'role' => 'owner',
        ]);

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

        return $tenant;
    }
}
