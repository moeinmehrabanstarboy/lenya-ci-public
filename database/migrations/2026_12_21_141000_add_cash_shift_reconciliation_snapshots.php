<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operations_cash_shifts', function (Blueprint $table): void {
            $table->char('closing_currency', 3)->nullable()->after('closing_amount');
            $table->decimal('expected_closing_amount', 20, 4)->nullable()->after('closing_currency');
            $table->decimal('closing_difference_amount', 20, 4)->nullable()->after('expected_closing_amount');
            $table->string('discrepancy_reason', 500)->nullable()->after('closing_difference_amount');
        });
    }

    public function down(): void
    {
        $hasReconciliationSnapshots = DB::table('operations_cash_shifts')
            ->whereNotNull('closing_currency')
            ->orWhereNotNull('expected_closing_amount')
            ->orWhereNotNull('closing_difference_amount')
            ->orWhereNotNull('discrepancy_reason')
            ->exists();

        if ($hasReconciliationSnapshots) {
            throw new RuntimeException(
                'Cash shift reconciliation snapshots are retained operational audit records; migrate them before rolling back this migration.',
            );
        }

        Schema::table('operations_cash_shifts', function (Blueprint $table): void {
            $table->dropColumn([
                'closing_currency',
                'expected_closing_amount',
                'closing_difference_amount',
                'discrepancy_reason',
            ]);
        });
    }
};
