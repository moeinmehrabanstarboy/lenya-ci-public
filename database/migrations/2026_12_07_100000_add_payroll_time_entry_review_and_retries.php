<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_time_entries', function (Blueprint $table): void {
            $table->dropUnique('pay_time_employee_date_type_unique');
            $table->index(
                ['tenant_id', 'workspace_id', 'employee_id', 'entry_date', 'entry_type', 'status'],
                'pay_time_employee_date_status_index',
            );
            $table->string('review_note', 500)->nullable()->after('note');
        });
    }

    public function down(): void
    {
        $hasMultipleAttempts = DB::table('payroll_time_entries')
            ->select(['tenant_id', 'workspace_id', 'employee_id', 'entry_date', 'entry_type'])
            ->groupBy('tenant_id', 'workspace_id', 'employee_id', 'entry_date', 'entry_type')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasMultipleAttempts) {
            throw new \\RuntimeException(
                'Cannot restore the unique payroll time-entry key while rejected/re-submitted attempts exist.',
            );
        }

        Schema::table('payroll_time_entries', function (Blueprint $table): void {
            $table->dropIndex('pay_time_employee_date_status_index');
            $table->dropColumn('review_note');
            $table->unique(
                ['tenant_id', 'workspace_id', 'employee_id', 'entry_date', 'entry_type'],
                'pay_time_employee_date_type_unique',
            );
        });
    }
};
