<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_payable_payments', function (Blueprint $table): void {
            $table->decimal('exchange_rate', 20, 4)->default(1);
            $table->char('account_currency', 3)->nullable();
        });

        Schema::table('financial_receivable_payments', function (Blueprint $table): void {
            $table->decimal('exchange_rate', 20, 4)->default(1);
            $table->char('account_currency', 3)->nullable();
        });

        Schema::table('financial_balance_items', function (Blueprint $table): void {
            $table->string('idempotency_key', 100)->nullable();
            $table->char('payload_hash', 64)->nullable();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'fin_balance_item_idem_unique');
        });
    }

    public function down(): void
    {
        Schema::table('financial_balance_items', function (Blueprint $table): void {
            $table->dropUnique('fin_balance_item_idem_unique');
            $table->dropColumn(['idempotency_key', 'payload_hash']);
        });

        Schema::table('financial_receivable_payments', function (Blueprint $table): void {
            $table->dropColumn(['exchange_rate', 'account_currency']);
        });

        Schema::table('financial_payable_payments', function (Blueprint $table): void {
            $table->dropColumn(['exchange_rate', 'account_currency']);
        });
    }
};
