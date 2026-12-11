<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_supplier_credit_notes', function (Blueprint $table): void {
            $table->unsignedBigInteger('financial_account_id')->nullable()->after('journal_entry_id');
            $table->decimal('cash_refund_amount', 20, 4)->default(0)->after('total_amount');
            $table->decimal('cash_refund_base_amount', 20, 4)->default(0)->after('base_total');

            $table->foreign(
                ['tenant_id', 'workspace_id', 'financial_account_id'],
                'fin_supplier_credit_notes_cash_account_fk',
            )->references(['tenant_id', 'workspace_id', 'id'])
                ->on('financial_accounts')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('financial_supplier_credit_notes')
            && DB::table('financial_supplier_credit_notes')
                ->where('cash_refund_amount', '>', 0)
                ->exists()) {
            throw new RuntimeException(
                'Supplier cash refund entries are accounting history and cannot be rolled back destructively.',
            );
        }

        $dropCashAccountForeignKey = static function (Blueprint $table): void {
            if (DB::getDriverName() === 'sqlite') {
                $table->dropForeign(['tenant_id', 'workspace_id', 'financial_account_id']);

                return;
            }

            $table->dropForeign('fin_supplier_credit_notes_cash_account_fk');
        };

        Schema::table('financial_supplier_credit_notes', function (Blueprint $table) use ($dropCashAccountForeignKey): void {
            $dropCashAccountForeignKey($table);
            $table->dropColumn([
                'financial_account_id',
                'cash_refund_amount',
                'cash_refund_base_amount',
            ]);
        });
    }
};
