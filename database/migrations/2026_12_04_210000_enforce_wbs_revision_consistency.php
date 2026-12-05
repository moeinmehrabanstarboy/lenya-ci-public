<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_accounting_stages', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'project_id', 'wbs_revision_id', 'id'],
                'proj_stages_revision_identity_unique',
            );
        });

        Schema::table('project_accounting_stages', function (Blueprint $table): void {
            $table->foreign(
                ['tenant_id', 'workspace_id', 'project_id', 'wbs_revision_id', 'parent_stage_id'],
                'proj_stages_revision_parent_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'project_id', 'wbs_revision_id', 'id'])
                ->on('project_accounting_stages')
                ->restrictOnDelete();
        });

        Schema::table('project_accounting_progress_reports', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'project_id', 'wbs_revision_id', 'id'],
                'proj_progress_revision_identity_unique',
            );
        });

        Schema::table('project_accounting_progress_items', function (Blueprint $table): void {
            // Zero is deliberately an invalid scope sentinel: an omitted scope on a raw insert
            // will fail the composite FKs rather than bypassing project/revision consistency.
            $table->unsignedBigInteger('project_id')->default(0)->after('progress_report_id');
            $table->unsignedBigInteger('wbs_revision_id')->default(0)->after('project_id');
        });

        $items = DB::table('project_accounting_progress_items as items')
            ->join('project_accounting_progress_reports as reports', function ($join): void {
                $join->on('reports.id', '=', 'items.progress_report_id')
                    ->on('reports.tenant_id', '=', 'items.tenant_id')
                    ->on('reports.workspace_id', '=', 'items.workspace_id');
            })
            ->join('project_accounting_stages as stages', function ($join): void {
                $join->on('stages.id', '=', 'items.stage_id')
                    ->on('stages.tenant_id', '=', 'items.tenant_id')
                    ->on('stages.workspace_id', '=', 'items.workspace_id');
            })
            ->orderBy('items.id')
            ->get([
                'items.id',
                'items.tenant_id',
                'items.workspace_id',
                'reports.project_id as report_project_id',
                'reports.wbs_revision_id as report_wbs_revision_id',
                'stages.project_id as stage_project_id',
                'stages.wbs_revision_id as stage_wbs_revision_id',
            ]);

        foreach ($items as $item) {
            if ($item->report_wbs_revision_id === null
                || (int) $item->report_project_id !== (int) $item->stage_project_id
                || (int) $item->report_wbs_revision_id !== (int) $item->stage_wbs_revision_id) {
                throw new RuntimeException(
                    'A historical project progress item does not match its report project and WBS revision. Reconcile this record before enforcing revision scope.',
                );
            }

            DB::table('project_accounting_progress_items')
                ->where('tenant_id', $item->tenant_id)
                ->where('workspace_id', $item->workspace_id)
                ->where('id', $item->id)
                ->update([
                    'project_id' => $item->report_project_id,
                    'wbs_revision_id' => $item->report_wbs_revision_id,
                ]);
        }

        Schema::table('project_accounting_progress_items', function (Blueprint $table): void {
            $table->foreign(
                ['tenant_id', 'workspace_id', 'project_id', 'wbs_revision_id', 'progress_report_id'],
                'proj_progress_items_report_revision_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'project_id', 'wbs_revision_id', 'id'])
                ->on('project_accounting_progress_reports')
                ->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'project_id', 'wbs_revision_id', 'stage_id'],
                'proj_progress_items_stage_revision_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'project_id', 'wbs_revision_id', 'id'])
                ->on('project_accounting_stages')
                ->restrictOnDelete();

            $table->index(
                ['tenant_id', 'workspace_id', 'project_id', 'wbs_revision_id', 'progress_report_id'],
                'proj_progress_items_revision_index',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'project_id', 'wbs_revision_id', 'stage_id'],
                'proj_progress_items_stage_revision_index',
            );
        });
    }

    public function down(): void
    {
        $sqlite = Schema::getConnection()->getDriverName() === 'sqlite';

        Schema::table('project_accounting_progress_items', function (Blueprint $table) use ($sqlite): void {
            if ($sqlite) {
                $table->dropForeign(['tenant_id', 'workspace_id', 'project_id', 'wbs_revision_id', 'progress_report_id']);
                $table->dropForeign(['tenant_id', 'workspace_id', 'project_id', 'wbs_revision_id', 'stage_id']);
            } else {
                $table->dropForeign('proj_progress_items_report_revision_fk');
                $table->dropForeign('proj_progress_items_stage_revision_fk');
            }
            $table->dropIndex('proj_progress_items_revision_index');
            $table->dropIndex('proj_progress_items_stage_revision_index');
            $table->dropColumn(['project_id', 'wbs_revision_id']);
        });

        Schema::table('project_accounting_progress_reports', function (Blueprint $table): void {
            $table->dropUnique('proj_progress_revision_identity_unique');
        });

        Schema::table('project_accounting_stages', function (Blueprint $table) use ($sqlite): void {
            if ($sqlite) {
                $table->dropForeign(['tenant_id', 'workspace_id', 'project_id', 'wbs_revision_id', 'parent_stage_id']);
            } else {
                $table->dropForeign('proj_stages_revision_parent_fk');
            }
            $table->dropUnique('proj_stages_revision_identity_unique');
        });
    }
};
