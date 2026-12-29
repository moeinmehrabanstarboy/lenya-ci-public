<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operations_purchase_payments', function (Blueprint $table): void {
            $table->timestamp('reversed_at')->nullable();
            $table->unsignedBigInteger('reversal_journal_entry_id')->nullable();
            $table->unsignedBigInteger('reversed_by')->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->string('reversal_idempotency_key', 100)->nullable();
            $table->char('reversal_payload_hash', 64)->nullable();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'reversal_journal_entry_id'],
                'ops_purchase_payment_reversal_ledger_fk',
            )->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign('reversed_by', 'ops_purchase_payment_reversed_by_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(
                ['tenant_id', 'workspace_id', 'reversal_idempotency_key'],
                'ops_purchase_payment_reversal_idem_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'reversed_at'],
                'ops_purchase_payment_reversal_date_index',
            );
        });
    }

    public function down(): void
    {
        if (DB::table('operations_purchase_payments')
            ->whereNotNull('reversed_at')
            ->orWhereNotNull('reversal_journal_entry_id')
            ->orWhereNotNull('reversed_by')
            ->orWhereNotNull('reversal_reason')
            ->orWhereNotNull('reversal_idempotency_key')
            ->orWhereNotNull('reversal_payload_hash')
            ->exists()) {
            throw new RuntimeException(
                'Business purchase payment reversal evidence is immutable accounting state; retain or export it before rollback.',
            );
        }

        $driver = DB::connection()->getDriverName();

        Schema::table('operations_purchase_payments', function (Blueprint $table) use ($driver): void {
            $table->dropUnique('ops_purchase_payment_reversal_idem_unique');
            $table->dropIndex('ops_purchase_payment_reversal_date_index');

            if ($driver === 'sqlite') {
                // SQLite rebuilds the table when dropping by constrained columns;
                // its grammar cannot resolve a custom foreign-key name by itself.
                $table->dropForeign(['reversed_by']);
                $table->dropForeign(['tenant_id', 'workspace_id', 'reversal_journal_entry_id']);
            } else {
                // Preserve the explicitly named constraints on MySQL.
                $table->dropForeign('ops_purchase_payment_reversed_by_fk');
                $table->dropForeign('ops_purchase_payment_reversal_ledger_fk');
            }

            $table->dropColumn([
                'reversed_at',
                'reversal_journal_entry_id',
                'reversed_by',
                'reversal_reason',
                'reversal_idempotency_key',
                'reversal_payload_hash',
            ]);
        });
    }
};
