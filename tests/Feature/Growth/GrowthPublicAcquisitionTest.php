<?php

namespace Tests\Feature\Growth;

use App\Models\Growth\GrowthCampaign;
use App\Models\Growth\GrowthIndustry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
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

    public function test_public_lead_submission_returns_a_structured_json_success_response(): void
    {
        $industry = GrowthIndustry::query()->create([
            'slug' => 'gaming-json',
            'name' => 'Gaming',
            'name_fa' => 'گیم‌نت',
            'status' => 'active',
        ]);

        $this->postJson('/growth/leads', [
            'name' => 'مریم رضایی',
            'email' => 'gaming-json@example.test',
            'company' => 'مجموعه بازی نمونه',
            'industry_id' => $industry->id,
        ])
            ->assertCreated()
            ->assertJson([
                'success' => true,
                'title' => 'سپاس از اعتمادتان',
                'message' => 'درخواست شما با موفقیت ثبت شد.',
            ])
            ->assertJsonStructure(['success', 'title', 'message', 'detail']);

        $this->assertDatabaseHas('growth_leads', [
            'email' => 'gaming-json@example.test',
            'industry_id' => $industry->id,
            'source' => 'landing_page',
        ]);
    }

    public function test_public_lead_honeypot_returns_a_generic_success_without_creating_a_lead(): void
    {
        $industry = GrowthIndustry::query()->create([
            'slug' => 'gaming-honeypot',
            'name' => 'Gaming',
            'name_fa' => 'گیم‌نت',
            'status' => 'active',
        ]);

        $this->postJson('/growth/leads', [
            'website' => 'https://spam.example.test',
            'name' => 'Bot',
            'email' => 'bot@example.test',
            'industry_id' => $industry->id,
        ])
            ->assertCreated()
            ->assertJson([
                'success' => true,
                'title' => 'سپاس از اعتمادتان',
            ]);

        $this->assertDatabaseMissing('growth_leads', [
            'email' => 'bot@example.test',
        ]);
    }

    public function test_public_lead_submission_resolves_utm_campaign_attribution(): void
    {
        $industry = GrowthIndustry::query()->create([
            'slug' => 'retail',
            'name' => 'Retail',
            'name_fa' => 'خرده‌فروشی',
            'status' => 'active',
        ]);
        $campaign = GrowthCampaign::query()->create([
            'industry_id' => $industry->id,
            'name' => 'کمپین تابستانی',
            'slug' => 'summer-campaign',
            'objective' => 'lead_generation',
            'channel' => 'social',
            'status' => 'active',
            'currency' => 'IRR',
            'utm_campaign' => 'summer-2026',
        ]);

        $this->post('/growth/leads', [
            'name' => 'مریم رضایی',
            'email' => 'campaign@example.test',
            'industry_id' => $industry->id,
            'campaign' => 'summer-campaign',
        ])->assertRedirect();

        $this->assertDatabaseHas('growth_leads', [
            'email' => 'campaign@example.test',
            'campaign_id' => $campaign->id,
        ]);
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
    public function test_growth_tracking_retention_prunes_only_events_older_than_the_configured_window(): void
    {
        config(['growth.tracking.retention_days' => 365]);
        $this->travelTo(now()->startOfSecond());

        $now = now();
        $oldUuid = (string) Str::uuid();
        $boundaryUuid = (string) Str::uuid();
        $recentUuid = (string) Str::uuid();

        DB::table('growth_tracking_events')->insert([
            [
                'event_uuid' => $oldUuid,
                'event_name' => 'page_view',
                'visitor_key' => hash('sha256', 'old-visitor'),
                'occurred_at' => $now->copy()->subDays(366),
                'created_at' => $now->copy()->subDays(366),
                'updated_at' => $now->copy()->subDays(366),
            ],
            [
                'event_uuid' => $boundaryUuid,
                'event_name' => 'page_view',
                'visitor_key' => hash('sha256', 'boundary-visitor'),
                'occurred_at' => $now->copy()->subDays(365),
                'created_at' => $now->copy()->subDays(365),
                'updated_at' => $now->copy()->subDays(365),
            ],
            [
                'event_uuid' => $recentUuid,
                'event_name' => 'cta_click',
                'visitor_key' => hash('sha256', 'recent-visitor'),
                'occurred_at' => $now->copy()->subDays(364),
                'created_at' => $now->copy()->subDays(364),
                'updated_at' => $now->copy()->subDays(364),
            ],
        ]);

        $this->artisan('growth:tracking-prune-events')
            ->expectsOutput('Pruned 1 pseudonymous Growth tracking event(s) older than 365 days.')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('growth_tracking_events', ['event_uuid' => $oldUuid]);
        $this->assertDatabaseHas('growth_tracking_events', ['event_uuid' => $boundaryUuid]);
        $this->assertDatabaseHas('growth_tracking_events', ['event_uuid' => $recentUuid]);

        $this->travelBack();
    }

    public function test_growth_tracking_retention_never_accepts_a_window_shorter_than_thirty_days(): void
    {
        config(['growth.tracking.retention_days' => 365]);
        $this->travelTo(now()->startOfSecond());
        $now = now();
        $oldUuid = (string) Str::uuid();
        $recentUuid = (string) Str::uuid();

        DB::table('growth_tracking_events')->insert([
            [
                'event_uuid' => $oldUuid,
                'event_name' => 'page_view',
                'visitor_key' => hash('sha256', 'min-old-visitor'),
                'occurred_at' => $now->copy()->subDays(31),
                'created_at' => $now->copy()->subDays(31),
                'updated_at' => $now->copy()->subDays(31),
            ],
            [
                'event_uuid' => $recentUuid,
                'event_name' => 'page_view',
                'visitor_key' => hash('sha256', 'min-recent-visitor'),
                'occurred_at' => $now->copy()->subDays(29),
                'created_at' => $now->copy()->subDays(29),
                'updated_at' => $now->copy()->subDays(29),
            ],
        ]);

        $this->artisan('growth:tracking-prune-events', ['--days' => 1])
            ->expectsOutput('Pruned 1 pseudonymous Growth tracking event(s) older than 30 days.')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('growth_tracking_events', ['event_uuid' => $oldUuid]);
        $this->assertDatabaseHas('growth_tracking_events', ['event_uuid' => $recentUuid]);

        $this->travelBack();
    }

    public function test_growth_tracking_retention_dry_run_reports_candidates_without_deleting_events(): void
    {
        config(['growth.tracking.retention_days' => 365]);
        $this->travelTo(now()->startOfSecond());

        $now = now();
        $oldUuid = (string) Str::uuid();
        $boundaryUuid = (string) Str::uuid();

        DB::table('growth_tracking_events')->insert([
            [
                'event_uuid' => $oldUuid,
                'event_name' => 'page_view',
                'visitor_key' => hash('sha256', 'dry-run-old-visitor'),
                'occurred_at' => $now->copy()->subDays(366),
                'created_at' => $now->copy()->subDays(366),
                'updated_at' => $now->copy()->subDays(366),
            ],
            [
                'event_uuid' => $boundaryUuid,
                'event_name' => 'page_view',
                'visitor_key' => hash('sha256', 'dry-run-boundary-visitor'),
                'occurred_at' => $now->copy()->subDays(365),
                'created_at' => $now->copy()->subDays(365),
                'updated_at' => $now->copy()->subDays(365),
            ],
        ]);

        $this->artisan('growth:tracking-prune-events', ['--dry-run' => true])
            ->expectsOutput('Dry run: 1 pseudonymous Growth tracking event(s) older than 365 days would be pruned; no events were deleted.')
            ->assertExitCode(0);

        $this->assertDatabaseCount('growth_tracking_events', 2);
        $this->assertDatabaseHas('growth_tracking_events', ['event_uuid' => $oldUuid]);
        $this->assertDatabaseHas('growth_tracking_events', ['event_uuid' => $boundaryUuid]);
        $this->assertDatabaseHas('platform_retention_status', [
            'job_key' => 'growth_tracking_events',
            'last_run_status' => 'succeeded',
            'last_run_mode' => 'dry_run',
            'last_run_selected_count' => 1,
            'last_run_eligible_count' => 1,
            'last_run_affected_count' => 0,
        ]);

        $this->travelBack();
    }


}
