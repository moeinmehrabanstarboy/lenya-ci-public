<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'financial_payable_payments' => 'payable',
        'financial_receivable_payments' => 'receivable',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $tableName => $prefix) {
            /*
             * reversed_at and reversal_journal_entry_id were introduced by
             * 2026_12_05_240000_add_cheque_settlement_reversals.php. Reuse
             * those original fields and their tenant-scoped journal foreign
             * keys; this migration adds only the document-payment-specific
             * actor, reason and idempotency evidence.
             */
            Schema::table($tableName, function (Blueprint $table) use ($prefix): void {
                $table->unsignedBigInteger('reversed_by')->nullable();
                $table->string('reversal_reason', 255)->nullable();
                $table->string('reversal_idempotency_key', 100)->nullable();
                $table->char('reversal_payload_hash', 64)->nullable();

                $table->foreign('reversed_by', 'fin_'.$prefix.'_payment_reversed_by_fk')
                    ->references('id')->on('users')->restrictOnDelete();
                $table->unique(
                    ['tenant_id', 'workspace_id', 'reversal_idempotency_key'],
                    'fin_'.$prefix.'_payment_reversal_idem_unique',
                );
                $table->index(
                    ['tenant_id', 'workspace_id', 'reversed_at'],
                    'fin_'.$prefix.'_payment_reversal_date_index',
                );
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $tableName => $prefix) {
            if (DB::table($tableName)
                ->whereNotNull('reversed_by')
                ->orWhereNotNull('reversal_reason')
                ->orWhereNotNull('reversal_idempotency_key')
                ->orWhereNotNull('reversal_payload_hash')
                ->exists()) {
                throw new RuntimeException(
                    'Financial document payment reversal audit evidence is immutable; retain/export it before rollback.',
                );
            }
        }

        foreach (self::TABLES as $tableName => $prefix) {
            Schema::table($tableName, function (Blueprint $table) use ($prefix): void {
                $table->dropUnique('fin_'.$prefix.'_payment_reversal_idem_unique');
                $table->dropIndex('fin_'.$prefix.'_payment_reversal_date_index');
                $table->dropForeign('fin_'.$prefix.'_payment_reversed_by_fk');
                $table->dropColumn([
                    'reversed_by',
                    'reversal_reason',
                    'reversal_idempotency_key',
                    'reversal_payload_hash',
                ]);
            });
        }
    }
};
