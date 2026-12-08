<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_private_memories', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->longText('content');
            $table->string('source_type', 32)->default('manual');
            $table->string('source_id', 191)->nullable();
            $table->string('source_title', 191)->nullable();
            $table->string('sensitivity', 20)->default('normal');
            $table->string('conversation_id', 100)->nullable();
            $table->timestamp('consent_granted_at');
            $table->timestamp('expires_at');
            $table->timestamp('last_accessed_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'ai_private_mem_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->cascadeOnDelete();

            $table->foreign(['tenant_id', 'user_id'], 'ai_private_mem_tenant_user_fk')
                ->references(['tenant_id', 'user_id'])->on('tenant_user')->cascadeOnDelete();

            $table->index(
                ['tenant_id', 'workspace_id', 'user_id', 'expires_at'],
                'ai_private_mem_owner_expiry_idx'
            );
            $table->index(['tenant_id', 'workspace_id', 'conversation_id'], 'ai_private_mem_conversation_idx');
        });

        Schema::create('ai_workspace_memories', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('title', 160);
            $table->longText('content');
            $table->string('source_type', 32)->default('manual');
            $table->string('source_id', 191)->nullable();
            $table->string('source_title', 191)->nullable();
            $table->string('sensitivity', 20)->default('normal');
            $table->timestamp('consent_granted_at');
            $table->timestamp('expires_at');
            $table->timestamp('last_accessed_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'ai_workspace_mem_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->cascadeOnDelete();

            $table->index(['tenant_id', 'workspace_id', 'expires_at'], 'ai_workspace_mem_expiry_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_workspace_memories');
        Schema::dropIfExists('ai_private_memories');
    }
};
