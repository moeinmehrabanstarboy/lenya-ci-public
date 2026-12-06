<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEX = 'mfg_time_logs_operator_start_index';

    public function up(): void
    {
        if (Schema::hasIndex('manufacturing_operation_time_logs', self::INDEX)) {
            return;
        }

        Schema::table('manufacturing_operation_time_logs', function (Blueprint $table): void {
            $table->index(
                ['tenant_id', 'workspace_id', 'operator_user_id', 'started_at'],
                self::INDEX,
            );
        });
    }

    public function down(): void
    {
        if (! Schema::hasIndex('manufacturing_operation_time_logs', self::INDEX)) {
            return;
        }

        Schema::table('manufacturing_operation_time_logs', function (Blueprint $table): void {
            $table->dropIndex(self::INDEX);
        });
    }
};
