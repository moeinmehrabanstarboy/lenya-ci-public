<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function workspaceForeign(Blueprint $table, string $name): void
    {
        $table->foreign(['tenant_id', 'workspace_id'], $name)
            ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
    }

    public function up(): void
    {
        Schema::create('project_accounting_wbs_revisions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('based_on_revision_id')->nullable();
            $table->unsignedInteger('revision_number');
            $table->string('status', 20)->default('draft');
            $table->text('change_reason')->nullable();
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $this->workspaceForeign($table, 'proj_wbs_revisions_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'project_id'], 'proj_wbs_revisions_project_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('project_accounting_projects')
                ->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('approved_by')->references('id')->on('users')->nullOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'proj_wbs_revisions_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'project_id', 'id'], 'proj_wbs_revisions_project_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'project_id', 'revision_number'], 'proj_wbs_revisions_number_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'proj_wbs_revisions_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'project_id', 'status', 'revision_number'], 'proj_wbs_revisions_status_index');
        });

        // MySQL cannot resolve a self-referencing composite FK until the referenced unique key exists.
        Schema::table('project_accounting_wbs_revisions', function (Blueprint $table): void {
            $table->foreign(['tenant_id', 'workspace_id', 'project_id', 'based_on_revision_id'], 'proj_wbs_revisions_parent_fk')
                ->references(['tenant_id', 'workspace_id', 'project_id', 'id'])
                ->on('project_accounting_wbs_revisions')
                ->restrictOnDelete();
        });

        Schema::table('project_accounting_stages', function (Blueprint $table): void {
            $table->unsignedBigInteger('wbs_revision_id')->nullable()->after('project_id');
        });

        Schema::table('project_accounting_progress_reports', function (Blueprint $table): void {
            $table->unsignedBigInteger('wbs_revision_id')->nullable()->after('project_id');
        });

        $legacyProjects = DB::table('project_accounting_stages')
            ->select('tenant_id', 'workspace_id', 'project_id')
            ->whereNull('wbs_revision_id')
            ->groupBy('tenant_id', 'workspace_id', 'project_id')
            ->get();

        foreach ($legacyProjects as $scope) {
            $project = DB::table('project_accounting_projects')
                ->where('tenant_id', $scope->tenant_id)
                ->where('workspace_id', $scope->workspace_id)
                ->where('id', $scope->project_id)
                ->first(['created_by']);

            $hasApprovedStages = DB::table('project_accounting_stages')
                ->where('tenant_id', $scope->tenant_id)
                ->where('workspace_id', $scope->workspace_id)
                ->where('project_id', $scope->project_id)
                ->where('status', 'approved')
                ->exists();

            $approvedAt = DB::table('project_accounting_stages')
                ->where('tenant_id', $scope->tenant_id)
                ->where('workspace_id', $scope->workspace_id)
                ->where('project_id', $scope->project_id)
                ->max('approved_at');

            $revisionKey = 'wbs-baseline-'.substr(hash('sha256', $scope->tenant_id.':'.$scope->workspace_id.':'.$scope->project_id), 0, 40);
            $revisionId = DB::table('project_accounting_wbs_revisions')->insertGetId([
                'tenant_id' => $scope->tenant_id,
                'workspace_id' => $scope->workspace_id,
                'project_id' => $scope->project_id,
                'based_on_revision_id' => null,
                'revision_number' => 1,
                'status' => $hasApprovedStages ? 'approved' : 'draft',
                'change_reason' => 'نسخه پایه منتقل‌شده از ساختار قبلی پروژه',
                'idempotency_key' => $revisionKey,
                'payload_hash' => hash('sha256', 'wbs-baseline:'.$scope->tenant_id.':'.$scope->workspace_id.':'.$scope->project_id),
                'created_by' => $project?->created_by,
                'approved_by' => null,
                'approved_at' => $hasApprovedStages ? ($approvedAt ?? now()) : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('project_accounting_stages')
                ->where('tenant_id', $scope->tenant_id)
                ->where('workspace_id', $scope->workspace_id)
                ->where('project_id', $scope->project_id)
                ->whereNull('wbs_revision_id')
                ->update(['wbs_revision_id' => $revisionId, 'updated_at' => now()]);
        }

        Schema::table('project_accounting_stages', function (Blueprint $table): void {
            $table->unsignedBigInteger('wbs_revision_id')->nullable(false)->change();
        });

        $reports = DB::table('project_accounting_progress_reports')
            ->whereNull('wbs_revision_id')
            ->get(['id', 'tenant_id', 'workspace_id']);

        foreach ($reports as $report) {
            $revisionId = DB::table('project_accounting_progress_items as items')
                ->join('project_accounting_stages as stages', function ($join): void {
                    $join->on('stages.id', '=', 'items.stage_id')
                        ->on('stages.tenant_id', '=', 'items.tenant_id')
                        ->on('stages.workspace_id', '=', 'items.workspace_id');
                })
                ->where('items.tenant_id', $report->tenant_id)
                ->where('items.workspace_id', $report->workspace_id)
                ->where('items.progress_report_id', $report->id)
                ->value('stages.wbs_revision_id');

            if ($revisionId !== null) {
                DB::table('project_accounting_progress_reports')
                    ->where('tenant_id', $report->tenant_id)
                    ->where('workspace_id', $report->workspace_id)
                    ->where('id', $report->id)
                    ->update(['wbs_revision_id' => $revisionId, 'updated_at' => now()]);
            }
        }

        Schema::table('project_accounting_stages', function (Blueprint $table): void {
            $table->dropUnique('proj_stages_code_unique');
            $table->unique(
                ['tenant_id', 'workspace_id', 'project_id', 'wbs_revision_id', 'code'],
                'proj_stages_code_revision_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'project_id', 'wbs_revision_id', 'parent_stage_id'],
                'proj_stages_revision_tree_index',
            );
            $table->foreign(['tenant_id', 'workspace_id', 'project_id', 'wbs_revision_id'], 'proj_stages_wbs_revision_fk')
                ->references(['tenant_id', 'workspace_id', 'project_id', 'id'])
                ->on('project_accounting_wbs_revisions')
                ->restrictOnDelete();
        });

        Schema::table('project_accounting_progress_reports', function (Blueprint $table): void {
            $table->foreign(['tenant_id', 'workspace_id', 'project_id', 'wbs_revision_id'], 'proj_progress_reports_wbs_revision_fk')
                ->references(['tenant_id', 'workspace_id', 'project_id', 'id'])
                ->on('project_accounting_wbs_revisions')
                ->restrictOnDelete();
            $table->index(
                ['tenant_id', 'workspace_id', 'project_id', 'wbs_revision_id', 'status'],
                'proj_progress_reports_revision_status_index',
            );
        });
    }

    public function down(): void
    {
        $duplicateCodes = DB::table('project_accounting_stages')
            ->select('tenant_id', 'workspace_id', 'project_id', 'code')
            ->groupBy('tenant_id', 'workspace_id', 'project_id', 'code')
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicateCodes) {
            throw new RuntimeException(
                'WBS revision data contains reused stage codes. Archive or reconcile later revisions before rolling back this schema.',
            );
        }

        $sqlite = Schema::getConnection()->getDriverName() === 'sqlite';

        Schema::table('project_accounting_wbs_revisions', function (Blueprint $table) use ($sqlite): void {
            if ($sqlite) {
                $table->dropForeign(['tenant_id', 'workspace_id', 'project_id', 'based_on_revision_id']);
            } else {
                $table->dropForeign('proj_wbs_revisions_parent_fk');
            }
        });

        Schema::table('project_accounting_progress_reports', function (Blueprint $table) use ($sqlite): void {
            if ($sqlite) {
                $table->dropForeign(['tenant_id', 'workspace_id', 'project_id', 'wbs_revision_id']);
            } else {
                $table->dropForeign('proj_progress_reports_wbs_revision_fk');
            }
            $table->dropIndex('proj_progress_reports_revision_status_index');
            $table->dropColumn('wbs_revision_id');
        });

        Schema::table('project_accounting_stages', function (Blueprint $table) use ($sqlite): void {
            if ($sqlite) {
                $table->dropForeign(['tenant_id', 'workspace_id', 'project_id', 'wbs_revision_id']);
            } else {
                $table->dropForeign('proj_stages_wbs_revision_fk');
            }
            $table->dropIndex('proj_stages_revision_tree_index');
            $table->dropUnique('proj_stages_code_revision_unique');
            $table->dropColumn('wbs_revision_id');
            $table->unique(['tenant_id', 'workspace_id', 'project_id', 'code'], 'proj_stages_code_unique');
        });

        Schema::dropIfExists('project_accounting_wbs_revisions');
    }
};
