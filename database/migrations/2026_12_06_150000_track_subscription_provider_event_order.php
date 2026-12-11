<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->timestamp('provider_event_created_at')->nullable();
            $table->string('provider_event_id', 255)->nullable();

            $table->index(
                ['payment_provider', 'provider_subscription_id', 'provider_event_created_at'],
                'subscriptions_provider_event_order_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropIndex('subscriptions_provider_event_order_index');
            $table->dropColumn(['provider_event_created_at', 'provider_event_id']);
        });
    }
};
