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
            Schema::table($tableName, function (Blueprint $table) use ($prefix): void {
                $table->unsignedBigInteger('reversal_journal_entry_id')->nullable();
                $table->timestamp('reversed_at')->nullable();
                $table->unsignedBigInteger('reversed_by')->nullable();
                $table->string('reversal_reason', 255)->nullable();
                $table->string('reversal_idempotency_key', 100)->nullable();
                $table->char('reversal_payload_hash', 64)->nullable();

                $table->foreign(
                    ['tenant_id', 'workspace_id', 'reversal_journal_entry_id'],
                    'fin_'.$prefix.'_payment_reversal_journal_fk',
                )->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('ledger_entries')->restrictOnDelete();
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
        foreach (array_keys(self::TABLES) as $tableName) {
            if (DB::table($tableName)
                ->whereNotNull('reversal_journal_entry_id')
                ->orWhereNotNull('reversed_at')
                ->orWhereNotNull('reversal_idempotency_key')
                ->exists()) {
                throw new RuntimeException(
                    'Financial document payment reversals are immutable audit evidence; retain/export them before rollback.',
                );
            }
        }

        foreach (self::TABLES as $tableName => $prefix) {
            Schema::table($tableName, function (Blueprint $table) use ($prefix): void {
                $table->dropUnique('fin_'.$prefix.'_payment_reversal_idem_unique');
                $table->dropIndex('fin_'.$prefix.'_payment_reversal_date_index');
                $table->dropForeign('fin_'.$prefix.'_payment_reversal_journal_fk');
                $table->dropForeign('fin_'.$prefix.'_payment_reversed_by_fk');
                $table->dropColumn([
                    'reversal_journal_entry_id',
                    'reversed_at',
                    'reversed_by',
                    'reversal_reason',
                    'reversal_idempotency_key',
                    'reversal_payload_hash',
                ]);
            });
        }
    }
};
