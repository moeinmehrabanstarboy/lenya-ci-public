<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_idempotency_keys', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('api_token_id');
            $table->string('idempotency_key', 120);
            $table->char('payload_hash', 64);
            $table->string('status', 20)->default('processing');
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->json('response_body')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'api_idem_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'api_token_id'], 'api_idem_token_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('api_tokens')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'api_token_id', 'idempotency_key'], 'api_idem_scope_key_unique');
            $table->index(['tenant_id', 'workspace_id', 'status', 'expires_at'], 'api_idem_expiry_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_idempotency_keys');
    }
};
