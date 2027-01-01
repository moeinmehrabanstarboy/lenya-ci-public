<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_product_feedback', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->unsignedBigInteger('workspace_id')->nullable();
            $table->unsignedTinyInteger('rating');
            $table->string('category', 40);
            $table->string('module', 80)->nullable();
            $table->string('feature_key', 80)->nullable();
            $table->string('status', 24)->default('new');
            $table->timestamp('submitted_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'platform_feedback_workspace_fk')
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->nullOnDelete();

            $table->index(['category', 'submitted_at'], 'platform_feedback_category_time_idx');
            $table->index(['module', 'submitted_at'], 'platform_feedback_module_time_idx');
            $table->index(['tenant_id', 'workspace_id', 'submitted_at'], 'platform_feedback_scope_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_product_feedback');
    }
};
