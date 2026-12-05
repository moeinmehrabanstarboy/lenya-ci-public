<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_contract_terminations', function (Blueprint $table): void {
            $table->json('employee_before_snapshot')->nullable()->after('after_snapshot');
            $table->json('employee_after_snapshot')->nullable()->after('employee_before_snapshot');
        });
    }

    public function down(): void
    {
        Schema::table('payroll_contract_terminations', function (Blueprint $table): void {
            $table->dropColumn(['employee_before_snapshot', 'employee_after_snapshot']);
        });
    }
};
