<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_invitations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('email', 255);
            $table->string('role', 50)->default('member');
            $table->char('token_hash', 64)->unique();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'workspace_invitations_workspace_fk')
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->cascadeOnDelete();

            $table->index(
                ['tenant_id', 'workspace_id', 'email'],
                'workspace_invitations_target_index'
            );
            $table->index(
                ['expires_at', 'accepted_at', 'revoked_at'],
                'workspace_invitations_state_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_invitations');
    }
};
