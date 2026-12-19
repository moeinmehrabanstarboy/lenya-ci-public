<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Publish the approved Iranian toman catalog as IRR minor-unit amounts.
     *
     * Existing active subscriptions and unresolved payments are deliberately
     * left untouched. Their contracted terms must be migrated through a
     * versioned commercial transition, not silently rewritten.
     */
    public function up(): void
    {
        $catalog = [
            'start' => [
                'monthly' => 3_190_000,
                'yearly' => 33_000_000,
                'workspaces' => 1,
                'members' => 3,
                'branches' => 3,
            ],
            'growth_3' => [
                'monthly' => 5_900_000,
                'yearly' => 54_000_000,
                'workspaces' => 3,
                'members' => 10,
                'branches' => 5,
            ],
            'professional' => [
                'monthly' => 7_800_000,
                'yearly' => 78_000_000,
                'workspaces' => 5,
                'members' => 30,
                'branches' => 5,
            ],
        ];

        $now = now();

        foreach ($catalog as $code => $configuration) {
            $plan = DB::table('plans')->where('code', $code)->first();

            if ($plan === null) {
                continue;
            }

            $hasActiveSubscription = DB::table('subscriptions')
                ->where('plan_id', $plan->id)
                ->where('status', 'active')
                ->where('starts_at', '<=', $now)
                ->where(function ($query) use ($now): void {
                    $query->whereNull('ends_at')
                        ->orWhere('ends_at', '>', $now);
                })
                ->exists();

            $hasUnresolvedPayment = DB::table('payments')
                ->where('plan_id', $plan->id)
                ->whereIn('status', ['pending', 'gateway_unknown', 'refund_pending'])
                ->exists();

            if ($hasActiveSubscription || $hasUnresolvedPayment) {
                // Keep the existing contract untouched and stop offering this
                // legacy price to new customers until a versioned plan is ready.
                DB::table('plans')
                    ->where('id', $plan->id)
                    ->update([
                        'is_published' => false,
                        'updated_at' => $now,
                    ]);

                continue;
            }

            DB::table('plans')
                ->where('id', $plan->id)
                ->update([
                    'price_amount' => $configuration['monthly'],
                    'yearly_price_amount' => $configuration['yearly'],
                    'price_currency' => 'IRR',
                    'is_active' => true,
                    'is_published' => true,
                    'updated_at' => $now,
                ]);

            DB::table('plan_entitlements')->updateOrInsert(
                [
                    'plan_id' => $plan->id,
                    'feature_key' => 'business_workspaces',
                ],
                [
                    'value' => json_encode(
                        ['limit' => $configuration['workspaces']],
                        JSON_THROW_ON_ERROR,
                    ),
                    'updated_at' => $now,
                    'created_at' => $now,
                ],
            );

            foreach ([
                'workspace_members' => $configuration['members'],
                'workspace_branches' => $configuration['branches'],
            ] as $quotaKey => $quotaLimit) {
                DB::table('plan_quotas')->updateOrInsert(
                    [
                        'plan_id' => $plan->id,
                        'quota_key' => $quotaKey,
                    ],
                    [
                        'quota_limit' => $quotaLimit,
                        'updated_at' => $now,
                        'created_at' => $now,
                    ],
                );
            }
        }

        // Enterprise is visible as a contact-led offer, never as self-service checkout.
        DB::table('plans')
            ->where('code', 'enterprise')
            ->update([
                'is_active' => true,
                'is_published' => false,
                'updated_at' => $now,
            ]);
    }

    /**
     * Commercial terms are operational data. Rolling this migration back
     * must not unexpectedly remove prices or rewrite customer contracts.
     */
    public function down(): void
    {
        // Intentionally no-op.
    }
};
