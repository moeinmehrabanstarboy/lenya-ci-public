<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_roles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('role_key', 64)->unique();
            $table->string('name', 100);
            $table->json('permissions');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'workspace_id', 'name'], 'workspace_roles_scope_name_unique');
            $table->index(['tenant_id', 'workspace_id']);

            $table->foreign(['tenant_id', 'workspace_id'], 'workspace_roles_workspace_fk')
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_roles');
    }
};
