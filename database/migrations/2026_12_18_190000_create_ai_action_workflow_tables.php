<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_action_workflows', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('user_id');
            $table->char('idempotency_key_hash', 64);
            $table->char('plan_hash', 64);
            $table->string('status', 32);
            $table->unsignedInteger('steps_total');
            $table->unsignedInteger('steps_completed')->default(0);
            $table->unsignedInteger('current_step_sequence')->nullable();
            $table->string('failure_code', 80)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id'], 'ai_action_workflows_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->cascadeOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'ai_action_workflows_scope_id_unique');
            $table->unique(
                ['tenant_id', 'workspace_id', 'user_id', 'idempotency_key_hash'],
                'ai_action_workflows_idempotency_unique',
            );
            $table->index(['tenant_id', 'workspace_id', 'user_id', 'status'], 'ai_action_workflows_user_status_index');
        });

        Schema::create('ai_action_workflow_steps', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('workflow_id');
            $table->unsignedInteger('sequence');
            $table->string('step_key', 48);
            $table->string('tool_key', 100);
            $table->string('title', 180);
            $table->string('status', 32);
            $table->longText('arguments');
            $table->longText('bindings')->nullable();
            $table->unsignedBigInteger('action_run_id')->nullable();
            $table->longText('result')->nullable();
            $table->string('failure_code', 80)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'workflow_id'], 'ai_action_workflow_steps_workflow_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ai_action_workflows')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'action_run_id'], 'ai_action_workflow_steps_action_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ai_action_runs')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'ai_action_workflow_steps_scope_id_unique');
            $table->unique(
                ['tenant_id', 'workspace_id', 'workflow_id', 'id'],
                'ai_action_workflow_steps_workflow_id_unique',
            );
            $table->unique(
                ['tenant_id', 'workspace_id', 'workflow_id', 'sequence'],
                'ai_action_workflow_steps_sequence_unique',
            );
            $table->unique(
                ['tenant_id', 'workspace_id', 'workflow_id', 'step_key'],
                'ai_action_workflow_steps_key_unique',
            );
            $table->index(['tenant_id', 'workspace_id', 'workflow_id', 'status'], 'ai_action_workflow_steps_status_index');
        });

        Schema::create('ai_action_workflow_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('workflow_id');
            $table->unsignedBigInteger('workflow_step_id')->nullable();
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->string('event_key', 64);
            $table->json('metadata');
            $table->timestamp('created_at');

            $table->foreign(['tenant_id', 'workspace_id', 'workflow_id'], 'ai_action_workflow_events_workflow_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ai_action_workflows')->restrictOnDelete();
            $table->foreign(
                ['tenant_id', 'workspace_id', 'workflow_id', 'workflow_step_id'],
                'ai_action_workflow_events_step_fk',
            )->references(['tenant_id', 'workspace_id', 'workflow_id', 'id'])
                ->on('ai_action_workflow_steps')->restrictOnDelete();
            $table->index(
                ['tenant_id', 'workspace_id', 'workflow_id', 'created_at'],
                'ai_action_workflow_events_scope_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_action_workflow_events');
        Schema::dropIfExists('ai_action_workflow_steps');
        Schema::dropIfExists('ai_action_workflows');
    }
};
