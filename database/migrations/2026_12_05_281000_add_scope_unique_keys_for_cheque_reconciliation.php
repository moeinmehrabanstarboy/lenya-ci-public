<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_bank_transactions', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'id'],
                'fin_bank_tx_scope_id_unique',
            );
        });

        Schema::table('financial_cheque_settlement_allocations', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'id'],
                'fin_cheque_allocations_scope_id_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::table('financial_cheque_settlement_allocations', function (Blueprint $table): void {
            $table->dropUnique('fin_cheque_allocations_scope_id_unique');
        });

        Schema::table('financial_bank_transactions', function (Blueprint $table): void {
            $table->dropUnique('fin_bank_tx_scope_id_unique');
        });
    }
};
