<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_role_history', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('from_role_key', 64);
            $table->string('to_role_key', 64);
            $table->string('name_before', 100);
            $table->string('name_after', 100);
            $table->json('permissions_before');
            $table->json('permissions_after');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');

            $table->index(
                ['tenant_id', 'workspace_id', 'from_role_key', 'created_at'],
                'workspace_role_history_from_idx',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'to_role_key', 'created_at'],
                'workspace_role_history_to_idx',
            );
            $table->foreign(['tenant_id', 'workspace_id'], 'workspace_role_history_workspace_fk')
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_role_history');
    }
};
