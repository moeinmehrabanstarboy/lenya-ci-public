<?php

namespace App\Services\Tenancy;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SwitchCurrentTenant
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly RecordAuditEvent $auditEvents,
    ) {
    }

    public function execute(
        User $user,
        int $tenantId,
        Request $request
    ): Tenant {
        $accountIsEnabled = DB::table('users')
            ->where('id', $user->getKey())
            ->whereNull('disabled_at')
            ->exists();

        if (! $accountIsEnabled) {
            throw new AuthorizationException('Disabled accounts cannot switch Tenant context.');
        }

        $tenant = $user->tenants()
            ->whereKey($tenantId)
            ->first();

        abort_unless($tenant, 403);

        $isTenantChange = $this->currentTenant->id() !== (int) $tenant->getKey();

        if ($isTenantChange) {
            // The target is already verified through the authenticated user's tenant membership.
            $personalWorkspace = Workspace::withoutGlobalScopes()
                ->where('tenant_id', $tenant->getKey())
                ->where('type', 'personal')
                ->firstOrFail();

            $this->auditEvents->execute(
                $tenant,
                $personalWorkspace,
                $user,
                'tenant.switched',
                (int) $tenant->getKey(),
            );
        }

        if ($isTenantChange) {
            $request->session()->forget('current_workspace_id');
        }

        $request->session()->put('current_tenant_id', $tenant->getKey());

        if ($isTenantChange) {
            $request->session()->regenerate();
        }

        $this->currentTenant->set($tenant);

        return $tenant;
    }
}
