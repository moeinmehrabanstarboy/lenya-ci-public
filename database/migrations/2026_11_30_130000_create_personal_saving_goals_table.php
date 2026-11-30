<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_saving_goals', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('financial_account_id');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('name', 120);
            $table->decimal('target_amount', 20, 4);
            $table->date('target_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'personal_saving_goals_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'financial_account_id'],
                'personal_saving_goals_account_fk'
            )->references(['tenant_id', 'workspace_id', 'id'])
                ->on('financial_accounts')->restrictOnDelete();

            $table->unique(
                ['tenant_id', 'workspace_id', 'financial_account_id'],
                'personal_saving_goals_account_unique'
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'is_active', 'target_date'],
                'personal_saving_goals_status_date_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_saving_goals');
    }
};
