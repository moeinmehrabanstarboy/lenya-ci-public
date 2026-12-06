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
            $table->dropUnique('pay_run_revision_unique');
            $table->string('run_scope_key', 64)->default('workspace')->after('branch_id');
        });

        DB::statement(<<<'SQL'
            UPDATE payroll_runs
            SET run_scope_key = CASE
                WHEN branch_id IS NULL THEN CONCAT('workspace:', currency)
                ELSE CONCAT('branch:', branch_id, ':', currency)
            END
        SQL);

        Schema::table('payroll_runs', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'period_id', 'run_scope_key', 'revision'],
                'pay_run_scope_revision_unique',
            );
        });
    }

    public function down(): void
    {
        $hasScopedDuplicates = DB::table('payroll_runs')
            ->select('tenant_id', 'workspace_id', 'period_id', 'revision')
            ->groupBy('tenant_id', 'workspace_id', 'period_id', 'revision')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasScopedDuplicates) {
            throw new RuntimeException(
                'Cannot roll back payroll run scopes: multiple scoped runs share a period revision.',
            );
        }

        Schema::table('payroll_runs', function (Blueprint $table): void {
            $table->dropUnique('pay_run_scope_revision_unique');
            $table->dropColumn('run_scope_key');
            $table->unique(
                ['tenant_id', 'workspace_id', 'period_id', 'revision'],
                'pay_run_revision_unique',
            );
        });
    }
};
