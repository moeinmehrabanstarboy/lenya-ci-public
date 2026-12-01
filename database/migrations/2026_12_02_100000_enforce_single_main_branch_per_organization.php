<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const MAIN_BRANCH_COLUMN = 'main_branch_organization_id';

    private const MAIN_BRANCH_INDEX = 'branches_unique_main_per_organization';

    public function up(): void
    {
        $duplicate = DB::table('branches')
            ->select(['tenant_id', 'workspace_id', 'organization_id'])
            ->where('is_main', true)
            ->groupBy(['tenant_id', 'workspace_id', 'organization_id'])
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicate) {
            throw new \RuntimeException(sprintf(
                'Cannot enforce one main branch per organization: duplicate main branches exist for tenant %s, workspace %s, organization %s. Resolve the duplicate records before retrying this migration.',
                $duplicate->tenant_id,
                $duplicate->workspace_id,
                $duplicate->organization_id,
            ));
        }

        if (! Schema::hasColumn('branches', self::MAIN_BRANCH_COLUMN)) {
            Schema::table('branches', function (Blueprint $table): void {
                // A NULL generated value for non-main branches allows any number
                // of secondary branches; the unique key applies only to main rows.
                // VIRTUAL is supported by MySQL 8.4 and modern SQLite and is indexable.
                $table->unsignedBigInteger(self::MAIN_BRANCH_COLUMN)
                    ->nullable()
                    ->virtualAs('CASE WHEN is_main = 1 THEN organization_id ELSE NULL END');
            });
        }

        if (! Schema::hasIndex('branches', self::MAIN_BRANCH_INDEX)) {
            Schema::table('branches', function (Blueprint $table): void {
                $table->unique(
                    ['tenant_id', 'workspace_id', self::MAIN_BRANCH_COLUMN],
                    self::MAIN_BRANCH_INDEX,
                );
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('branches', self::MAIN_BRANCH_INDEX)) {
            Schema::table('branches', function (Blueprint $table): void {
                $table->dropUnique(self::MAIN_BRANCH_INDEX);
            });
        }

        if (Schema::hasColumn('branches', self::MAIN_BRANCH_COLUMN)) {
            Schema::table('branches', function (Blueprint $table): void {
                $table->dropColumn(self::MAIN_BRANCH_COLUMN);
            });
        }
    }
};
