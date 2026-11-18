<?php
namespace App\Services\Tenancy;

use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\Request;

class SwitchCurrentTenant
{
    public function __construct(
        private readonly CurrentTenant $currentTenant
    ) {
    }

    public function execute(
        User $user,
        int $tenantId,
        Request $request
    ): Tenant {
        $tenant = $user->tenants()
            ->whereKey($tenantId)
            ->first();

        abort_unless(
            $tenant,
            403,
            'You are not authorized to access this tenant.'
        );

        $request->session()->put('current_tenant_id', $tenant->id);

        $this->currentTenant->set($tenant);

        return $tenant;
    }
}