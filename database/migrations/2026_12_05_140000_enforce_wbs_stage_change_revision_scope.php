<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_accounting_wbs_stage_changes', function (Blueprint $table): void {
            $table->index(
                ['tenant_id', 'workspace_id', 'project_id', 'wbs_revision_id', 'stage_id'],
                'proj_wbs_changes_stage_revision_index',
            );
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

            $table->dropIndex('proj_wbs_changes_stage_revision_index');
        });
    }
};
