<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_cheque_settlement_allocations', function (Blueprint $table): void {
            $table->foreign(
                ['tenant_id', 'workspace_id'],
                'fin_cheque_allocations_workspace_fk',
            )
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->restrictOnDelete();
        });

        Schema::table('financial_bank_cheque_reconciliations', function (Blueprint $table): void {
            $table->foreign(
                ['tenant_id', 'workspace_id'],
                'fin_bank_cheque_recon_workspace_fk',
            )
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->restrictOnDelete();
        });

        Schema::table('financial_bank_cheque_reconciliation_items', function (Blueprint $table): void {
            $table->foreign(
                ['tenant_id', 'workspace_id'],
                'fin_bank_cheque_recon_items_workspace_fk',
            )
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('financial_bank_cheque_reconciliation_items', function (Blueprint $table): void {
            $table->dropForeign('fin_bank_cheque_recon_items_workspace_fk');
        });

        Schema::table('financial_bank_cheque_reconciliations', function (Blueprint $table): void {
            $table->dropForeign('fin_bank_cheque_recon_workspace_fk');
        });

        Schema::table('financial_cheque_settlement_allocations', function (Blueprint $table): void {
            $table->dropForeign('fin_cheque_allocations_workspace_fk');
        });
    }
};
