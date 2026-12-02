<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;
use Illuminate\Auth\Access\AuthorizationException;

class CurrentTenant
{
    private ?int $tenantId = null;

    public function id(): ?int
    {
        return $this->tenantId;
    }

    public function get(): ?Tenant
    {
        $id = $this->id();

        return $id ? Tenant::query()->find($id) : null;
    }

    public function set(?Tenant $tenant): void
    {
        $this->tenantId = $tenant === null
            ? null
            : (int) $tenant->getKey();
    }

    public function require(): Tenant
    {
        return $this->get()
            ?? throw new AuthorizationException(
                'An active tenant is required to access this resource.'
            );
    }
}