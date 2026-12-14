<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_form_drafts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('form_key', 100);
            $table->string('form_version', 24);
            $table->string('status', 20)->index();
            $table->char('idempotency_key_hash', 64);
            $table->char('fields_hash', 64);
            $table->char('initial_fields_hash', 64);
            $table->longText('draft_data');
            $table->uuid('action_public_id')->nullable();
            $table->char('snapshot_hash', 64)->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->unique(
                ['tenant_id', 'workspace_id', 'user_id', 'idempotency_key_hash'],
                'ai_form_draft_idempotency_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'user_id', 'status'],
                'ai_form_draft_user_status_index',
            );
            $table->foreign(
                ['tenant_id', 'workspace_id'],
                'ai_form_draft_workspace_scope_fk',
            )->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_form_drafts');
    }
};
