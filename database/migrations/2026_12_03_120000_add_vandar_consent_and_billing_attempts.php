<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->unsignedSmallInteger('billing_attempt')->default(1)->after('billing_period_key');
            $table->unique(['tenant_id', 'id'], 'payments_tenant_id_id_unique');
        });

        Schema::create('vandar_direct_debit_consents', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('payment_id');
            $table->unsignedBigInteger('user_id');
            $table->string('consent_version', 48);
            $table->char('terms_sha256', 64);
            $table->string('bank_code', 12);
            $table->char('mobile_sha256', 64);
            $table->char('ip_sha256', 64)->nullable();
            $table->char('user_agent_sha256', 64)->nullable();
            $table->timestamp('consented_at');
            $table->timestamps();

            $table->unique('payment_id', 'vandar_consent_payment_unique');
            $table->index(['tenant_id', 'consented_at'], 'vandar_consent_tenant_date_index');
            $table->foreign(['tenant_id', 'payment_id'], 'vandar_consent_payment_tenant_fk')
                ->references(['tenant_id', 'id'])->on('payments')->restrictOnDelete();
            $table->foreign('tenant_id', 'vandar_consent_tenant_fk')
                ->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('user_id', 'vandar_consent_user_fk')
                ->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vandar_direct_debit_consents');

        Schema::table('payments', function (Blueprint $table): void {
            $table->dropUnique('payments_tenant_id_id_unique');
            $table->dropColumn('billing_attempt');
        });
    }
};
