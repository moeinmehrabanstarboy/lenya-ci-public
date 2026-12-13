<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_workspace_selections', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('subscription_id');
            $table->unsignedBigInteger('workspace_id');
            $table->boolean('is_writable')->default(false);
            $table->foreignId('selected_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('selected_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['tenant_id', 'subscription_id', 'workspace_id'],
                'subscription_workspace_selection_unique',
            );

            // These composite keys make it impossible to associate a payer's
            // selection with a Workspace or Subscription from another Tenant.
            $table->foreign(
                ['tenant_id', 'subscription_id'],
                'subscription_workspace_selection_subscription_fk',
            )
                ->references(['tenant_id', 'id'])
                ->on('subscriptions')
                ->cascadeOnDelete();

            $table->foreign(
                ['tenant_id', 'workspace_id'],
                'subscription_workspace_selection_workspace_fk',
            )
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->cascadeOnDelete();

            $table->index(['tenant_id', 'subscription_id', 'is_writable'], 'subscription_workspace_selection_writable_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_workspace_selections');
    }
};
