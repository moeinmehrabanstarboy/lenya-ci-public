<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_payable_payments', function (Blueprint $table): void {
            $table->decimal('account_amount', 20, 4)->nullable();
            $table->decimal('account_exchange_rate', 20, 4)->nullable();
        });

        Schema::table('financial_receivable_payments', function (Blueprint $table): void {
            $table->decimal('account_amount', 20, 4)->nullable();
            $table->decimal('account_exchange_rate', 20, 4)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('financial_receivable_payments', function (Blueprint $table): void {
            $table->dropColumn(['account_amount', 'account_exchange_rate']);
        });

        Schema::table('financial_payable_payments', function (Blueprint $table): void {
            $table->dropColumn(['account_amount', 'account_exchange_rate']);
        });
    }
};
