<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The original platform missions migration creates this table. This
        // guarded repair also recovers databases where that migration was
        // recorded as complete but the table is missing (schema drift).
        if (Schema::hasTable('subscription_reward_grants')) {
            return;
        }

        Schema::create('subscription_reward_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('plan_id')->constrained('plans')->restrictOnDelete();
            $table->foreignId('source_redemption_id')->unique()->constrained('reward_redemptions')->restrictOnDelete();
            $table->json('entitlement_snapshot');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status', 20)->default('active');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status', 'starts_at', 'ends_at'], 'subscription_reward_grants_active_index');
            $table->index(['user_id', 'status'], 'subscription_reward_grants_user_index');
        });
    }

    public function down(): void
    {
        // This is a repair migration: do not drop live reward grants when
        // rolling back an unrelated deployment migration.
    }
};
