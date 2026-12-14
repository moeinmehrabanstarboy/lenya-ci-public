<?php

use App\\Models\\User;
use App\\Services\\Tenancy\\ProvisionPersonalTenant;
use App\\Support\\Tenancy\\CurrentTenant;
use Illuminate\\Database\\Migrations\\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $provisioner = app(ProvisionPersonalTenant::class);
        $currentTenant = app(CurrentTenant::class);

        try {
            User::query()
                ->orderBy('id')
                ->chunkById(100, function ($users) use ($provisioner): void {
                    foreach ($users as $user) {
                        // This service is idempotent and first resolves any
                        // owner-verified personal Tenant backfilled earlier.
                        // Business-only and detached legacy Tenants remain
                        // untouched; users without a personal Tenant receive
                        // a separate one with its own personal Workspace.
                        $provisioner->execute($user);
                    }
                });
        } finally {
            // Do not leak Tenant context between migration work units.
            $currentTenant->set(null);
        }
    }

    public function down(): void
    {
        // This is a data backfill. Personal Tenants may already contain
        // financial records, so rolling back code must never delete user data.
    }
};
