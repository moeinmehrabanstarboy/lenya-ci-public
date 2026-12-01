<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_memberships', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('user_id');
            $table->string('role', 32);
            $table->string('status', 20)->default('active');
            $table->boolean('is_default')->default(false);
            $table->unsignedBigInteger('default_branch_user_id')
                ->nullable()
                ->virtualAs('CASE WHEN is_default = 1 THEN user_id ELSE NULL END');
            $table->timestamps();

            $table->unique(
                ['tenant_id', 'workspace_id', 'branch_id', 'user_id'],
                'branch_memberships_scope_user_unique',
            );
            $table->unique(
                ['tenant_id', 'workspace_id', 'default_branch_user_id'],
                'branch_memberships_default_user_unique',
            );

            $table->foreign(['tenant_id', 'workspace_id'], 'branch_memberships_workspace_fk')
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'branch_id'],
                'branch_memberships_branch_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();

            $table->foreign('user_id', 'branch_memberships_user_fk')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();

            $table->index(
                ['tenant_id', 'workspace_id', 'branch_id', 'status', 'role'],
                'branch_memberships_branch_status_index',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'user_id', 'status'],
                'branch_memberships_user_status_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_memberships');
    }
};
