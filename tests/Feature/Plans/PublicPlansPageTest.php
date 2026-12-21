<?php

namespace Tests\Feature\Plans;

use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Support\Workspaces\WorkspaceProfileCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicPlansPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_view_public_subscription_prices_and_plan_capacities(): void
    {
        $this->get(route('pricing.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('plans/public')
                ->where('isAuthenticated', false)
                ->has('plans', 5)
                ->where('plans.0.code', 'personal')
                ->where('plans.0.tagline', 'فضای شخصی رایگان، همیشه در دسترس')
                ->where('plans.0.description', 'فضای شخصی به‌صورت پیش‌فرض پس از ثبت‌نام فعال می‌شود؛ ثبت تراکنش و گردش مالی بدون سقف پلنی و همراه با ۳۰ درخواست اولیه Flame برای حساب، بدون بازنشانی دوره‌ای.')
                ->where('plans.1.code', 'start')
                ->where('plans.1.tagline', 'یک فضای کاری کامل برای شروع حرفه‌ای')
                ->where('plans.1.monthlyPriceAmount', 3_190_000)
                ->where('plans.1.yearlyPriceAmount', 33_000_000)
                ->where('plans.1.businessWorkspaceLimit', 1)
                ->where('plans.1.memberLimit', 3)
                ->where('plans.1.branchLimit', 3)
                ->where('plans.0.storageLimitBytes', 200 * 1024 * 1024)
                ->where('plans.1.storageLimitBytes', 300 * 1024 * 1024)
                ->where('plans.2.storageLimitBytes', 500 * 1024 * 1024)
                ->where('plans.3.storageLimitBytes', 1024 * 1024 * 1024)
                ->where('plans.4.storageLimitBytes', null)
                ->where('plans.2.code', 'growth_3')
                ->where('plans.2.monthlyPriceAmount', 5_900_000)
                ->where('plans.2.yearlyPriceAmount', 54_000_000)
                ->where('plans.2.businessWorkspaceLimit', 3)
                ->where('plans.2.memberLimit', 10)
                ->where('plans.2.branchLimit', 5)
                ->where('plans.3.code', 'professional')
                ->where('plans.3.monthlyPriceAmount', 7_800_000)
                ->where('plans.3.yearlyPriceAmount', 78_000_000)
                ->where('plans.3.businessWorkspaceLimit', 5)
                ->where('plans.3.memberLimit', 30)
                ->where('plans.3.branchLimit', 5)
                ->where('plans.4.code', 'enterprise')
                ->where('plans.4.monthlyPriceAmount', null)
                ->where('plans.4.yearlyPriceAmount', null)
                ->has('plans.1.workspaceModules', count(WorkspaceProfileCatalog::moduleOptions()))
                ->has('plans.2.workspaceModules', count(WorkspaceProfileCatalog::moduleOptions()))
                ->has('plans.3.workspaceModules', count(WorkspaceProfileCatalog::moduleOptions()))
            );
    }

    public function test_public_catalog_resolves_legacy_default_copy_for_a_plan_with_active_subscribers(): void
    {
        $legacyTagline = 'شروعی ساده برای نظم مالی';
        $legacyDescription = 'برای مدیریت امور مالی شخصی، بدون پیچیدگی ابزارهای کسب‌وکار.';

        DB::table('plans')
            ->where('code', 'personal')
            ->update([
                'tagline' => $legacyTagline,
                'description' => $legacyDescription,
            ]);

        $owner = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($owner);

        $this->get(route('pricing.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('plans/public')
                ->where('plans.0.tagline', 'فضای شخصی رایگان، همیشه در دسترس')
                ->where('plans.0.description', 'فضای شخصی به‌صورت پیش‌فرض پس از ثبت‌نام فعال می‌شود؛ ثبت تراکنش و گردش مالی بدون سقف پلنی و همراه با ۳۰ درخواست اولیه Flame برای حساب، بدون بازنشانی دوره‌ای.')
            );

        $this->assertDatabaseHas('plans', [
            'code' => 'personal',
            'tagline' => $legacyTagline,
            'description' => $legacyDescription,
        ]);
    }

    public function test_public_plan_page_preserves_valid_admin_customized_marketing_copy(): void
    {
        DB::table('plans')
            ->where('code', 'start')
            ->update([
                'tagline' => 'متن اختصاصی مدیر محصول',
                'description' => 'توضیح سفارشی برای پلن شروع',
            ]);

        $this->get(route('pricing.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('plans/public')
                ->where('plans.1.tagline', 'متن اختصاصی مدیر محصول')
                ->where('plans.1.description', 'توضیح سفارشی برای پلن شروع')
            );
    }
}
