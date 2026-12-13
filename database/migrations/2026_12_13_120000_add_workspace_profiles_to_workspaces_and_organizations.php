<?php

use App\Support\Workspaces\WorkspaceProfileCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table): void {
            $table->string('workspace_profile', 80)->nullable()->after('type');
            $table->index(['tenant_id', 'workspace_profile'], 'workspaces_tenant_profile_index');
        });

        Schema::table('organizations', function (Blueprint $table): void {
            $table->string('industry_type', 80)->nullable()->after('business_type');
            $table->string('contracting_type', 80)->nullable()->after('industry_type');
            $table->string('business_type', 50)->nullable()->change();
        });

        // Backfill only business workspaces. Personal workspaces deliberately
        // keep a null profile and are not part of any paid workspace family.
        DB::table('workspaces')
            ->where('type', 'business')
            ->orderBy('id')
            ->chunkById(100, function ($workspaces): void {
                $workspaceIds = $workspaces->pluck('id')->all();
                $businessTypes = DB::table('organizations')
                    ->whereIn('workspace_id', $workspaceIds)
                    ->pluck('business_type', 'workspace_id');

                foreach ($workspaces as $workspace) {
                    $businessType = $businessTypes->get($workspace->id);
                    $profile = WorkspaceProfileCatalog::profileForBusinessType(
                        is_string($businessType) ? $businessType : null,
                    );

                    DB::table('workspaces')
                        ->where('id', $workspace->id)
                        ->update(['workspace_profile' => $profile]);
                }
            });
    }

    public function down(): void
    {
        $hasProfiledOrganizationsWithoutBusinessType = DB::table('organizations')
            ->whereNull('business_type')
            ->exists();

        if ($hasProfiledOrganizationsWithoutBusinessType) {
            throw new RuntimeException(
                'Cannot roll back workspace profiles while industrial or contracting organizations exist without a commercial business_type. Convert or export these records before retrying.'
            );
        }

        Schema::table('workspaces', function (Blueprint $table): void {
            $table->dropIndex('workspaces_tenant_profile_index');
            $table->dropColumn('workspace_profile');
        });

        Schema::table('organizations', function (Blueprint $table): void {
            $table->dropColumn(['industry_type', 'contracting_type']);
            $table->string('business_type', 50)->nullable(false)->change();
        });
    }
};
