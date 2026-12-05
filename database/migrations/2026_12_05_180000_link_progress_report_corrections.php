<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_accounting_progress_reports', function (Blueprint $table): void {
            $table->unsignedBigInteger('correction_of_id')->nullable()->after('project_id');
        });

        Schema::table('project_accounting_progress_reports', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'project_id', 'id'],
                'proj_progress_project_identity_unique',
            );
        });

        Schema::table('project_accounting_progress_reports', function (Blueprint $table): void {
            $table->foreign(
                ['tenant_id', 'workspace_id', 'project_id', 'correction_of_id'],
                'proj_progress_correction_source_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'project_id', 'id'])
                ->on('project_accounting_progress_reports')
                ->restrictOnDelete();

            $table->unique(
                ['tenant_id', 'workspace_id', 'project_id', 'correction_of_id'],
                'proj_progress_correction_source_unique',
            );
        });
    }

    public function down(): void
    {
        $sqlite = Schema::getConnection()->getDriverName() === 'sqlite';

        Schema::table('project_accounting_progress_reports', function (Blueprint $table) use ($sqlite): void {
            if ($sqlite) {
                $table->dropForeign([
                    'tenant_id',
                    'workspace_id',
                    'project_id',
                    'correction_of_id',
                ]);
            } else {
                $table->dropForeign('proj_progress_correction_source_fk');
            }

            $table->dropUnique('proj_progress_correction_source_unique');
            $table->dropUnique('proj_progress_project_identity_unique');
            $table->dropColumn('correction_of_id');
        });
    }
};
