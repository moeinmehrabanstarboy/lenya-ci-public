<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('industry_auto_service_resources', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('resource_type', 20);
            $table->string('code', 64);
            $table->string('name', 120);
            $table->unsignedTinyInteger('capacity_units')->default(1);
            $table->boolean('is_active')->default(true);
            $table->json('weekly_schedule')->nullable();
            $table->timestamp('calendar_configured_at')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'industry_auto_service_resource_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'industry_auto_service_resource_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign('created_by', 'industry_auto_service_resource_creator_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('updated_by', 'industry_auto_service_resource_updater_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(
                ['tenant_id', 'workspace_id', 'id'],
                'industry_auto_service_resource_scope_id_unique',
            );
            $table->unique(
                ['tenant_id', 'workspace_id', 'branch_id', 'resource_type', 'code'],
                'industry_auto_service_resource_code_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'branch_id', 'resource_type', 'is_active'],
                'industry_auto_service_resource_lookup_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('industry_auto_service_resources');
    }
};
