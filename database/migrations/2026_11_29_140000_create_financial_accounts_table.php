<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'id'],
                'branches_tenant_workspace_id_unique'
            );
        });

        Schema::create('financial_accounts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();

            $table->string('name', 120);
            $table->string('type', 30);
            $table->char('currency', 3);
            $table->string('institution_name', 120)->nullable();
            $table->string('reference_hint', 32)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'financial_accounts_workspace_fk')
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'branch_id'],
                'financial_accounts_branch_fk'
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();

            $table->index(
                ['tenant_id', 'workspace_id', 'is_active'],
                'financial_accounts_workspace_status_index'
            );
            $table->index(
                ['tenant_id', 'branch_id'],
                'financial_accounts_branch_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_accounts');

        Schema::table('branches', function (Blueprint $table): void {
            $table->dropUnique('branches_tenant_workspace_id_unique');
        });
    }
};
