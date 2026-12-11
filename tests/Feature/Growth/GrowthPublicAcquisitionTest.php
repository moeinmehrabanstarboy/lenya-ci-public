<?php

namespace Tests\Feature\Growth;

use App\Models\Growth\GrowthIndustry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class GrowthPublicAcquisitionTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_lead_submission_creates_growth_only_records(): void
    {
        $industry = GrowthIndustry::query()->create([
            'slug' => 'retail',
            'name' => 'Retail',
            'name_fa' => 'خرده‌فروشی',
            'status' => 'active',
        ]);

        $this->post('/growth/leads', [
            'name' => 'مریم رضایی',
            'email' => 'maryam@example.test',
            'company' => 'فروشگاه نمونه',
            'industry_id' => $industry->id,
            'message' => 'درخواست بررسی نسخه فروشگاهی',
        ])->assertRedirect();

        $this->assertDatabaseHas('growth_leads', [
            'email' => 'maryam@example.test',
            'industry_id' => $industry->id,
            'source' => 'landing_page',
            'stage' => 'new',
        ]);
        $this->assertDatabaseHas('growth_lead_activities', ['type' => 'created']);
        $this->assertDatabaseHas('growth_lead_notes', ['body' => 'درخواست بررسی نسخه فروشگاهی']);
        $this->assertDatabaseHas('growth_audit_logs', ['action' => 'lead.created.public']);
    }

    public function test_tracking_events_are_idempotent_and_store_pseudonymous_visitor_keys(): void
    {
        $industry = GrowthIndustry::query()->create([
            'slug' => 'retail',
            'name' => 'Retail',
            'name_fa' => 'خرده‌فروشی',
            'status' => 'active',
        ]);
        $eventUuid = (string) Str::uuid();
        $payload = [
            'event_uuid' => $eventUuid,
            'event_name' => 'page_view',
            'visitor_key' => str_repeat('a', 64),
            'industry_id' => $industry->id,
            'page_path' => '/solutions/retail',
        ];

        $this->postJson('/growth/events', $payload)->assertAccepted()->assertJson(['accepted' => true]);
        $this->postJson('/growth/events', $payload)->assertAccepted();

        $this->assertDatabaseCount('growth_tracking_events', 1);
        $this->assertDatabaseMissing('growth_tracking_events', ['visitor_key' => str_repeat('a', 64)]);
    }
}
