<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_conversations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('workspace_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('scope', 20)->default('private');
            $table->string('title', 160)->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'scope', 'last_message_at', 'id'], 'ai_conversations_owner_order_idx');
            $table->index(['tenant_id', 'workspace_id', 'scope', 'last_message_at', 'id'], 'ai_conversations_workspace_order_idx');
        });

        Schema::create('ai_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('conversation_id')->constrained('ai_conversations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('client_request_id', 36);
            $table->string('status', 24)->default('received');
            $table->string('failure_code', 80)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['conversation_id', 'user_id', 'client_request_id'],
                'ai_requests_client_idempotency_unique',
            );
            $table->index(['user_id', 'status', 'created_at'], 'ai_requests_user_status_idx');
        });

        Schema::create('ai_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained('ai_conversations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('request_id')->nullable()->constrained('ai_requests')->nullOnDelete();
            $table->string('role', 20);
            $table->longText('content');
            $table->string('status', 24)->default('completed');
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'id'], 'ai_messages_conversation_order_idx');
            $table->index(['request_id', 'role'], 'ai_messages_request_role_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_messages');
        Schema::dropIfExists('ai_requests');
        Schema::dropIfExists('ai_conversations');
    }
};
