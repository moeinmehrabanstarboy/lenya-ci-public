<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_knowledge_sources', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('title', 180);
            $table->string('original_filename', 180);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size');
            $table->char('checksum', 64);
            $table->string('storage_path', 255);
            $table->string('status', 20)->default('pending');
            $table->timestamp('retention_until');
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'ai_knowledge_src_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->cascadeOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'ai_knowledge_src_scope_id_unique');
            $table->index(['tenant_id', 'workspace_id', 'status', 'deleted_at'], 'ai_knowledge_src_retrieval_idx');
            $table->index(['tenant_id', 'workspace_id', 'retention_until'], 'ai_knowledge_src_expiry_idx');
            $table->index(['tenant_id', 'workspace_id', 'checksum'], 'ai_knowledge_src_checksum_idx');
        });

        Schema::create('ai_knowledge_chunks', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('source_id');
            $table->unsignedInteger('chunk_index');
            $table->unsignedInteger('page_number')->nullable();
            $table->longText('content');
            $table->json('search_terms');
            $table->unsignedInteger('token_count')->default(0);
            $table->char('content_hash', 64);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'source_id'],
                'ai_knowledge_chunk_source_scope_fk'
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('ai_knowledge_sources')
                ->cascadeOnDelete();

            $table->unique(['source_id', 'chunk_index'], 'ai_knowledge_chunk_position_unique');
            $table->index(['tenant_id', 'workspace_id', 'source_id'], 'ai_knowledge_chunk_workspace_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_knowledge_chunks');
        Schema::dropIfExists('ai_knowledge_sources');
    }
};
