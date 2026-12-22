<?php

namespace Tests\Feature\Growth;

use App\Models\Growth\GrowthCampaign;
use App\Models\Growth\GrowthCampaignSpend;
use App\Models\Growth\GrowthIndustry;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class GrowthCampaignSpendTest extends TestCase
{
    use RefreshDatabase;

    public function test_campaign_spend_is_admin_only_audited_and_idempotent(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        $industry = GrowthIndustry::query()->create([
            'slug' => 'retail',
            'name' => 'Retail',
            'name_fa' => 'خرده‌فروشی',
            'status' => 'active',
        ]);
        $campaign = GrowthCampaign::query()->create([
            'industry_id' => $industry->id,
            'name' => 'کمپین هزینه‌دار',
            'slug' => 'spend-campaign',
            'objective' => 'lead_generation',
            'channel' => 'social',
            'status' => 'active',
            'currency' => 'IRR',
        ]);
        $key = (string) Str::uuid();
        $payload = [
            'amount_minor' => 125000,
            'spent_at' => now()->toDateString(),
            'description' => 'هزینه تبلیغات',
            'reference' => 'INV-1001',
            'idempotency_key' => $key,
        ];

        $this->actingAs($admin)->post('/admin/growth/campaigns/'.$campaign->id.'/spends', $payload)->assertRedirect();
        $this->actingAs($admin)->post('/admin/growth/campaigns/'.$campaign->id.'/spends', $payload)->assertRedirect();

        $conflictingPayload = $payload;
        $conflictingPayload['amount_minor'] = 999;
        $this->actingAs($admin)
            ->post('/admin/growth/campaigns/'.$campaign->id.'/spends', $conflictingPayload)
            ->assertStatus(409);

        $this->assertDatabaseCount('growth_campaign_spends', 1);
        $this->assertDatabaseHas('growth_campaign_spends', [
            'campaign_id' => $campaign->id,
            'amount_minor' => 125000,
            'currency' => 'IRR',
            'idempotency_key' => $key,
            'recorded_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('growth_audit_logs', ['action' => 'campaign.spend_recorded']);
        $this->assertSame(1, GrowthCampaignSpend::query()->count());

        $otherUser = User::factory()->create();
        $this->actingAs($otherUser)
            ->post('/admin/growth/campaigns/'.$campaign->id.'/spends', [...$payload, 'idempotency_key' => (string) Str::uuid()])
            ->assertForbidden();
    }

    public function test_campaign_spend_rechecks_admin_account_after_middleware_authorization(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->getKey()]]);

        $industry = GrowthIndustry::query()->create([
            'slug' => 'identity-race',
            'name' => 'Retail',
            'name_fa' => 'خرده‌فروشی',
            'status' => 'active',
        ]);
        $campaign = GrowthCampaign::query()->create([
            'industry_id' => $industry->id,
            'name' => 'کمپین کنترل دسترسی',
            'slug' => 'campaign-admin-identity-race',
            'objective' => 'lead_generation',
            'channel' => 'social',
            'status' => 'active',
            'currency' => 'IRR',
        ]);
        $disabledDuringMiddleware = false;

        DB::listen(function (QueryExecuted $query) use ($admin, &$disabledDuringMiddleware): void {
            $sql = strtolower($query->sql);

            if (
                ! $disabledDuringMiddleware
                && str_starts_with(ltrim($sql), 'select')
                && str_contains($sql, 'users')
                && str_contains($sql, 'where')
            ) {
                $disabledDuringMiddleware = true;
                DB::table('users')
                    ->where('id', $admin->getKey())
                    ->update(['disabled_at' => now()]);
            }
        });

        $this->actingAs($admin)
            ->post('/admin/growth/campaigns/'.$campaign->id.'/spends', [
                'amount_minor' => 125000,
                'spent_at' => now()->toDateString(),
                'description' => 'هزینه تبلیغات',
                'reference' => 'RACE-1001',
                'idempotency_key' => (string) Str::uuid(),
            ])
            ->assertForbidden();

        $this->assertTrue($disabledDuringMiddleware);
        $this->assertDatabaseCount('growth_campaign_spends', 0);
        $this->assertDatabaseMissing('growth_audit_logs', [
            'action' => 'campaign.spend_recorded',
        ]);
    }

    public function test_campaign_spend_reversal_is_scoped_audited_idempotent_and_immutable(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        $industry = GrowthIndustry::query()->create([
            'slug' => 'retail',
            'name' => 'Retail',
            'name_fa' => 'خرده‌فروشی',
            'status' => 'active',
        ]);
        $campaign = GrowthCampaign::query()->create([
            'industry_id' => $industry->id,
            'name' => 'کمپین اصلاح هزینه',
            'slug' => 'spend-reversal-campaign',
            'objective' => 'lead_generation',
            'channel' => 'social',
            'status' => 'active',
            'currency' => 'IRR',
        ]);
        $otherCampaign = GrowthCampaign::query()->create([
            'industry_id' => $industry->id,
            'name' => 'کمپین دیگر',
            'slug' => 'other-spend-campaign',
            'objective' => 'lead_generation',
            'channel' => 'social',
            'status' => 'active',
            'currency' => 'IRR',
        ]);

        $spend = GrowthCampaignSpend::query()->create([
            'campaign_id' => $campaign->id,
            'amount_minor' => 125000,
            'currency' => 'IRR',
            'spent_at' => now(),
            'description' => 'هزینه تبلیغات',
            'reference' => 'INV-1002',
            'idempotency_key' => (string) Str::uuid(),
            'recorded_by' => $admin->id,
        ]);

        $payload = [
            'amount_minor' => 25000,
            'reason' => 'برگشت بخشی از هزینه تبلیغ',
            'reference' => 'CR-1002',
            'idempotency_key' => (string) Str::uuid(),
        ];

        $url = '/admin/growth/campaigns/'.$campaign->id.'/spends/'.$spend->id.'/reversals';
        $this->actingAs($admin)->post($url, $payload)->assertRedirect();
        $this->actingAs($admin)->post($url, $payload)->assertRedirect();

        $conflict = $payload;
        $conflict['amount_minor'] = 30000;
        $this->actingAs($admin)->post($url, $conflict)->assertStatus(409);

        $excess = [...$payload, 'amount_minor' => 110000, 'idempotency_key' => (string) Str::uuid()];
        $this->actingAs($admin)->post($url, $excess)->assertStatus(422);

        $this->assertDatabaseCount('growth_campaign_spend_reversals', 1);
        $this->assertDatabaseHas('growth_campaign_spend_reversals', [
            'campaign_spend_id' => $spend->id,
            'amount_minor' => 25000,
            'currency' => 'IRR',
            'recorded_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('growth_audit_logs', ['action' => 'campaign.spend_reversed']);

        $this->actingAs($admin)
            ->post('/admin/growth/campaigns/'.$otherCampaign->id.'/spends/'.$spend->id.'/reversals', [...$payload, 'idempotency_key' => (string) Str::uuid()])
            ->assertNotFound();

        try {
            DB::table('growth_campaign_spend_reversals')->where('campaign_spend_id', $spend->id)->update(['amount_minor' => 1]);
            $this->fail('A raw update must not alter an immutable reversal.');
        } catch (QueryException) {
            $this->assertDatabaseHas('growth_campaign_spend_reversals', [
                'campaign_spend_id' => $spend->id,
                'amount_minor' => 25000,
            ]);
        }

        $nonAdmin = User::factory()->create();
        $this->actingAs($nonAdmin)->post($url, [...$payload, 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
    }

    public function test_original_campaign_spend_rows_cannot_be_updated_or_deleted_directly(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        $industry = GrowthIndustry::query()->create([
            'slug' => 'immutable-ledger',
            'name' => 'Retail',
            'name_fa' => 'خرده‌فروشی',
            'status' => 'active',
        ]);
        $campaign = GrowthCampaign::query()->create([
            'industry_id' => $industry->id,
            'name' => 'دفتر هزینه غیرقابل‌تغییر',
            'slug' => 'immutable-spend-ledger',
            'objective' => 'lead_generation',
            'channel' => 'social',
            'status' => 'active',
            'currency' => 'IRR',
        ]);
        $spend = GrowthCampaignSpend::query()->create([
            'campaign_id' => $campaign->id,
            'amount_minor' => 75000,
            'currency' => 'IRR',
            'spent_at' => now(),
            'description' => 'ثبت اولیه هزینه',
            'idempotency_key' => (string) Str::uuid(),
            'recorded_by' => $admin->id,
        ]);

        try {
            DB::table('growth_campaign_spends')
                ->where('id', $spend->id)
                ->update(['amount_minor' => 1]);
            $this->fail('A raw update must not alter an original spend ledger entry.');
        } catch (QueryException) {
            $this->assertDatabaseHas('growth_campaign_spends', [
                'id' => $spend->id,
                'amount_minor' => 75000,
            ]);
        }

        try {
            DB::table('growth_campaign_spends')->where('id', $spend->id)->delete();
            $this->fail('A raw delete must not remove an original spend ledger entry.');
        } catch (QueryException) {
            $this->assertDatabaseHas('growth_campaign_spends', [
                'id' => $spend->id,
                'amount_minor' => 75000,
            ]);
        }

        try {
            $campaign->delete();
            $this->fail('A campaign with immutable spend history must not be deleted.');
        } catch (QueryException) {
            $this->assertDatabaseHas('growth_campaign_spends', [
                'id' => $spend->id,
                'campaign_id' => $campaign->id,
                'amount_minor' => 75000,
            ]);
        }
    }
}
