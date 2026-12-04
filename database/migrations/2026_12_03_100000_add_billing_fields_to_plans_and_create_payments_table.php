<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table): void {
            $table->unsignedBigInteger('price_amount')->nullable()->after('sort_order');
            $table->char('price_currency', 3)->default('IRR')->after('price_amount');
            $table->string('billing_interval', 20)->default('month')->after('price_currency');
            $table->string('stripe_price_id')->nullable()->unique()->after('billing_interval');
            $table->boolean('tax_inclusive')->default(false)->after('stripe_price_id');
        });

        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->string('provider', 30);
            $table->string('provider_checkout_id')->nullable()->unique();
            $table->string('provider_payment_id')->nullable()->unique();
            $table->string('provider_subscription_id')->nullable()->index();
            $table->string('status', 30)->default('pending');
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3);
            $table->string('billing_interval', 20);
            $table->string('invoice_number')->nullable()->unique();
            $table->string('provider_invoice_id')->nullable()->unique();
            $table->string('provider_invoice_number')->nullable();
            $table->text('hosted_invoice_url')->nullable();
            $table->text('invoice_pdf_url')->nullable();
            $table->unsignedBigInteger('tax_amount')->default(0);
            $table->json('tax_snapshot')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'created_at']);
        });

        Schema::create('payment_webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 30);
            $table->string('event_id', 255);
            $table->string('event_type', 120);
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_webhook_events');
        Schema::dropIfExists('payments');

        Schema::table('plans', function (Blueprint $table): void {
            $table->dropUnique(['stripe_price_id']);
            $table->dropColumn([
                'price_amount',
                'price_currency',
                'billing_interval',
                'stripe_price_id',
                'tax_inclusive',
            ]);
        });
    }
};
