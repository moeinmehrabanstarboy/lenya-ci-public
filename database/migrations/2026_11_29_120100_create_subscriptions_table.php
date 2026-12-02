<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')
                ->unique()
                ->constrained()
                ->cascadeOnDelete();
            $table->foreignId('plan_id')
                ->constrained()
                ->restrictOnDelete();
            $table->string('status', 30)->default('active');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamp('canceled_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['tenant_id', 'id'],
                'subscriptions_tenant_id_id_unique'
            );
            $table->index(['status', 'ends_at']);
        });

        $planIds = DB::table('plans')->pluck('id', 'code');
        $timestamp = now();

        DB::table('tenants')
            ->select('id')
            ->orderBy('id')
            ->chunkById(100, function ($tenants) use ($planIds, $timestamp): void {
                $tenantIds = $tenants->pluck('id')->all();

                $businessCounts = DB::table('workspaces')
                    ->select('tenant_id')
                    ->selectRaw('COUNT(*) as workspace_count')
                    ->whereIn('tenant_id', $tenantIds)
                    ->where('type', 'business')
                    ->groupBy('tenant_id')
                    ->pluck('workspace_count', 'tenant_id');

                $rows = $tenants->map(function ($tenant) use (
                    $businessCounts,
                    $planIds,
                    $timestamp
                ): array {
                    $count = (int) $businessCounts->get($tenant->id, 0);
                    $planCode = match (true) {
                        $count === 0 => 'personal',
                        $count === 1 => 'business',
                        default => 'growth',
                    };

                    return [
                        'tenant_id' => $tenant->id,
                        'plan_id' => $planIds[$planCode],
                        'status' => 'active',
                        'starts_at' => $timestamp,
                        'ends_at' => null,
                        'cancel_at_period_end' => false,
                        'canceled_at' => null,
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ];
                })->all();

                if ($rows !== []) {
                    DB::table('subscriptions')->insert($rows);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
