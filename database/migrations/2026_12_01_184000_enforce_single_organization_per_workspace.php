<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UNIQUE_INDEX = 'organizations_workspace_unique';

    public function up(): void
    {
        $duplicate = DB::table('organizations')
            ->select(['tenant_id', 'workspace_id'])
            ->groupBy(['tenant_id', 'workspace_id'])
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicate) {
            throw new RuntimeException(sprintf(
                'Cannot enforce one Organization per Workspace: duplicate Organization rows exist for tenant %s and workspace %s. Resolve the duplicate records and their references before retrying this migration.',
                $duplicate->tenant_id,
                $duplicate->workspace_id,
            ));
        }

        $workspaceUniqueExists = collect(Schema::getIndexes('organizations'))
            ->contains(static fn (array $index): bool => (
                ($index['unique'] ?? false) === true
                && ($index['columns'] ?? []) === ['workspace_id']
            ));

        if (! $workspaceUniqueExists && ! Schema::hasIndex('organizations', self::UNIQUE_INDEX)) {
            Schema::table('organizations', function (Blueprint $table): void {
                // Workspace IDs are globally unique primary keys. A unique
                // workspace_id enforces one Organization for each Workspace.
                $table->unique('workspace_id', self::UNIQUE_INDEX);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('organizations', self::UNIQUE_INDEX)) {
            Schema::table('organizations', function (Blueprint $table): void {
                $table->dropUnique(self::UNIQUE_INDEX);
            });
        }
    }
};
