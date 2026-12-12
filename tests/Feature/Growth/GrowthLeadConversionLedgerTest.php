<?php

namespace Tests\Feature\Growth;

use App\Models\Growth\GrowthCampaign;
use App\Models\Growth\GrowthConversion;
use App\Models\Growth\GrowthConversionReversal;
use App\Models\Growth\GrowthIndustry;
use App\Models\Growth\GrowthLead;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class GrowthLeadConversionLedgerTest extends TestCase
{
    use RefreshDatabase;

    public function test_paid_conversion_is_admin_only_idempotent_audited_and_marks_lead_won(): void
    {
        [$admin, $lead] = $this->makeLead();
        $lead->forceFill(['next_follow_up_at' => now()->addDay()])->save();

        $key = (string) Str::uuid();
        $payload = [
            'amount_minor' => 125000,
            'currency' => 'IRR',
            'converted_at' => now()->startOfMinute()->toIso8601String(),
            'reference' => 'PAY-1001',
            'idempotency_key' => $key,
        ];
        $url = '/admin/growth/leads/'.$lead->id.'/conversions';

        $this->actingAs($admin)->post($url, $payload)->assertRedirect();
        $this->actingAs($admin)->post($url, $payload)->assertRedirect();

        $conversion = GrowthConversion::query()->sole();
        $this->assertDatabaseCount('growth_conversions', 1);
        $this->assertDatabaseHas('growth_conversions', [
            'lead_id' => $lead->id,
            'campaign_id' => $lead->campaign_id,
            'conversion_type' => 'paid',
            'value_minor' => 125000,
            'currency' => 'IRR',
            'idempotency_key' => $key,
            'recorded_by' => $admin->id,
            'reference' => 'PAY-1001',
        ]);
        $this->assertDatabaseHas('growth_leads', [
            'id' => $lead->id,
            'stage' => 'won',
            'status' => 'won',
            'next_follow_up_at' => null,
        ]);
        $this->assertDatabaseHas('growth_lead_activities', [
            'lead_id' => $lead->id,
            'type' => 'paid_conversion_recorded',
        ]);
        $this->assertDatabaseHas('growth_audit_logs', [
            'action' => 'conversion.paid_recorded',
            'subject_id' => $conversion->id,
        ]);

        $conflict = [...$payload, 'amount_minor' => 999];
        $this->actingAs($admin)->post($url, $conflict)->assertStatus(409);

        $nonAdmin = User::factory()->create();
        $this->actingAs($nonAdmin)
            ->post($url, [...$payload, 'idempotency_key' => (string) Str::uuid()])
            ->assertForbidden();
    }

    public function test_paid_conversion_requires_positive_integer_amount_and_iso_currency_code(): void
    {
        [$admin, $lead] = $this->makeLead();
        $url = '/admin/growth/leads/'.$lead->id.'/conversions';

        $this->actingAs($admin)
            ->postJson($url, [
                'amount_minor' => 0,
                'currency' => 'IRR',
                'converted_at' => now()->toIso8601String(),
                'idempotency_key' => (string) Str::uuid(),
            ])
            ->assertUnprocessable();

        $this->actingAs($admin)
            ->postJson($url, [
                'amount_minor' => 100,
                'currency' => 'IR',
                'converted_at' => now()->toIso8601String(),
                'idempotency_key' => (string) Str::uuid(),
            ])
            ->assertUnprocessable();

        $this->assertDatabaseCount('growth_conversions', 0);
    }

    public function test_paid_conversion_reversal_is_partial_idempotent_scoped_and_audited(): void
    {
        [$admin, $lead] = $this->makeLead();
        $conversion = GrowthConversion::query()->create([
            'lead_id' => $lead->id,
            'campaign_id' => $lead->campaign_id,
            'conversion_type' => 'paid',
            'value_minor' => 125000,
            'currency' => 'EUR',
            'converted_at' => now(),
            'idempotency_key' => (string) Str::uuid(),
            'recorded_by' => $admin->id,
        ]);

        $url = '/admin/growth/leads/'.$lead->id.'/conversions/'.$conversion->id.'/reversals';
        $payload = [
            'amount_minor' => 25000,
            'reason' => 'برگشت بخشی از پرداخت',
            'reference' => 'REF-1001',
            'idempotency_key' => (string) Str::uuid(),
        ];

        $this->actingAs($admin)->post($url, $payload)->assertRedirect();
        $this->actingAs($admin)->post($url, $payload)->assertRedirect();

        $this->assertDatabaseCount('growth_conversion_reversals', 1);
        $this->assertDatabaseHas('growth_conversion_reversals', [
            'growth_conversion_id' => $conversion->id,
            'amount_minor' => 25000,
            'currency' => 'EUR',
            'reason' => 'برگشت بخشی از پرداخت',
            'recorded_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('growth_audit_logs', [
            'action' => 'conversion.paid_reversed',
            'subject_id' => GrowthConversionReversal::query()->sole()->id,
        ]);

        $conflict = [...$payload, 'amount_minor' => 30000];
        $this->actingAs($admin)->post($url, $conflict)->assertStatus(409);

        $excess = [...$payload, 'amount_minor' => 110000, 'idempotency_key' => (string) Str::uuid()];
        $this->actingAs($admin)->post($url, $excess)->assertUnprocessable();

        $otherLead = GrowthLead::query()->create([
            'name' => 'سرنخ دیگر',
            'source' => 'manual',
            'stage' => 'new',
            'status' => 'open',
        ]);
        $this->actingAs($admin)
            ->post('/admin/growth/leads/'.$otherLead->id.'/conversions/'.$conversion->id.'/reversals', [
                ...$payload,
                'idempotency_key' => (string) Str::uuid(),
            ])
            ->assertNotFound();

        $nonAdmin = User::factory()->create();
        $this->actingAs($nonAdmin)->post($url, [...$payload, 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
    }

    public function test_conversion_and_reversal_ledger_rows_are_immutable(): void
    {
        [$admin, $lead] = $this->makeLead();
        $conversion = GrowthConversion::query()->create([
            'lead_id' => $lead->id,
            'campaign_id' => $lead->campaign_id,
            'conversion_type' => 'paid',
            'value_minor' => 75000,
            'currency' => 'IRR',
            'converted_at' => now(),
            'idempotency_key' => (string) Str::uuid(),
            'recorded_by' => $admin->id,
        ]);
        $reversal = GrowthConversionReversal::query()->create([
            'growth_conversion_id' => $conversion->id,
            'amount_minor' => 10000,
            'currency' => 'IRR',
            'reason' => 'اصلاح ثبت مالی',
            'idempotency_key' => (string) Str::uuid(),
            'recorded_by' => $admin->id,
        ]);

        foreach ([
            ['growth_conversions', $conversion->id, ['value_minor' => 1]],
            ['growth_conversion_reversals', $reversal->id, ['amount_minor' => 1]],
        ] as [$table, $id, $changes]) {
            try {
                DB::table($table)->where('id', $id)->update($changes);
                $this->fail('Financial ledger rows must not be mutable.');
            } catch (QueryException) {
                $this->assertDatabaseHas($table, ['id' => $id]);
            }

            try {
                DB::table($table)->where('id', $id)->delete();
                $this->fail('Financial ledger rows must not be deletable.');
            } catch (QueryException) {
                $this->assertDatabaseHas($table, ['id' => $id]);
            }
        }
    }

    private function makeLead(): array
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        $industry = GrowthIndustry::query()->create([
            'slug' => 'paid-ledger-'.$admin->id,
            'name' => 'Paid ledger',
            'name_fa' => 'دفتر پرداخت',
            'status' => 'active',
        ]);
        $campaign = GrowthCampaign::query()->create([
            'industry_id' => $industry->id,
            'name' => 'کمپین پرداخت',
            'slug' => 'paid-ledger-campaign-'.$admin->id,
            'objective' => 'lead_generation',
            'channel' => 'social',
            'status' => 'active',
        ]);
        $lead = GrowthLead::query()->create([
            'industry_id' => $industry->id,
            'campaign_id' => $campaign->id,
            'name' => 'سرنخ پرداخت',
            'source' => 'landing_page',
            'stage' => 'new',
            'status' => 'open',
        ]);

        return [$admin, $lead];
    }
}
