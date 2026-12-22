<?php

namespace Tests\Feature\Plans;

use App\Models\Plan;
use App\Models\User;
use App\Services\Subscriptions\ChangeSubscriptionPlan;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceProfileCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PlansPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_view_plan_comparison(): void
    {
        $this->get(route('plans.index'))
            ->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_compare_all_active_plans(): void
    {
        $user = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($user);

        $this->actingAs($user)
            ->get(route('plans.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('plans/index')
                ->where('currentPlanCode', 'personal')
                ->where('tenancy.subscription.businessWorkspace.canCreate', false)
                ->has('plans', 5)
                ->where('plans.0.code', 'personal')
                ->where('plans.1.code', 'start')
                ->where('plans.2.code', 'growth_3')
                ->where('plans.3.code', 'professional')
                ->where('plans.4.code', 'enterprise')
                ->where('plans.0.businessWorkspaceMode', 'none')
                ->where('plans.1.businessWorkspaceLimit', 1)
                ->where('plans.2.businessWorkspaceLimit', 3)
                ->where('plans.3.businessWorkspaceLimit', 5)
                ->has('plans.1.workspaceModules', count(WorkspaceProfileCatalog::moduleOptions()))
                ->where('plans.1.workspaceModules.0.key', 'operations')
                ->where('plans.1.workspaceModules.0.label', 'عملیات مشترک')
                ->where('plans.1.taxInclusive', false)
                ->where('plans.0.memberLimit', 3)
                ->where('plans.0.branchLimit', 1)
                ->where('plans.1.monthlyPriceAmount', 3_190_000)
                ->where('plans.1.yearlyPriceAmount', 33_000_000)
                ->where('plans.1.memberLimit', 3)
                ->where('plans.1.branchLimit', 3)
                ->where('plans.2.monthlyPriceAmount', 5_900_000)
                ->where('plans.2.yearlyPriceAmount', 54_000_000)
                ->where('plans.2.memberLimit', 10)
                ->where('plans.2.branchLimit', 5)
                ->where('plans.3.monthlyPriceAmount', 7_800_000)
                ->where('plans.3.yearlyPriceAmount', 78_000_000)
                ->where('plans.3.memberLimit', 30)
                ->where('plans.3.branchLimit', 5)
                ->where('plans.0.storageLimitBytes', 200 * 1024 * 1024)
                ->where('plans.1.storageLimitBytes', 300 * 1024 * 1024)
                ->where('plans.2.storageLimitBytes', 500 * 1024 * 1024)
                ->where('plans.3.storageLimitBytes', 1024 * 1024 * 1024)
                ->where('plans.4.storageLimitBytes', null)
                ->where('plans.4.monthlyPriceAmount', null)
                ->where('plans.4.yearlyPriceAmount', null)
                ->where('plans.4.purchasable', false)
                ->where('plans.4.yearlyPurchasable', false)
                ->where('plans.4.businessWorkspaceLimit', null)
            );
    }

    public function test_plan_page_shows_safe_usage_and_owner_only_subscription_and_payment_history(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $subscription = $tenant->subscription()->firstOrFail();
        $startPlan = Plan::query()->where('code', 'start')->firstOrFail();

        app(ChangeSubscriptionPlan::class)->execute(
            $tenant,
            $startPlan->getKey(),
            $owner,
        );

        $paymentColumns = Schema::getColumnListing('payments');
        $payment = [
            'tenant_id' => $tenant->getKey(),
            'subscription_id' => $subscription->getKey(),
            'plan_id' => $startPlan->getKey(),
            'provider' => 'vandar',
            'provider_checkout_id' => null,
            'provider_payment_id' => null,
            'provider_subscription_id' => null,
            'billing_period_key' => 'fakap-plan-history-2026-12',
            'billing_attempt' => 1,
            'status' => 'paid',
            'amount' => 120000,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'invoice_number' => 'FAKAP-INV-2026-001',
            'provider_invoice_id' => null,
            'provider_invoice_number' => null,
            'hosted_invoice_url' => null,
            'invoice_pdf_url' => null,
            'tax_amount' => 0,
            'tax_snapshot' => null,
            'paid_at' => now(),
            'refunded_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        DB::table('payments')->insert(
            array_intersect_key($payment, array_flip($paymentColumns)),
        );

        $pendingRefund = [
            ...$payment,
            'billing_period_key' => 'fakap-plan-history-refund-pending',
            'status' => 'refund_pending',
            'invoice_number' => 'FAKAP-REFUND-PENDING-001',
            'created_at' => now()->addMinute(),
            'updated_at' => now()->addMinute(),
        ];
        $failedRefund = [
            ...$payment,
            'billing_period_key' => 'fakap-plan-history-refund-failed',
            'status' => 'refund_failed',
            'invoice_number' => 'FAKAP-REFUND-FAILED-001',
            'created_at' => now()->addMinutes(2),
            'updated_at' => now()->addMinutes(2),
        ];
        DB::table('payments')->insert([
            array_intersect_key($pendingRefund, array_flip($paymentColumns)),
            array_intersect_key($failedRefund, array_flip($paymentColumns)),
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('plans.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('plans/index')
                ->where('currentSubscription.isEffective', true)
                ->where('currentSubscription.plan.code', 'start')
                ->where('currentSubscription.businessWorkspaceQuota.limit', 1)
                ->where('currentSubscription.businessWorkspaceQuota.used', 0)
                ->where('currentSubscription.storage.limitBytes', 300 * 1024 * 1024)
                ->where('currentSubscription.storage.usedBytes', 0)
                ->where('canManageSubscription', true)
                ->has('subscriptionHistory', 2)
                ->where('subscriptionHistory.0.eventType', 'plan_changed')
                ->where('subscriptionHistory.0.toPlanName', 'شروع')
                ->has('paymentHistory', 3)
                ->where('paymentHistory.0.invoiceNumber', 'FAKAP-REFUND-FAILED-001')
                ->where('paymentHistory.0.status', 'refund_failed')
                ->where('paymentHistory.0.statusLabel', 'بازپرداخت نیازمند بررسی')
                ->where('paymentHistory.1.invoiceNumber', 'FAKAP-REFUND-PENDING-001')
                ->where('paymentHistory.1.status', 'refund_pending')
                ->where('paymentHistory.1.statusLabel', 'بازپرداخت در انتظار تأیید')
                ->where('paymentHistory.2.invoiceNumber', 'FAKAP-INV-2026-001')
                ->where('paymentHistory.2.statusLabel', 'پرداخت موفق')
                ->where('paymentHistory.2.amount', 120000)
                ->missing('paymentHistory.0.providerPaymentId')
                ->missing('paymentHistory.0.hostedInvoiceUrl')
                ->missing('paymentHistory.0.taxSnapshot')
                ->missing('subscriptionHistory.0.metadata')
            );

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('plans.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('plans/index')
                ->where('canManageSubscription', false)
                ->where('currentSubscription.plan.code', 'start')
                ->has('subscriptionHistory', 0)
                ->has('paymentHistory', 0)
            );
    }

    public function test_corrupted_plan_copy_uses_canonical_presentation_on_plan_page_and_dashboard(): void
    {
        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $businessPlan = Plan::query()
            ->where('code', 'business')
            ->firstOrFail();

        // No tenant is subscribed to this plan yet, so the protected definition
        // can be corrupted here to simulate the historical encoding failure.
        DB::table('plans')
            ->where('id', $businessPlan->getKey())
            ->update([
                'name' => '????????',
                'tagline' => '???????? ????????',
                'description' => '???????? ????????????',
            ]);

        // Make the legacy plan the current plan; unpublished legacy plans are
        // shown only to their existing subscribers, not as new purchase options.
        app(CurrentTenant::class)->set($tenant);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $businessPlan->getKey(),
        ]);

        $this->actingAs($user)
            ->get(route('plans.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('plans.0.code', 'business')
                ->where('plans.0.name', 'کسب‌وکار')
                ->where('plans.0.tagline', 'امور شخصی و یک کسب‌وکار، کنار هم')
                ->where('plans.0.description', 'برای کسانی که علاوه بر امور شخصی، یک کسب‌وکار را هم مدیریت می‌کنند.')
            );

        // The request lifecycle clears tenant context; restore it before the dashboard request.
        app(CurrentTenant::class)->set($tenant);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenancy.subscription.plan.code', 'business')
                ->where('tenancy.subscription.plan.name', 'کسب‌وکار')
                ->where('tenancy.subscription.plan.tagline', 'امور شخصی و یک کسب‌وکار، کنار هم')
            );

        // Presentation fallback is read-only: the protected plan row remains unchanged.
        $this->assertDatabaseHas('plans', [
            'id' => $businessPlan->getKey(),
            'name' => '????????',
            'tagline' => '???????? ????????',
            'description' => '???????? ????????????',
        ]);
    }

    public function test_vandar_yearly_checkout_availability_uses_the_yearly_amount_not_the_monthly_amount(): void
    {
        config([
            'services.vandar.api_key' => 'vandar_test_key',
            'services.vandar.tax_policy_confirmed' => true,
            'services.vandar.checkout_enabled' => true,
            'services.vandar.direct_debit_enabled' => false,
        ]);

        $businessPlan = Plan::query()->where('code', 'start')->firstOrFail();
        $businessPlan->forceFill([
            'price_amount' => 1000,
            'yearly_price_amount' => 999,
            'price_currency' => 'IRR',
            'is_published' => true,
        ])->save();

        $user = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($user);

        $this->actingAs($user)
            ->get(route('plans.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('plans.1.purchasable', true)
                ->where('plans.1.yearlyPriceAmount', 999)
                ->where('plans.1.yearlyPurchasable', false)
                ->where('plans.1.directDebitPurchasable', false)
                ->where('vandarCheckoutEnabled', true)
            );
    }

    public function test_provider_payment_options_stay_hidden_until_checkout_activation_is_approved(): void
    {
        config([
            'services.vandar.api_key' => 'vandar_test_key',
            'services.vandar.tax_policy_confirmed' => true,
            'services.vandar.checkout_enabled' => false,
            'services.stripe.secret' => 'sk_test_fake',
            'services.stripe.checkout_enabled' => false,
            'services.vandar.direct_debit_enabled' => false,
        ]);

        $businessPlan = Plan::query()->where('code', 'start')->firstOrFail();
        $businessPlan->forceFill([
            'stripe_price_id' => 'price_test_month',
            'stripe_yearly_price_id' => 'price_test_year',
            'yearly_price_amount' => 12000000,
            'is_published' => true,
        ])->save();

        $user = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($user);

        $this->actingAs($user)
            ->get(route('plans.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('plans.1.purchasable', false)
                ->where('plans.1.stripeMonthlyPurchasable', false)
                ->where('plans.1.stripeYearlyPurchasable', false)
                ->where('directDebitEnabled', false)
            );
    }
}
