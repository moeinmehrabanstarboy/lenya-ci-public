<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_slip_time_summaries', function (Blueprint $table): void {
            $table->unsignedInteger('absence_minutes')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('payroll_slip_time_summaries', function (Blueprint $table): void {
            $table->dropColumn('absence_minutes');
        });
    }
};
