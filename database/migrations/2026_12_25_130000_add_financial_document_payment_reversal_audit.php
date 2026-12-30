<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'financial_payable_payments',
        'financial_receivable_payments',
    ];

    private const AUDIT_COLUMNS = [
        'reversed_by',
        'reversal_reason',
        'reversal_idempotency_key',
        'reversal_payload_hash',
    ];

    public function up(): void
    {
        /*
         * The canonical 2026_12_22_200000 migration already creates these
         * audit columns, their foreign keys and indexes. This compatibility
         * migration verifies that schema contract without adding duplicates.
         */
        foreach (self::TABLES as $tableName) {
            foreach (self::AUDIT_COLUMNS as $columnName) {
                if (! Schema::hasColumn($tableName, $columnName)) {
                    throw new RuntimeException(sprintf(
                        'Expected %s.%s from the canonical financial payment reversal migration.',
                        $tableName,
                        $columnName,
                    ));
                }
            }
        }
    }

    public function down(): void
    {
        /*
         * The canonical 2026_12_22_200000 migration owns these columns.
         * This compatibility migration must never remove its schema or audit data.
         */
    }
};
