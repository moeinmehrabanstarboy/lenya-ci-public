<?php

namespace Tests\Feature\Plans;

use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlanMarketingCopyMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_marketing_copy_migration_skips_active_plans_and_updates_inactive_plans(): void
    {
        $legacyPersonalTagline = 'شروعی ساده برای نظم مالی';
        $legacyPersonalDescription = 'برای مدیریت امور مالی شخصی، بدون پیچیدگی ابزارهای کسب‌وکار.';
        $legacyStartTagline = 'برای راه‌اندازی اولین فضای کسب‌وکار';
        $legacyStartDescription = 'یک فضای کسب‌وکاری از هر خانواده فعالیت، در کنار فضای شخصی رایگان و دائمی.';

        DB::table('plans')->where('code', 'personal')->update([
            'tagline' => $legacyPersonalTagline,
            'description' => $legacyPersonalDescription,
        ]);
        DB::table('plans')->where('code', 'start')->update([
            'tagline' => $legacyStartTagline,
            'description' => $legacyStartDescription,
        ]);

        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);

        $this->assertDatabaseHas('subscriptions', [
            'tenant_id' => $tenant->getKey(),
            'status' => 'active',
        ]);

        $migration = require database_path('migrations/2026_12_19_000300_refresh_default_plan_marketing_copy.php');
        $migration->up();

        $this->assertDatabaseHas('plans', [
            'code' => 'personal',
            'tagline' => $legacyPersonalTagline,
            'description' => $legacyPersonalDescription,
        ]);
        $this->assertDatabaseHas('plans', [
            'code' => 'start',
            'tagline' => 'یک فضای کاری کامل برای شروع حرفه‌ای',
            'description' => 'یک فضای کسب‌وکاری، تا ۳ عضو و ۳ شعبه؛ همراه با همه نقش‌ها، گزارش‌های پیشرفته، اسناد و تراکنش‌های بدون سقف پلنی و Flame بدون محدودیت پلنی.',
        ]);
    }
}
