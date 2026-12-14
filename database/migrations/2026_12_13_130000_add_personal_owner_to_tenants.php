<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Only a Tenant with a verifiable creator-owner membership is expected
        // to become a user's permanent personal Tenant. Older detached Tenant
        // records may still contain subscriptions or business Workspaces, but
        // without that membership they must not be assigned to the creator.
        $missingPersonalWorkspace = DB::table('tenants')
            ->join('tenant_user', function ($join): void {
                $join->on('tenant_user.tenant_id', '=', 'tenants.id')
                    ->on('tenant_user.user_id', '=', 'tenants.created_by')
                    ->where('tenant_user.role', '=', 'owner');
            })
            ->leftJoin('workspaces', function ($join): void {
                $join->on('workspaces.tenant_id', '=', 'tenants.id')
                    ->where('workspaces.type', '=', 'personal');
            })
            ->whereNull('workspaces.id')
            ->value('tenants.id');

        if ($missingPersonalWorkspace !== null) {
            throw new RuntimeException(
                'Cannot establish permanent personal ownership: owner-verified Tenant ID '
                .$missingPersonalWorkspace
                .' has no personal Workspace. Repair this legacy Tenant before retrying.'
            );
        }

        $duplicates = DB::table('tenants')
            ->join('workspaces', function ($join): void {
                $join->on('workspaces.tenant_id', '=', 'tenants.id')
                    ->where('workspaces.type', '=', 'personal');
            })
            ->select('tenants.created_by')
            ->groupBy('tenants.created_by')
            ->havingRaw('COUNT(DISTINCT tenants.id) > 1')
            ->first();

        if ($duplicates !== null) {
            throw new RuntimeException(
                'Cannot establish unique personal workspace ownership: user ID '
                .$duplicates->created_by
                .' owns more than one Tenant containing a personal Workspace. Resolve this ambiguity before retrying.'
            );
        }

        $personalTenants = DB::table('tenants')
            ->join('workspaces', function ($join): void {
                $join->on('workspaces.tenant_id', '=', 'tenants.id')
                    ->where('workspaces.type', '=', 'personal');
            })
            ->get([
                'tenants.id as tenant_id',
                'tenants.created_by as user_id',
                'workspaces.id as workspace_id',
                'workspaces.personal_tenant_id',
            ]);

        foreach ($personalTenants as $record) {
            $tenantOwner = DB::table('tenant_user')
                ->where('tenant_id', $record->tenant_id)
                ->where('user_id', $record->user_id)
                ->where('role', 'owner')
                ->exists();

            $workspaceOwner = DB::table('workspace_user')
                ->where('tenant_id', $record->tenant_id)
                ->where('workspace_id', $record->workspace_id)
                ->where('user_id', $record->user_id)
                ->where('role', 'owner')
                ->where('status', 'active')
                ->exists();

            if (
                (int) $record->personal_tenant_id !== (int) $record->tenant_id
                || ! $tenantOwner
                || ! $workspaceOwner
            ) {
                throw new RuntimeException(
                    'Cannot establish personal workspace owner for Tenant ID '
                    .$record->tenant_id
                    .'. The creator, Tenant owner, Workspace owner or personal_tenant_id relationship is ambiguous. Repair this record before retrying.'
                );
            }
        }

        Schema::table('tenants', function (Blueprint $table): void {
            $table->foreignId('personal_owner_id')
                ->nullable()
                ->unique('tenants_personal_owner_unique')
                ->constrained('users')
                ->restrictOnDelete();
        });

        foreach ($personalTenants as $record) {
            DB::table('tenants')
                ->where('id', $record->tenant_id)
                ->update(['personal_owner_id' => $record->user_id]);
        }
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropForeign(['personal_owner_id']);
            $table->dropUnique('tenants_personal_owner_unique');
            $table->dropColumn('personal_owner_id');
        });
    }
};
