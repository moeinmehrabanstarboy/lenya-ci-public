<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_accounting_stages', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'project_id', 'id'],
                'proj_stages_project_scope_id_unique',
            );
        });

        Schema::create('project_accounting_stage_assignments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('stage_id');
            $table->unsignedBigInteger('assignee_user_id');
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->timestamp('assigned_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'project_id'], 'proj_stage_assignments_project_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('project_accounting_projects')
                ->cascadeOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'project_id', 'stage_id'], 'proj_stage_assignments_stage_fk')
                ->references(['tenant_id', 'workspace_id', 'project_id', 'id'])
                ->on('project_accounting_stages')
                ->cascadeOnDelete();
            $table->foreign('assignee_user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('assigned_by')->references('id')->on('users')->nullOnDelete();

            $table->unique(
                ['tenant_id', 'workspace_id', 'project_id', 'stage_id'],
                'proj_stage_assignments_stage_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'assignee_user_id'],
                'proj_stage_assignments_assignee_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_accounting_stage_assignments');

        Schema::table('project_accounting_stages', function (Blueprint $table): void {
            $table->dropUnique('proj_stages_project_scope_id_unique');
        });
    }
};
