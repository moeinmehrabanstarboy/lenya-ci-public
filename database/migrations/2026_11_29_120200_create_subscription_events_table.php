<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('subscription_id');
            $table->string('event_type', 50);
            $table->unsignedBigInteger('from_plan_id')->nullable();
            $table->unsignedBigInteger('to_plan_id')->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'subscription_id'])
                ->references(['tenant_id', 'id'])
                ->on('subscriptions')
                ->cascadeOnDelete();
            $table->foreign('from_plan_id')
                ->references('id')->on('plans')->restrictOnDelete();
            $table->foreign('to_plan_id')
                ->references('id')->on('plans')->restrictOnDelete();
            $table->foreign('actor_user_id')
                ->references('id')->on('users')->nullOnDelete();

            $table->index(['tenant_id', 'occurred_at']);
            $table->index(['subscription_id', 'event_type']);
        });

        DB::table('subscriptions')->orderBy('id')->chunkById(100, function ($subscriptions): void {
            $tenantIds = $subscriptions->pluck('tenant_id')->unique()->all();
            $creatorIds = DB::table('tenants')
                ->whereIn('id', $tenantIds)
                ->pluck('created_by', 'id');
            $timestamp = now();

            $rows = $subscriptions->map(fn ($subscription) => [
                'tenant_id' => $subscription->tenant_id,
                'subscription_id' => $subscription->id,
                'event_type' => 'provisioned',
                'from_plan_id' => null,
                'to_plan_id' => $subscription->plan_id,
                'actor_user_id' => $creatorIds->get($subscription->tenant_id),
                'metadata' => json_encode(
                    ['source' => 'existing_tenant_backfill'],
                    JSON_THROW_ON_ERROR
                ),
                'occurred_at' => $subscription->starts_at,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ])->all();

            if ($rows !== []) {
                DB::table('subscription_events')->insert($rows);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_events');
    }
};
