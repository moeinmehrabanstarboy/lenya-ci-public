<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEX = 'hosp_tasks_scope_id_unique';

    public function up(): void
    {
        if (
            ! Schema::hasTable('hospitality_housekeeping_tasks')
            || Schema::hasIndex('hospitality_housekeeping_tasks', self::INDEX)
        ) {
            return;
        }

        Schema::table('hospitality_housekeeping_tasks', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'branch_id', 'id'],
                self::INDEX,
            );
        });
    }

    public function down(): void
    {
        if (
            ! Schema::hasTable('hospitality_housekeeping_tasks')
            || ! Schema::hasIndex('hospitality_housekeeping_tasks', self::INDEX)
        ) {
            return;
        }

        Schema::table('hospitality_housekeeping_tasks', function (Blueprint $table): void {
            $table->dropUnique(self::INDEX);
        });
    }
};
