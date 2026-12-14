<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_action_runs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('tool_key', 100);
            $table->string('tool_version', 24);
            $table->string('operation', 12);
            $table->string('status', 24);
            $table->char('idempotency_key_hash', 64);
            $table->char('arguments_hash', 64);
            $table->longText('arguments');
            $table->longText('preview');
            $table->char('snapshot_hash', 64);
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->char('approved_snapshot_hash', 64)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('approval_expires_at')->nullable();
            $table->timestamp('execution_started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->longText('result')->nullable();
            $table->string('failure_code', 80)->nullable();
            $table->timestamps();

            $table->unique(
                ['tenant_id', 'workspace_id', 'user_id', 'idempotency_key_hash'],
                'ai_action_idempotency_unique',
            );
            $table->unique(
                ['tenant_id', 'workspace_id', 'id'],
                'ai_action_scope_id_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'user_id', 'status'],
                'ai_action_user_status_index',
            );
            $table->foreign(
                ['tenant_id', 'workspace_id'],
                'ai_action_workspace_scope_fk',
            )->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->cascadeOnDelete();
        });

        Schema::create('ai_action_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('action_id');
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->string('event_key', 48);
            $table->json('metadata');
            $table->timestamp('created_at');

            $table->index(
                ['tenant_id', 'workspace_id', 'action_id', 'created_at'],
                'ai_action_events_scope_index',
            );
            $table->foreign(
                ['tenant_id', 'workspace_id', 'action_id'],
                'ai_action_events_action_fk',
            )->references(['tenant_id', 'workspace_id', 'id'])
                ->on('ai_action_runs')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_action_events');
        Schema::dropIfExists('ai_action_runs');
    }
};
