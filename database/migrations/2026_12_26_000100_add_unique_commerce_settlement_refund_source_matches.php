<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicateCreditNotes = DB::table('financial_commerce_settlement_line_matches')
            ->whereNotNull('credit_note_id')
            ->select('tenant_id', 'workspace_id', 'credit_note_id')
            ->groupBy('tenant_id', 'workspace_id', 'credit_note_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        $duplicateRefundRecords = DB::table('financial_commerce_settlement_line_matches')
            ->whereNotNull('credit_note_refund_id')
            ->select('tenant_id', 'workspace_id', 'credit_note_refund_id')
            ->groupBy('tenant_id', 'workspace_id', 'credit_note_refund_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicateCreditNotes || $duplicateRefundRecords) {
            throw new RuntimeException(
                'Duplicate immutable refund-source settlement matches exist; reconcile the evidence before adding unique source guards.',
            );
        }

        Schema::table('financial_commerce_settlement_line_matches', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'credit_note_id'],
                'fin_com_settle_credit_note_uq',
            );
            $table->unique(
                ['tenant_id', 'workspace_id', 'credit_note_refund_id'],
                'fin_com_settle_refund_record_uq',
            );
        });
    }

    public function down(): void
    {
        Schema::table('financial_commerce_settlement_line_matches', function (Blueprint $table): void {
            $table->dropUnique('fin_com_settle_credit_note_uq');
            $table->dropUnique('fin_com_settle_refund_record_uq');
        });
    }
};
