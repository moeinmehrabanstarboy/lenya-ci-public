<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_intelligence_events', function (Blueprint $table): void {
            $table->id();
            $table->uuid('event_uuid')->unique();
            $table->string('event_name', 64)->index();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->unsignedBigInteger('workspace_id')->nullable();
            $table->string('module', 80)->nullable();
            $table->string('feature_key', 80)->nullable();
            $table->string('source', 32)->default('web');
            $table->char('session_fingerprint', 64)->nullable();
            $table->json('properties')->nullable();
            $table->unsignedSmallInteger('schema_version')->default(1);
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'platform_intelligence_workspace_fk')
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->nullOnDelete();

            $table->index(['event_name', 'occurred_at'], 'platform_intelligence_event_time_idx');
            $table->index(['user_id', 'occurred_at'], 'platform_intelligence_user_time_idx');
            $table->index(['tenant_id', 'workspace_id', 'occurred_at'], 'platform_intelligence_scope_time_idx');
            $table->index(['module', 'occurred_at'], 'platform_intelligence_module_time_idx');
            $table->index(['feature_key', 'occurred_at'], 'platform_intelligence_feature_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_intelligence_events');
    }
};
