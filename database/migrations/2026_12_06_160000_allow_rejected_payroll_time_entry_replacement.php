<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                ALTER TABLE payroll_time_entries
                    DROP INDEX pay_time_employee_date_type_unique,
                    ADD COLUMN active_duplicate_key VARCHAR(64)
                        GENERATED ALWAYS AS (
                            CASE
                                WHEN status <> 'rejected'
                                THEN CONCAT(
                                    CAST(employee_id AS CHAR),
                                    '|',
                                    CAST(entry_date AS CHAR),
                                    '|',
                                    entry_type
                                )
                                ELSE NULL
                            END
                        ) STORED
            SQL);

            DB::statement(
                'CREATE UNIQUE INDEX pay_time_active_entry_unique '
                .'ON payroll_time_entries (tenant_id, workspace_id, active_duplicate_key)'
            );

            return;
        }

        if ($driver === 'sqlite') {
            DB::unprepared('DROP INDEX IF EXISTS pay_time_employee_date_type_unique');
            DB::unprepared(<<<'SQL'
                ALTER TABLE payroll_time_entries
                ADD COLUMN active_duplicate_key TEXT
                GENERATED ALWAYS AS (
                    CASE
                        WHEN status <> 'rejected'
                        THEN CAST(employee_id AS TEXT) || '|' || entry_date || '|' || entry_type
                        ELSE NULL
                    END
                ) STORED
            SQL);

            DB::unprepared(
                'CREATE UNIQUE INDEX pay_time_active_entry_unique '
                .'ON payroll_time_entries (tenant_id, workspace_id, active_duplicate_key)'
            );

            return;
        }

        throw new RuntimeException('Conditional payroll time-entry uniqueness is supported only on MySQL and SQLite.');
    }

    public function down(): void
    {
        $duplicateExists = DB::table('payroll_time_entries')
            ->select(['tenant_id', 'workspace_id', 'employee_id', 'entry_date', 'entry_type'])
            ->groupBy('tenant_id', 'workspace_id', 'employee_id', 'entry_date', 'entry_type')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicateExists) {
            throw new RuntimeException(
                'Payroll time-entry history contains rejected replacements; the original unique constraint cannot be restored without deleting history.'
            );
        }

        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared('DROP INDEX pay_time_active_entry_unique ON payroll_time_entries');
            DB::unprepared('ALTER TABLE payroll_time_entries DROP COLUMN active_duplicate_key');
            DB::unprepared(
                'CREATE UNIQUE INDEX pay_time_employee_date_type_unique '
                .'ON payroll_time_entries (tenant_id, workspace_id, employee_id, entry_date, entry_type)'
            );

            return;
        }

        if ($driver === 'sqlite') {
            DB::unprepared('DROP INDEX IF EXISTS pay_time_active_entry_unique');
            DB::unprepared('ALTER TABLE payroll_time_entries DROP COLUMN active_duplicate_key');
            DB::unprepared(
                'CREATE UNIQUE INDEX pay_time_employee_date_type_unique '
                .'ON payroll_time_entries (tenant_id, workspace_id, employee_id, entry_date, entry_type)'
            );

            return;
        }

        throw new RuntimeException('Conditional payroll time-entry uniqueness is supported only on MySQL and SQLite.');
    }
};
