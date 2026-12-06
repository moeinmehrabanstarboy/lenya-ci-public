<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manufacturing_work_center_weekly_calendars', function (Blueprint $table): void {
            $table->json('shift_windows')->nullable();
        });

        Schema::table('manufacturing_work_center_date_overrides', function (Blueprint $table): void {
            $table->json('shift_windows')->nullable();
        });

        Schema::table('manufacturing_operation_capacity_allocations', function (Blueprint $table): void {
            $table->timestamp('allocation_start_at')->nullable();
            $table->timestamp('allocation_end_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('manufacturing_operation_capacity_allocations', function (Blueprint $table): void {
            $table->dropColumn(['allocation_start_at', 'allocation_end_at']);
        });

        Schema::table('manufacturing_work_center_date_overrides', function (Blueprint $table): void {
            $table->dropColumn('shift_windows');
        });

        Schema::table('manufacturing_work_center_weekly_calendars', function (Blueprint $table): void {
            $table->dropColumn('shift_windows');
        });
    }
};
