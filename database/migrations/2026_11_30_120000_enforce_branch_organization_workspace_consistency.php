<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

return new class extends Migration
{
    private const ORGANIZATION_KEY = 'organizations_tenant_workspace_id_unique';

    private const BRANCH_FOREIGN_KEY = 'branches_tenant_workspace_organization_fk';

    public function up(): void
    {
        $hasMismatchedBranches = DB::table('branches')
            ->join('organizations', function ($join): void {
                $join->on('branches.tenant_id', '=', 'organizations.tenant_id')
                    ->on('branches.organization_id', '=', 'organizations.id');
            })
            ->whereColumn('branches.workspace_id', '<>', 'organizations.workspace_id')
            ->exists();

        if ($hasMismatchedBranches) {
            throw new RuntimeException(
                'Cannot enforce branch organization ownership: existing branches reference an organization from another workspace. Resolve these records before retrying this migration.'
            );
        }

        if (! Schema::hasIndex('organizations', self::ORGANIZATION_KEY)) {
            Schema::table('organizations', function (Blueprint $table): void {
                $table->unique(
                    ['tenant_id', 'workspace_id', 'id'],
                    self::ORGANIZATION_KEY,
                );
            });
        }

        if (! Schema::hasForeignKey('branches', self::BRANCH_FOREIGN_KEY)) {
            Schema::table('branches', function (Blueprint $table): void {
                $table->foreign(
                    ['tenant_id', 'workspace_id', 'organization_id'],
                    self::BRANCH_FOREIGN_KEY,
                )
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('organizations')
                    ->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasForeignKey('branches', self::BRANCH_FOREIGN_KEY)) {
            Schema::table('branches', function (Blueprint $table): void {
                $table->dropForeign(self::BRANCH_FOREIGN_KEY);
            });
        }

        // Preserve the composite unique key: it may be shared by other
        // tenant/Workspace-scoped foreign keys. A rollback must not drop an
        // index that is still required by referential integrity.
        // This mirrors the forward-only structural-key repairs in this branch.
    }
};
