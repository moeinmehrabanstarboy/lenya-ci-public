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

        // The composite refund foreign key needs a supporting index while the
        // unique guard is rolled back. Remove that temporary index after the
        // unique index has been recreated on a later migrate:up.
        if (Schema::hasIndex('financial_commerce_settlement_line_matches', 'fin_com_settle_refund_fk_idx')) {
            Schema::table('financial_commerce_settlement_line_matches', function (Blueprint $table): void {
                $table->dropIndex('fin_com_settle_refund_fk_idx');
            });
        }
    }

    public function down(): void
    {
        // MySQL cannot drop the unique index while it is the only index
        // supporting the composite refund foreign key. Keep a non-unique
        // support index in place before removing the uniqueness guard.
        if (! Schema::hasIndex('financial_commerce_settlement_line_matches', 'fin_com_settle_refund_fk_idx')) {
            Schema::table('financial_commerce_settlement_line_matches', function (Blueprint $table): void {
                $table->index(
                    ['tenant_id', 'workspace_id', 'credit_note_refund_id'],
                    'fin_com_settle_refund_fk_idx',
                );
            });
        }

        Schema::table('financial_commerce_settlement_line_matches', function (Blueprint $table): void {
            $table->dropUnique('fin_com_settle_credit_note_uq');
            $table->dropUnique('fin_com_settle_refund_record_uq');
        });
    }
};
