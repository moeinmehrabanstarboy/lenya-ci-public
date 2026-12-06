<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table): void {
            $table->unsignedBigInteger('tax_rule_set_id')->nullable()->after('period_id');
            $table->unsignedBigInteger('insurance_rule_set_id')->nullable()->after('tax_rule_set_id');

            $table->foreign(['tenant_id', 'workspace_id', 'tax_rule_set_id'], 'pay_run_tax_rule_set_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('payroll_rule_sets')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'workspace_id', 'insurance_rule_set_id'], 'pay_run_insurance_rule_set_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('payroll_rule_sets')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table): void {
            if (DB::getDriverName() === 'sqlite') {
                $table->dropForeign(['tenant_id', 'workspace_id', 'tax_rule_set_id']);
                $table->dropForeign(['tenant_id', 'workspace_id', 'insurance_rule_set_id']);
            } else {
                $table->dropForeign('pay_run_tax_rule_set_fk');
                $table->dropForeign('pay_run_insurance_rule_set_fk');
            }

            $table->dropColumn(['tax_rule_set_id', 'insurance_rule_set_id']);
        });
    }
};
