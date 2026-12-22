<?php

namespace Tests\Feature\PersonalFinance;

use App\Models\User;
use App\Services\Financial\PersonalFinanceWorkspaceScope;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PersonalFinanceWorkspaceScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_disabled_account_cannot_resolve_personal_finance_workspace_scope_from_a_stale_user_model(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $staleOwner = User::query()->findOrFail($owner->getKey());

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        $this->expectException(AuthorizationException::class);

        app(PersonalFinanceWorkspaceScope::class)->resolve($tenant, $staleOwner);
    }

    public function test_suspended_tenant_member_cannot_resolve_personal_finance_workspace_scope(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'suspended']);

        $this->expectException(AuthorizationException::class);

        app(PersonalFinanceWorkspaceScope::class)->resolve($tenant, $owner);
    }
}
