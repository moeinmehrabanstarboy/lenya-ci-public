<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $sqlite = Schema::getConnection()->getDriverName() === 'sqlite';
        $stageChangeIndexExists = $sqlite
            ? DB::table('sqlite_master')
                ->where('type', 'index')
                ->where('name', 'proj_wbs_changes_stage_revision_index')
                ->exists()
            : DB::table('information_schema.STATISTICS')
                ->whereRaw('TABLE_SCHEMA = DATABASE()')
                ->where('TABLE_NAME', 'project_accounting_wbs_stage_changes')
                ->where('INDEX_NAME', 'proj_wbs_changes_stage_revision_index')
                ->exists();

        if (! $stageChangeIndexExists) {
            Schema::table('project_accounting_wbs_stage_changes', function (Blueprint $table): void {
                $table->index(
                    ['tenant_id', 'workspace_id', 'project_id', 'wbs_revision_id', 'stage_id'],
                    'proj_wbs_changes_stage_revision_index',
                );
            });
        }

        Schema::table('project_accounting_wbs_stage_changes', function (Blueprint $table): void {
            $table->foreign(
                ['tenant_id', 'workspace_id', 'project_id', 'wbs_revision_id', 'stage_id'],
                'proj_wbs_changes_stage_revision_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'project_id', 'wbs_revision_id', 'id'])
                ->on('project_accounting_stages')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        $sqlite = Schema::getConnection()->getDriverName() === 'sqlite';

        Schema::table('project_accounting_wbs_stage_changes', function (Blueprint $table) use ($sqlite): void {
            if ($sqlite) {
                $table->dropForeign([
                    'tenant_id',
                    'workspace_id',
                    'project_id',
                    'wbs_revision_id',
                    'stage_id',
                ]);
            } else {
                $table->dropForeign('proj_wbs_changes_stage_revision_fk');
            }
        });

        if ($sqlite) {
            Schema::table('project_accounting_wbs_stage_changes', function (Blueprint $table): void {
                $table->dropIndex('proj_wbs_changes_stage_revision_index');
            });
        }

        // On MySQL, keep the supporting index: another composite foreign key
        // may rely on it as the child-side index. The earlier owning-table
        // migration removes it when the table itself is rolled back. On a
        // partial rollback, up() detects and safely reuses this index.
    }
};
