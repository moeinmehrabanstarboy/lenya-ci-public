<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $hasMismatchedBranch = DB::table('industry_delivery_stop_lines as delivery_lines')
            ->join('industry_workflow_items as delivery_stops', function ($join): void {
                $join->on('delivery_stops.id', '=', 'delivery_lines.delivery_stop_id')
                    ->on('delivery_stops.tenant_id', '=', 'delivery_lines.tenant_id')
                    ->on('delivery_stops.workspace_id', '=', 'delivery_lines.workspace_id');
            })
            ->whereColumn('delivery_lines.branch_id', '<>', 'delivery_stops.branch_id')
            ->exists();

        if ($hasMismatchedBranch) {
            throw new RuntimeException(
                'Industry delivery stop lines contain cross-branch rows; reconcile them before applying the branch-scope constraint.',
            );
        }

        Schema::table('industry_workflow_items', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'branch_id', 'id'],
                'industry_workflow_items_branch_scope_id_unique',
            );
        });

        Schema::table('industry_delivery_stop_lines', function (Blueprint $table): void {
            $table->foreign(
                ['tenant_id', 'workspace_id', 'branch_id', 'delivery_stop_id'],
                'industry_delivery_lines_stop_branch_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])
                ->on('industry_workflow_items')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('industry_delivery_stop_lines', function (Blueprint $table): void {
            $table->dropForeign('industry_delivery_lines_stop_branch_fk');
        });

        Schema::table('industry_workflow_items', function (Blueprint $table): void {
            $table->dropUnique('industry_workflow_items_branch_scope_id_unique');
        });
    }
};
