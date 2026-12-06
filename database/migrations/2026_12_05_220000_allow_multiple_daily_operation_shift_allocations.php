<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manufacturing_operation_capacity_allocations', function (Blueprint $table): void {
            // The old unique index also supports the operation foreign-key prefix.
            // Add its replacement first so MySQL never leaves that FK without an index.
            $table->unique(
                ['tenant_id', 'workspace_id', 'operation_id', 'schedule_revision', 'allocation_start_at'],
                'mfg_capacity_alloc_operation_time_unique',
            );
            $table->dropUnique('mfg_capacity_alloc_operation_day_unique');
        });
    }

    public function down(): void
    {
        $hasMultipleDailyAllocations = DB::table('manufacturing_operation_capacity_allocations')
            ->select('tenant_id', 'workspace_id', 'operation_id', 'schedule_revision', 'allocation_date')
            ->groupBy('tenant_id', 'workspace_id', 'operation_id', 'schedule_revision', 'allocation_date')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasMultipleDailyAllocations) {
            throw new RuntimeException(
                'Cannot restore one-allocation-per-day constraint while timed schedule segments exist.',
            );
        }

        Schema::table('manufacturing_operation_capacity_allocations', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'operation_id', 'schedule_revision', 'allocation_date'],
                'mfg_capacity_alloc_operation_day_unique',
            );
            $table->dropUnique('mfg_capacity_alloc_operation_time_unique');
        });
    }
};
