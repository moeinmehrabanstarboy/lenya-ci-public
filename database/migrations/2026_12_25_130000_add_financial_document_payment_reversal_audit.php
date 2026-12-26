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
                $table->unsignedBigInteger('reversed_by')->nullable();
                $table->string('reversal_reason', 500)->nullable();
                $table->string('reversal_idempotency_key', 100)->nullable();
                $table->char('reversal_payload_hash', 64)->nullable();

                // SQLite's schema grammar cannot remove a named foreign key by name.
                // Keep the production FK on MySQL while allowing the CI rollback/reapply
                // cycle to exercise the added audit columns and indexes on SQLite.
                if (DB::getDriverName() !== 'sqlite') {
                    $table->foreign('reversed_by', 'fin_'.$prefix.'_payment_reversed_by_fk')
                        ->references('id')->on('users')->restrictOnDelete();
                }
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
            $hasAuditEvidence = DB::table($tableName)
                ->where(function ($query): void {
                    $query->whereNotNull('reversed_by')
                        ->orWhereNotNull('reversal_reason')
                        ->orWhereNotNull('reversal_idempotency_key')
                        ->orWhereNotNull('reversal_payload_hash');
                })
                ->exists();

            if ($hasAuditEvidence) {
                throw new RuntimeException(
                    'Financial document payment reversal audit evidence is immutable; retain/export it before rollback.',
                );
            }
        }

        foreach (self::TABLES as $tableName => $prefix) {
            Schema::table($tableName, function (Blueprint $table) use ($prefix): void {
                $table->dropUnique('fin_'.$prefix.'_payment_reversal_idem_unique');
                $table->dropIndex('fin_'.$prefix.'_payment_reversal_date_index');

                if (DB::getDriverName() !== 'sqlite') {
                    $table->dropForeign('fin_'.$prefix.'_payment_reversed_by_fk');
                }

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
