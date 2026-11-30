<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_budgets', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('category_id');
            $table->foreignId('created_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('name', 120);
            $table->decimal('target_amount', 20, 4);
            $table->char('currency', 3);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'financial_budgets_workspace_fk')
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'branch_id'],
                'financial_budgets_branch_fk'
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'category_id'],
                'financial_budgets_category_fk'
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('financial_categories')
                ->restrictOnDelete();

            $table->index(
                ['tenant_id', 'workspace_id', 'is_active', 'starts_on', 'ends_on'],
                'financial_budgets_workspace_period_index'
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'category_id', 'currency'],
                'financial_budgets_category_currency_index'
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'branch_id'],
                'financial_budgets_branch_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_budgets');
    }
};
