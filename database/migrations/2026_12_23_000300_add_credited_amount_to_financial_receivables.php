<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('financial_receivables', 'credited_amount')) {
            Schema::table('financial_receivables', function (Blueprint $table): void {
                $table->decimal('credited_amount', 20, 4)
                    ->default('0.0000')
                    ->after('received_amount');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('financial_receivables', 'credited_amount')
            && DB::table('financial_receivables')->where('credited_amount', '>', '0')->exists()) {
            throw new RuntimeException(
                'Receivable credit-note balances are immutable accounting state; retain or migrate them before rollback.',
            );
        }

        if (Schema::hasColumn('financial_receivables', 'credited_amount')) {
            Schema::table('financial_receivables', function (Blueprint $table): void {
                $table->dropColumn('credited_amount');
            });
        }
    }
};
