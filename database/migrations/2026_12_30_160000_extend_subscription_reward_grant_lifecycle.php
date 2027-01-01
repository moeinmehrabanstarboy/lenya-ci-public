<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('subscription_reward_grants')) {
            return;
        }

        $addEffectiveStarts = ! Schema::hasColumn('subscription_reward_grants', 'effective_starts_at');
        $addEffectiveEnds = ! Schema::hasColumn('subscription_reward_grants', 'effective_ends_at');
        $addActivatedAt = ! Schema::hasColumn('subscription_reward_grants', 'activated_at');
        $addDurationSnapshot = ! Schema::hasColumn('subscription_reward_grants', 'duration_days_snapshot');

        if ($addEffectiveStarts || $addEffectiveEnds || $addActivatedAt || $addDurationSnapshot) {
            Schema::table('subscription_reward_grants', function (Blueprint $table) use (
                $addEffectiveStarts,
                $addEffectiveEnds,
                $addActivatedAt,
                $addDurationSnapshot,
            ): void {
                if ($addEffectiveStarts) {
                    $table->timestamp('effective_starts_at')->nullable();
                }
                if ($addEffectiveEnds) {
                    $table->timestamp('effective_ends_at')->nullable();
                }
                if ($addActivatedAt) {
                    $table->timestamp('activated_at')->nullable();
                }
                if ($addDurationSnapshot) {
                    $table->unsignedSmallInteger('duration_days_snapshot')->nullable();
                }
            });
        }

        DB::table('subscription_reward_grants')
            ->whereNull('effective_starts_at')
            ->update(['effective_starts_at' => DB::raw('starts_at')]);
        DB::table('subscription_reward_grants')
            ->whereNull('effective_ends_at')
            ->update(['effective_ends_at' => DB::raw('ends_at')]);
        DB::table('subscription_reward_grants')
            ->where('status', 'active')
            ->whereNull('activated_at')
            ->update(['activated_at' => DB::raw('starts_at')]);

        DB::table('subscription_reward_grants')
            ->whereNull('duration_days_snapshot')
            ->orderBy('id')
            ->chunkById(200, function ($grants): void {
                foreach ($grants as $grant) {
                    $redemption = DB::table('reward_redemptions')
                        ->where('id', $grant->source_redemption_id)
                        ->first();
                    $duration = $redemption
                        ? DB::table('platform_rewards')
                            ->where('id', $redemption->platform_reward_id)
                            ->value('duration_days')
                        : null;

                    DB::table('subscription_reward_grants')
                        ->where('id', $grant->id)
                        ->update(['duration_days_snapshot' => max(1, min(3650, (int) ($duration ?: 30)))]);
                }
            });

        if (! Schema::hasIndex('subscription_reward_grants', 'subscription_reward_grants_effective_index')) {
            Schema::table('subscription_reward_grants', function (Blueprint $table): void {
                $table->index(
                    ['tenant_id', 'status', 'effective_starts_at', 'effective_ends_at'],
                    'subscription_reward_grants_effective_index',
                );
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('subscription_reward_grants')) {
            return;
        }

        if (DB::table('subscription_reward_grants')->whereIn('status', ['scheduled', 'voucher'])->exists()) {
            throw new RuntimeException(
                'Cannot roll back reward lifecycle snapshots while scheduled grants or vouchers exist; preserve those user rewards first.'
            );
        }

        if (Schema::hasIndex('subscription_reward_grants', 'subscription_reward_grants_effective_index')) {
            Schema::table('subscription_reward_grants', function (Blueprint $table): void {
                $table->dropIndex('subscription_reward_grants_effective_index');
            });
        }

        $dropColumns = array_values(array_filter(
            ['effective_starts_at', 'effective_ends_at', 'activated_at', 'duration_days_snapshot'],
            fn (string $column): bool => Schema::hasColumn('subscription_reward_grants', $column),
        ));

        if ($dropColumns !== []) {
            Schema::table('subscription_reward_grants', function (Blueprint $table) use ($dropColumns): void {
                $table->dropColumn($dropColumns);
            });
        }
    }
};
