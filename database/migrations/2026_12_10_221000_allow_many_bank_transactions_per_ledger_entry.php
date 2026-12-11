<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UNIQUE_INDEX = 'fin_bank_tx_alloc_journal_unique';

    public function up(): void
    {
        // Keep a supporting non-unique key for the composite foreign key.
        // MySQL refuses to drop the unique key while it is the FK's only
        // suitable child-side index.
        Schema::table('financial_bank_transaction_allocations', function (Blueprint $table): void {
            $table->index(
                ['tenant_id', 'workspace_id', 'journal_entry_id'],
                'fin_bank_tx_alloc_journal_index',
            );
        });

        Schema::table('financial_bank_transaction_allocations', function (Blueprint $table): void {
            $table->dropUnique(self::UNIQUE_INDEX);
        });
    }

    public function down(): void
    {
        $hasSplitAllocations = DB::table('financial_bank_transaction_allocations')
            ->select(['tenant_id', 'workspace_id', 'journal_entry_id'])
            ->groupBy('tenant_id', 'workspace_id', 'journal_entry_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasSplitAllocations) {
            throw new RuntimeException(
                'Cannot restore one-bank-transaction-per-ledger-entry uniqueness while split reconciliations exist. Preserve the history and resolve the split allocations before rollback.'
            );
        }

        Schema::table('financial_bank_transaction_allocations', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'journal_entry_id'],
                self::UNIQUE_INDEX,
            );
            $table->dropIndex('fin_bank_tx_alloc_journal_index');
        });
    }
};
