<?php

namespace App\Models\Concerns;

use App\Database\Eloquent\TenantScopedBuilder;
use App\Models\Scopes\TenantScope;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;

trait HasTenantScope
{
    public function newEloquentBuilder($query)
    {
        return new TenantScopedBuilder($query);
    }

    protected static function bootHasTenantScope(): void
    {
        static::addGlobalScope(new TenantScope());

        static::saving(function (Model $model): void {
            $tenantId = app(CurrentTenant::class)->id();

            if (!$tenantId) {
                throw new AuthorizationException(
                    'An active tenant is required.'
                );
            }

            if ($model->exists) {
                $originalTenantId = (int) $model->getOriginal('tenant_id');

                if ($originalTenantId !== $tenantId) {
                    throw new AuthorizationException(
                        'You cannot modify data outside the active tenant.'
                    );
                }
            }

            $modelTenantId = $model->getAttribute('tenant_id');

            if (
                $modelTenantId !== null
                && (int) $modelTenantId !== $tenantId
            ) {
                throw new AuthorizationException(
                    'The record does not belong to the active tenant.'
                );
            }

            $model->setAttribute('tenant_id', $tenantId);
        });

        static::deleting(function (Model $model): void {
            $tenantId = app(CurrentTenant::class)->id();

            if (
                !$tenantId
                || (int) $model->getAttribute('tenant_id') !== $tenantId
            ) {
                throw new AuthorizationException(
                    'You cannot delete data outside the active tenant.'
                );
            }
        });
    }
}