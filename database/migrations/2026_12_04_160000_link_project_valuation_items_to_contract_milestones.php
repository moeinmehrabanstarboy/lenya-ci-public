<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_accounting_valuation_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('contract_milestone_id')->nullable()->after('stage_id');
            $table->index(
                ['tenant_id', 'workspace_id', 'contract_milestone_id'],
                'proj_valuation_items_milestone_index',
            );
            $table->foreign(
                ['tenant_id', 'workspace_id', 'contract_milestone_id'],
                'proj_valuation_items_milestone_fk',
            )->references(['tenant_id', 'workspace_id', 'id'])
                ->on('project_accounting_contract_milestones')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('project_accounting_valuation_items', function (Blueprint $table): void {
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                $table->dropForeign(['tenant_id', 'workspace_id', 'contract_milestone_id']);
            } else {
                $table->dropForeign('proj_valuation_items_milestone_fk');
            }
            $table->dropIndex('proj_valuation_items_milestone_index');
            $table->dropColumn('contract_milestone_id');
        });
    }
};
