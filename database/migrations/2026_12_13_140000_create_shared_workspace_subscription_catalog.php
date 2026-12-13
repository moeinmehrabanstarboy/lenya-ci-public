<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table): void {
            // Historical plans remain active for existing subscribers but are
            // not automatically offered to new customers.
            $table->boolean('is_published')->default(false)->after('is_active');
        });

        $timestamp = now();

        $plans = [
            [
                'code' => 'start',
                'name' => 'شروع',
                'tagline' => 'برای راه‌اندازی اولین فضای کسب‌وکار',
                'description' => 'یک فضای کسب‌وکاری از هر خانواده فعالیت، در کنار فضای شخصی رایگان و دائمی.',
                'level' => 4,
                'sort_order' => 1,
                'is_published' => true,
            ],
            [
                'code' => 'growth_3',
                'name' => 'رشد',
                'tagline' => 'برای مدیریت چند فعالیت در یک حساب',
                'description' => 'سه فضای کسب‌وکاری با امکان ترکیب فعالیت‌های تجاری، صنعتی و پیمانکاری.',
                'level' => 5,
                'sort_order' => 2,
                'is_published' => true,
            ],
            [
                'code' => 'professional',
                'name' => 'حرفه‌ای',
                'tagline' => 'برای مجموعه‌های در حال توسعه',
                'description' => 'ده فضای کسب‌وکاری با سهمیه مشترک میان خانواده‌های فعالیت.',
                'level' => 6,
                'sort_order' => 3,
                'is_published' => true,
            ],
            [
                'code' => 'enterprise',
                'name' => 'سازمانی',
                'tagline' => 'ظرفیت متناسب با ساختار مجموعه',
                'description' => 'ظرفیت فضای کسب‌وکاری و شرایط تجاری پس از توافق و پیکربندی مدیریت سیستم تعیین می‌شود.',
                'level' => 7,
                'sort_order' => 4,
                'is_published' => false,
            ],
        ];

        foreach ($plans as $plan) {
            DB::table('plans')->updateOrInsert(
                ['code' => $plan['code']],
                [
                    'name' => $plan['name'],
                    'tagline' => $plan['tagline'],
                    'description' => $plan['description'],
                    'level' => $plan['level'],
                    'is_active' => true,
                    'is_published' => $plan['is_published'],
                    'sort_order' => $plan['sort_order'],
                    // No commercial prices have been approved.
                    'price_amount' => null,
                    'yearly_price_amount' => null,
                    'price_currency' => 'IRR',
                    'billing_interval' => 'month',
                    'stripe_price_id' => null,
                    'stripe_yearly_price_id' => null,
                    'tax_inclusive' => false,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ],
            );
        }

        $planIds = DB::table('plans')
            ->whereIn('code', ['start', 'growth_3', 'professional', 'enterprise'])
            ->pluck('id', 'code');

        $workspaceLimits = [
            'start' => 1,
            'growth_3' => 3,
            'professional' => 10,
        ];

        foreach ($workspaceLimits as $planCode => $limit) {
            DB::table('plan_entitlements')->updateOrInsert(
                [
                    'plan_id' => $planIds[$planCode],
                    'feature_key' => 'business_workspaces',
                ],
                [
                    'value' => json_encode(
                        ['limit' => $limit],
                        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
                    ),
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ],
            );
        }

        // Keep module activation independent from the workspace profile and
        // the workspace capacity quota. The profile declares compatibility;
        // this entitlement controls whether a module is licensed for the plan.
        $baseModules = [
            'operations',
            'store',
            'restaurant',
            'gaming',
            'hospitality',
            'manufacturing',
            'inventory',
            'projects',
            'project_accounting',
            'finance',
            'branches',
            'members',
            'reports',
        ];

        foreach (['start', 'growth_3', 'professional'] as $planCode) {
            DB::table('plan_entitlements')->updateOrInsert(
                [
                    'plan_id' => $planIds[$planCode],
                    'feature_key' => 'workspace_modules',
                ],
                [
                    'value' => json_encode(
                        ['modules' => $baseModules],
                        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
                    ),
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ],
            );
        }

        // Enterprise intentionally stays unpublished and has no workspace or
        // module entitlement until an administrator configures a finite cap
        // and its licensed module set. Member and branch quotas remain unset
        // until commercial policy defines those independent limits.
    }

    public function down(): void
    {
        $protectedCodes = ['start', 'growth_3', 'professional', 'enterprise'];

        $referencedPlans = DB::table('subscriptions')
            ->join('plans', 'plans.id', '=', 'subscriptions.plan_id')
            ->whereIn('plans.code', $protectedCodes)
            ->exists();

        if ($referencedPlans) {
            throw new RuntimeException(
                'Cannot roll back the workspace pricing catalog after subscriptions have referenced its plans.'
            );
        }

        $planIds = DB::table('plans')
            ->whereIn('code', $protectedCodes)
            ->pluck('id');

        DB::table('plan_entitlements')
            ->whereIn('plan_id', $planIds)
            ->delete();

        DB::table('plan_quotas')
            ->whereIn('plan_id', $planIds)
            ->delete();

        DB::table('plans')->whereIn('code', $protectedCodes)->delete();

        Schema::table('plans', function (Blueprint $table): void {
            $table->dropColumn('is_published');
        });
    }
};
