<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ledger_entries', function (Blueprint $table): void {
            $table->char('base_currency', 3)->nullable()->after('currency');
            $table->decimal('exchange_rate', 20, 4)->nullable()->after('base_currency');
            $table->decimal('base_amount', 20, 4)->nullable()->after('exchange_rate');
        });
    }

    public function down(): void
    {
        $hasLedgerFxSnapshots = DB::table('ledger_entries')
            ->whereNotNull('base_currency')
            ->orWhereNotNull('exchange_rate')
            ->orWhereNotNull('base_amount')
            ->exists();

        if ($hasLedgerFxSnapshots) {
            throw new RuntimeException(
                'Persisted ledger FX snapshots are accounting records; export or migrate them before rolling back this migration.',
            );
        }

        Schema::table('ledger_entries', function (Blueprint $table): void {
            $table->dropColumn(['base_currency', 'exchange_rate', 'base_amount']);
        });
    }
};
