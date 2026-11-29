<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;
use Illuminate\Support\Facades\App;
use RuntimeException;

class CurrentTenant
{
    public function id(): ?int
    {
        if (! App::bound('currentTenantId')) {
            return null;
        }

        $id = App::make('currentTenantId');

        return $id ? (int) $id : null;
    }

    public function get(): ?Tenant
    {
        $id = $this->id();

        return $id ? Tenant::query()->find($id) : null;
    }

    public function set(?Tenant $tenant): void
    {
        App::instance('currentTenantId', $tenant?->id);
    }

    public function require(): Tenant
    {
        return $this->get()
            ?? throw new RuntimeException(
                'No active tenant is available.'
            );
    }
}