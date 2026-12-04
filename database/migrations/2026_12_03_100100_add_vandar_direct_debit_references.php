<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->string('payment_provider', 30)->nullable()->after('status');
            $table->string('provider_subscription_id')->nullable()->unique()->after('payment_provider');
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->string('provider_withdrawal_id')->nullable()->unique()->after('provider_subscription_id');
            $table->string('billing_period_key', 120)->nullable()->unique()->after('provider_withdrawal_id');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropUnique(['provider_withdrawal_id']);
            $table->dropUnique(['billing_period_key']);
            $table->dropColumn(['provider_withdrawal_id', 'billing_period_key']);
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropUnique(['provider_subscription_id']);
            $table->dropColumn(['payment_provider', 'provider_subscription_id']);
        });
    }
};
