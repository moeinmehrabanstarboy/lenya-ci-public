<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_accounting_wbs_stage_changes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('wbs_revision_id');
            $table->unsignedBigInteger('stage_id');
            $table->unsignedBigInteger('changed_by');
            $table->json('previous_values');
            $table->json('new_values');
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'proj_wbs_changes_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'project_id', 'wbs_revision_id'], 'proj_wbs_changes_revision_fk')
                ->references(['tenant_id', 'workspace_id', 'project_id', 'id'])
                ->on('project_accounting_wbs_revisions')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'stage_id'], 'proj_wbs_changes_stage_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('project_accounting_stages')
                ->restrictOnDelete();
            $table->foreign('changed_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'proj_wbs_changes_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'wbs_revision_id', 'stage_id'], 'proj_wbs_changes_revision_stage_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_accounting_wbs_stage_changes');
    }
};
