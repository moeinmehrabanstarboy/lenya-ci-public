<?php

namespace Tests\Feature\Integrations;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PruneSmsDeliveryReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_sms_delivery_report_dry_run_counts_expired_rows_without_deleting_them(): void
    {
        $now = now();
        DB::table('sms_delivery_reports')->insert([
            [
                'provider_message_id' => 'sms-retention-expired-001',
                'status' => 'delivered',
                'provider_status_code' => 200,
                'received_at' => $now->copy()->subDays(91),
                'applied_at' => $now->copy()->subDays(91),
                'created_at' => $now->copy()->subDays(91),
                'updated_at' => $now->copy()->subDays(91),
            ],
            [
                'provider_message_id' => 'sms-retention-active-001',
                'status' => 'delivered',
                'provider_status_code' => 200,
                'received_at' => $now,
                'applied_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        $this->artisan('sms:prune-delivery-reports --days=90 --dry-run')
            ->expectsOutput('Dry run: 1 SMS delivery report(s) older than 90 days would be removed; no records were changed.')
            ->assertExitCode(0);

        $this->assertDatabaseHas('sms_delivery_reports', [
            'provider_message_id' => 'sms-retention-expired-001',
        ]);
        $this->assertDatabaseHas('sms_delivery_reports', [
            'provider_message_id' => 'sms-retention-active-001',
        ]);

        $this->artisan('sms:prune-delivery-reports --days=90')
            ->expectsOutput('Pruned 1 SMS delivery report(s) older than 90 days.')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('sms_delivery_reports', [
            'provider_message_id' => 'sms-retention-expired-001',
        ]);
        $this->assertDatabaseHas('sms_delivery_reports', [
            'provider_message_id' => 'sms-retention-active-001',
        ]);
    }
}
