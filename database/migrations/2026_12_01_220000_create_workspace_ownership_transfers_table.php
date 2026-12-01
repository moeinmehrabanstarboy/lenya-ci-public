<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_ownership_transfers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->foreignId('from_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('to_user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('pending');
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('declined_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'workspace_ownership_transfers_workspace_fk')
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->cascadeOnDelete();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'from_user_id'],
                'workspace_ownership_transfer_from_membership_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'user_id'])
                ->on('workspace_user')
                ->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'to_user_id'],
                'workspace_ownership_transfer_to_membership_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'user_id'])
                ->on('workspace_user')
                ->restrictOnDelete();

            $table->unique(['id', 'tenant_id', 'workspace_id'], 'workspace_ownership_transfer_context_unique');
            $table->index(['tenant_id', 'to_user_id', 'status', 'expires_at'], 'workspace_ownership_transfer_recipient_index');
            $table->index(['tenant_id', 'workspace_id', 'status'], 'workspace_ownership_transfer_workspace_index');
            $table->index(['tenant_id', 'from_user_id', 'status'], 'workspace_ownership_transfer_sender_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_ownership_transfers');
    }
};
