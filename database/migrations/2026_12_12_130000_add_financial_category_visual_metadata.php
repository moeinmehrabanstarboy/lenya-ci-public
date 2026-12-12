<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_categories', function (Blueprint $table): void {
            $table->string('icon', 64)->default('shapes');
            $table->char('color', 7)->default('#64748b');
            $table->boolean('is_system')->default(false);
            $table->string('template_key', 64)->nullable();
            $table->unique(['tenant_id', 'workspace_id', 'template_key'], 'financial_categories_template_unique');
        });
    }

    public function down(): void
    {
        Schema::table('financial_categories', function (Blueprint $table): void {
            $table->dropUnique('financial_categories_template_unique');
            $table->dropColumn(['icon', 'color', 'is_system', 'template_key']);
        });
    }
};
