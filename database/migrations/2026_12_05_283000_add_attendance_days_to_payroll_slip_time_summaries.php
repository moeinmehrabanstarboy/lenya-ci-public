<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_slip_time_summaries', function (Blueprint $table): void {
            $table->unsignedSmallInteger('attendance_days')->default(0)->after('attendance_minutes');
        });
    }

    public function down(): void
    {
        Schema::table('payroll_slip_time_summaries', function (Blueprint $table): void {
            $table->dropColumn('attendance_days');
        });
    }
};
