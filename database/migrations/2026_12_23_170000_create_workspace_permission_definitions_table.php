<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_permission_definitions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('code', 40);
            $table->string('permission_key', 120);
            $table->string('name', 100);
            $table->string('description', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(
                ['tenant_id', 'workspace_id', 'code'],
                'workspace_permission_definitions_scope_code_unique',
            );
            $table->unique(
                ['tenant_id', 'workspace_id', 'permission_key'],
                'workspace_permission_definitions_scope_key_unique',
            );
            $table->index(['tenant_id', 'workspace_id']);

            $table->foreign(
                ['tenant_id', 'workspace_id'],
                'workspace_permission_definitions_workspace_fk',
            )
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_permission_definitions');
    }
};
