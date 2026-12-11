<?php

namespace Tests\Feature\Growth;

use App\Models\Growth\GrowthCampaign;
use App\Models\Growth\GrowthCampaignSpend;
use App\Models\Growth\GrowthIndustry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
