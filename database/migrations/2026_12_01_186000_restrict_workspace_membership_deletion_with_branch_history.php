<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const FOREIGN_KEY = 'branch_memberships_tenant_id_workspace_id_user_id_foreign';

    public function up(): void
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
            throw new RuntimeException(sprintf(
                'Cannot restore branch membership ownership: %d branch memberships have no matching Workspace membership. Resolve the orphaned history before retrying.',
                $orphanedMemberships,
            ));
        }

        if (! Schema::hasForeignKey('branch_memberships', self::FOREIGN_KEY)) {
            Schema::table('branch_memberships', function (Blueprint $table): void {
                // Keep the Workspace membership as the durable parent record.
                // Application removal now deactivates the pivot instead of
                // deleting it, so historical branch memberships remain linked.
                $table->foreign(
                    ['tenant_id', 'workspace_id', 'user_id'],
                    self::FOREIGN_KEY,
                )
                    ->references(['tenant_id', 'workspace_id', 'user_id'])
                    ->on('workspace_user')
                    ->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasForeignKey('branch_memberships', self::FOREIGN_KEY)) {
            Schema::table('branch_memberships', function (Blueprint $table): void {
                $table->dropForeign(self::FOREIGN_KEY);
            });
        }
    }
};
