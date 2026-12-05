<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_accounting_contract_revisions', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'contract_id', 'id'],
                'proj_contract_revs_contract_id_unique',
            );
        });

        Schema::table('project_accounting_contract_milestones', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'contract_revision_id', 'id'],
                'proj_contract_miles_revision_id_unique',
            );
        });

        Schema::table('project_accounting_contract_guarantees', function (Blueprint $table): void {
            $table->unsignedBigInteger('contract_milestone_id')->nullable()->after('contract_revision_id');
        });

        Schema::table('project_accounting_contract_guarantees', function (Blueprint $table): void {
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                $table->dropForeign(['tenant_id', 'workspace_id', 'contract_revision_id']);
            } else {
                $table->dropForeign('proj_guarantees_revision_fk');
            }
        });

        Schema::table('project_accounting_contract_guarantees', function (Blueprint $table): void {
            $table->foreign(
                ['tenant_id', 'workspace_id', 'contract_id', 'contract_revision_id'],
                'proj_guarantees_contract_revision_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'contract_id', 'id'])
                ->on('project_accounting_contract_revisions')
                ->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'contract_revision_id', 'contract_milestone_id'],
                'proj_guarantees_milestone_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'contract_revision_id', 'id'])
                ->on('project_accounting_contract_milestones')
                ->restrictOnDelete();

            $table->index(
                ['tenant_id', 'workspace_id', 'contract_milestone_id'],
                'proj_guarantees_milestone_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('project_accounting_contract_guarantees', function (Blueprint $table): void {
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                $table->dropForeign(['tenant_id', 'workspace_id', 'contract_revision_id', 'contract_milestone_id']);
                $table->dropForeign(['tenant_id', 'workspace_id', 'contract_id', 'contract_revision_id']);
            } else {
                $table->dropForeign('proj_guarantees_milestone_fk');
                $table->dropForeign('proj_guarantees_contract_revision_fk');
            }

            $table->dropIndex('proj_guarantees_milestone_index');
            $table->dropColumn('contract_milestone_id');
        });

        Schema::table('project_accounting_contract_guarantees', function (Blueprint $table): void {
            $table->foreign(['tenant_id', 'workspace_id', 'contract_revision_id'], 'proj_guarantees_revision_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('project_accounting_contract_revisions')
                ->restrictOnDelete();
        });

        Schema::table('project_accounting_contract_milestones', function (Blueprint $table): void {
            $table->dropUnique('proj_contract_miles_revision_id_unique');
        });

        Schema::table('project_accounting_contract_revisions', function (Blueprint $table): void {
            $table->dropUnique('proj_contract_revs_contract_id_unique');
        });
    }
};
