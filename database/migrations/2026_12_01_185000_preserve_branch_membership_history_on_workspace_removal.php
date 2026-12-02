<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const WORKSPACE_MEMBERSHIP_FOREIGN_KEY =
        'branch_memberships_tenant_id_workspace_id_user_id_foreign';

    public function up(): void
    {
        if (Schema::hasForeignKey('branch_memberships', self::WORKSPACE_MEMBERSHIP_FOREIGN_KEY)) {
            Schema::table('branch_memberships', function (Blueprint $table): void {
                // Workspace membership can be removed while branch membership
                // history must remain as an inactive record.
                $table->dropForeign(self::WORKSPACE_MEMBERSHIP_FOREIGN_KEY);
            });
        }
    }

    public function down(): void
    {
        $orphanedMemberships = DB::table('branch_memberships as branch_memberships')
            ->leftJoin('workspace_user as workspace_memberships', function ($join): void {
                $join->on('workspace_memberships.tenant_id', '=', 'branch_memberships.tenant_id')
                    ->on('workspace_memberships.workspace_id', '=', 'branch_memberships.workspace_id')
                    ->on('workspace_memberships.user_id', '=', 'branch_memberships.user_id');
            })
            ->whereNull('workspace_memberships.id')
            ->count();

        if ($orphanedMemberships > 0) {
            throw new RuntimeException(
                'Cannot restore the workspace-membership foreign key while historical branch memberships remain. Preserve or explicitly archive those records before rolling back.'
            );
        }

        if (! Schema::hasForeignKey('branch_memberships', self::WORKSPACE_MEMBERSHIP_FOREIGN_KEY)) {
            Schema::table('branch_memberships', function (Blueprint $table): void {
                $table->foreign(['tenant_id', 'workspace_id', 'user_id'])
                    ->references(['tenant_id', 'workspace_id', 'user_id'])
                    ->on('workspace_user')
                    ->cascadeOnDelete();
            });
        }
    }
};
