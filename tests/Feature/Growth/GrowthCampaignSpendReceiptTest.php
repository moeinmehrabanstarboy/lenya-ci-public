<?php

namespace Tests\Feature\Growth;

use App\Models\Growth\GrowthCampaign;
use App\Models\Growth\GrowthCampaignSpend;
use App\Models\Growth\GrowthCampaignSpendReceipt;
use App\Models\Growth\GrowthIndustry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class GrowthCampaignSpendReceiptTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_receipts_are_validated_audited_and_downloaded_only_through_the_nested_spend(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        Storage::fake('local');

        $admin = User::factory()->create();
        $otherUser = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        $industry = GrowthIndustry::query()->create([
            'slug' => 'receipt-retail',
            'name' => 'Retail',
            'name_fa' => 'خرده‌فروشی',
            'status' => 'active',
        ]);
        $campaign = GrowthCampaign::query()->create([
            'industry_id' => $industry->id,
            'name' => 'کمپین دارای رسید',
            'slug' => 'campaign-with-receipt',
            'objective' => 'lead_generation',
            'channel' => 'social',
            'status' => 'active',
            'currency' => 'IRR',
        ]);
        $otherCampaign = GrowthCampaign::query()->create([
            'industry_id' => $industry->id,
            'name' => 'کمپین دوم',
            'slug' => 'second-receipt-campaign',
            'objective' => 'lead_generation',
            'channel' => 'social',
            'status' => 'active',
            'currency' => 'IRR',
        ]);
        $spend = GrowthCampaignSpend::query()->create([
            'campaign_id' => $campaign->id,
            'amount_minor' => 94000,
            'currency' => 'IRR',
            'spent_at' => now(),
            'description' => 'خرید تبلیغ',
            'idempotency_key' => (string) Str::uuid(),
            'recorded_by' => $admin->id,
        ]);
        $otherSpend = GrowthCampaignSpend::query()->create([
            'campaign_id' => $otherCampaign->id,
            'amount_minor' => 12000,
            'currency' => 'IRR',
            'spent_at' => now(),
            'idempotency_key' => (string) Str::uuid(),
            'recorded_by' => $admin->id,
        ]);

        $pdfContents = "%PDF-1.4\n% Lenya Growth receipt fixture\n";
        $file = UploadedFile::fake()->createWithContent('invoice.pdf', $pdfContents);
        $url = '/admin/growth/campaigns/'.$campaign->id.'/spends/'.$spend->id.'/receipts';

        $this->actingAs($admin)
            ->post($url, [
                'receipt' => $file,
                'description' => 'رسید پرداخت تبلیغات',
            ])
            ->assertRedirect();

        $receipt = GrowthCampaignSpendReceipt::query()->firstOrFail();

        $this->assertSame($spend->id, $receipt->campaign_spend_id);
        $this->assertSame($admin->id, $receipt->uploaded_by);
        $this->assertSame('application/pdf', $receipt->mime_type);
        $this->assertSame(hash('sha256', $pdfContents), $receipt->sha256);
        $this->assertStringStartsWith('growth/receipts/'.$campaign->id.'/'.$spend->id.'/', $receipt->stored_path);
        Storage::disk('local')->assertExists($receipt->stored_path);
        $this->assertDatabaseHas('growth_audit_logs', [
            'action' => 'campaign.spend_receipt_uploaded',
            'subject_id' => $receipt->id,
        ]);

        $downloadUrl = $url.'/'.$receipt->id.'/download';
        $this->actingAs($admin)
            ->get($downloadUrl)
            ->assertOk()
            ->assertDownload('invoice.pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->actingAs($admin)
            ->get('/admin/growth/campaigns/'.$otherCampaign->id.'/spends/'.$spend->id.'/receipts/'.$receipt->id.'/download')
            ->assertNotFound();

        $this->actingAs($admin)
            ->post('/admin/growth/campaigns/'.$otherCampaign->id.'/spends/'.$spend->id.'/receipts', [
                'receipt' => UploadedFile::fake()->createWithContent('second.pdf', $pdfContents),
            ])
            ->assertNotFound();

        $this->actingAs($admin)
            ->post('/admin/growth/campaigns/'.$campaign->id.'/spends/'.$otherSpend->id.'/receipts', [
                'receipt' => UploadedFile::fake()->createWithContent('wrong-spend.pdf', $pdfContents),
            ])
            ->assertNotFound();

        $this->actingAs($admin)
            ->post($url, ['receipt' => UploadedFile::fake()->create('malware.txt', 10, 'text/plain')])
            ->assertSessionHasErrors('receipt');

        $this->actingAs($otherUser)
            ->get($downloadUrl)
            ->assertForbidden();

        $this->actingAs($otherUser)
            ->post($url, ['receipt' => UploadedFile::fake()->createWithContent('unauthorized.pdf', $pdfContents)])
            ->assertForbidden();

        $this->assertDatabaseCount('growth_campaign_spend_receipts', 1);
    }
}
