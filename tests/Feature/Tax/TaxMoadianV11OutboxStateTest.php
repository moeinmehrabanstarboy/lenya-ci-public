<?php

namespace Tests\Feature\Tax;

use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tax\RecordTaxInvoiceSubmissionInquiry;
use App\Services\Tax\RecordTaxInvoiceSubmissionReceipt;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class TaxMoadianV11OutboxStateTest extends TestCase
{
    use RefreshDatabase;

    private function business(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Moadian outbox state'],
            ['name' => 'Moadian outbox state organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    private function outbox(Workspace $workspace, User $owner, string $uid, string $status = 'awaiting_provider'): int
    {
        $json = '{"snapshot_schema":"lenya.tax_invoice_snapshot.v1"}';

        return (int) DB::table('tax_invoice_outbox')->insertGetId([
            'tenant_id' => $workspace->tenant_id,
            'workspace_id' => $workspace->getKey(),
            'branch_id' => null,
            'tax_profile_id' => null,
            'source_type' => 'sale_order',
            'source_id' => 1,
            'invoice_uid' => $uid,
            'idempotency_key' => 'moadian-outbox-state-'.substr($uid, 0, 8),
            'payload_ciphertext' => Crypt::encryptString($json),
            'payload_hash' => hash('sha256', $json),
            'status' => $status,
            'provider_key' => 'unconfigured',
            'provider_tracking_id' => null,
            'attempts' => 0,
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_successful_enqueue_receipt_moves_internal_snapshot_to_queued_and_is_idempotent(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $uid = '11111111-1111-4111-8111-111111111111';
        $reference = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        $submissionId = $this->outbox($workspace, $owner, $uid);
        $service = app(RecordTaxInvoiceSubmissionReceipt::class);
        $receipt = [
            'uid' => $uid,
            'referenceNumber' => $reference,
            'errorCode' => null,
            'errorDetail' => null,
        ];

        $service->execute($workspace, $receipt);
        $service->execute($workspace, $receipt);

        $submission = DB::table('tax_invoice_outbox')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $submissionId)
            ->first();

        $this->assertSame('queued', $submission->status);
        $this->assertSame('self-tsp-v1.1', $submission->provider_key);
        $this->assertSame($reference, $submission->provider_tracking_id);
        $this->assertSame(1, (int) $submission->attempts);
        $this->assertNotNull($submission->submitted_at);
        $this->assertSame(1, DB::table('tax_invoice_outbox_events')->where('submission_id', $submissionId)->count());
    }

    public function test_enqueue_failure_is_recorded_without_marking_invoice_as_tax_rejected(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $uid = '22222222-2222-4222-8222-222222222222';
        $submissionId = $this->outbox($workspace, $owner, $uid);

        app(RecordTaxInvoiceSubmissionReceipt::class)->execute($workspace, [
            'uid' => $uid,
            'referenceNumber' => null,
            'errorCode' => '5008',
            'errorDetail' => "invalid.request.uid\nwith detail",
        ]);

        $submission = DB::table('tax_invoice_outbox')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $submissionId)
            ->first();

        $this->assertSame('failed', $submission->status);
        $this->assertSame('5008', $submission->last_error_code);
        $this->assertStringNotContainsString("\n", (string) $submission->last_error_message);
        $this->assertNull($submission->confirmed_at);
    }

    public function test_stale_enqueue_failure_cannot_regress_a_tracked_successful_receipt(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $uid = '77777777-7777-4777-8777-777777777777';
        $reference = 'ffffffff-ffff-4fff-8fff-ffffffffffff';
        $submissionId = $this->outbox($workspace, $owner, $uid, 'queued');

        DB::table('tax_invoice_outbox')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $submissionId)
            ->update([
                'provider_key' => 'self-tsp-v1.1',
                'provider_tracking_id' => $reference,
                'submitted_at' => now(),
            ]);

        try {
            app(RecordTaxInvoiceSubmissionReceipt::class)->execute($workspace, [
                'uid' => $uid,
                'referenceNumber' => null,
                'errorCode' => '5008',
                'errorDetail' => 'late enqueue error',
            ]);
            $this->fail('A stale enqueue error must not regress a successful receipt.');
        } catch (RuntimeException) {
            $this->assertTrue(true);
        }

        $submission = DB::table('tax_invoice_outbox')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $submissionId)
            ->first();

        $this->assertSame('queued', $submission->status);
        $this->assertSame($reference, $submission->provider_tracking_id);
        $this->assertNull($submission->last_error_code);
        $this->assertSame(0, DB::table('tax_invoice_outbox_events')
            ->where('submission_id', $submissionId)
            ->count());
    }

    public function test_only_successful_tax_inquiry_marks_invoice_as_accepted(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $uid = '33333333-3333-4333-8333-333333333333';
        $reference = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
        $submissionId = $this->outbox($workspace, $owner, $uid, 'queued');

        app(RecordTaxInvoiceSubmissionInquiry::class)->execute($workspace, [
            'uid' => $uid,
            'referenceNumber' => $reference,
            'status' => 'SUCCESS',
            'taxResult' => 'SUCCESS',
            'confirmationReferenceId' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc',
            'packetType' => 'RECEIVE_INVOICE_CONFIRM',
            'fiscalId' => 'FM-TEST',
        ]);

        $submission = DB::table('tax_invoice_outbox')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $submissionId)
            ->first();

        $this->assertSame('accepted', $submission->status);
        $this->assertSame($reference, $submission->provider_tracking_id);
        $this->assertSame('cccccccc-cccc-4ccc-8ccc-cccccccccccc', $submission->provider_confirmation_reference_id);
        $this->assertNotNull($submission->confirmed_at);
        $this->assertSame('provider_tax_accepted', DB::table('tax_invoice_outbox_events')
            ->where('submission_id', $submissionId)
            ->value('event_key'));
    }

    public function test_successful_tax_inquiry_requires_a_confirmation_reference_id(): void
    {
        [$owner, , $workspace] = $this->business();
        $uid = '88888888-8888-4888-8888-888888888888';
        $this->outbox($workspace, $owner, $uid, 'queued');

        $this->expectException(InvalidArgumentException::class);

        app(RecordTaxInvoiceSubmissionInquiry::class)->execute($workspace, [
            'uid' => $uid,
            'referenceNumber' => '99999999-9999-4999-8999-999999999999',
            'status' => 'SUCCESS',
            'taxResult' => 'SUCCESS',
            'confirmationReferenceId' => null,
            'packetType' => 'RECEIVE_INVOICE_CONFIRM',
            'fiscalId' => 'FM-TEST',
        ]);
    }

    public function test_conflicting_confirmation_reference_cannot_replace_an_authoritative_success(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $uid = 'abababab-abab-4bab-8bab-abababababab';
        $trackingReference = 'acacacac-acac-4cac-8cac-acacacacacac';
        $confirmationReference = 'adadadad-adad-4dad-8dad-adadadadadad';
        $submissionId = $this->outbox($workspace, $owner, $uid, 'queued');
        $service = app(RecordTaxInvoiceSubmissionInquiry::class);

        $service->execute($workspace, [
            'uid' => $uid,
            'referenceNumber' => $trackingReference,
            'status' => 'SUCCESS',
            'taxResult' => 'SUCCESS',
            'confirmationReferenceId' => $confirmationReference,
            'packetType' => 'RECEIVE_INVOICE_CONFIRM',
            'fiscalId' => 'FM-TEST',
        ]);

        try {
            $service->execute($workspace, [
                'uid' => $uid,
                'referenceNumber' => $trackingReference,
                'status' => 'SUCCESS',
                'taxResult' => 'SUCCESS',
                'confirmationReferenceId' => 'aeaeaeae-aeae-4eae-8eae-aeaeaeaeaeae',
                'packetType' => 'RECEIVE_INVOICE_CONFIRM',
                'fiscalId' => 'FM-TEST',
            ]);
            $this->fail('A conflicting final confirmation reference must not be accepted.');
        } catch (RuntimeException) {
            $this->assertTrue(true);
        }

        $submission = DB::table('tax_invoice_outbox')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $submissionId)
            ->first();

        $this->assertSame('accepted', $submission->status);
        $this->assertSame($confirmationReference, $submission->provider_confirmation_reference_id);
        $this->assertSame(1, DB::table('tax_invoice_outbox_events')
            ->where('submission_id', $submissionId)
            ->count());
    }

    public function test_receipt_from_a_different_provider_cannot_change_the_outbox_record(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $uid = 'babababa-baba-4aba-8aba-babababababa';
        $submissionId = $this->outbox($workspace, $owner, $uid);

        DB::table('tax_invoice_outbox')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $submissionId)
            ->update(['provider_key' => 'another-provider']);

        $this->expectException(RuntimeException::class);

        app(RecordTaxInvoiceSubmissionReceipt::class)->execute($workspace, [
            'uid' => $uid,
            'referenceNumber' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
            'errorCode' => null,
            'errorDetail' => null,
        ]);
    }

    public function test_inquiry_from_a_different_provider_cannot_change_the_outbox_record(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $uid = 'bcbcbcbc-bcbc-4cbc-8cbc-bcbcbcbcbcbc';
        $submissionId = $this->outbox($workspace, $owner, $uid, 'queued');

        DB::table('tax_invoice_outbox')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $submissionId)
            ->update(['provider_key' => 'another-provider']);

        $this->expectException(RuntimeException::class);

        app(RecordTaxInvoiceSubmissionInquiry::class)->execute($workspace, [
            'uid' => $uid,
            'referenceNumber' => null,
            'status' => 'FAILED',
            'taxResult' => 'provider.rejected',
            'confirmationReferenceId' => null,
            'packetType' => 'ERROR',
            'fiscalId' => null,
        ]);
    }

    public function test_failed_tax_inquiry_marks_provider_rejection_and_preserves_a_machine_error_code(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $uid = '44444444-4444-4444-8444-444444444444';
        $submissionId = $this->outbox($workspace, $owner, $uid, 'queued');

        app(RecordTaxInvoiceSubmissionInquiry::class)->execute($workspace, [
            'uid' => $uid,
            'referenceNumber' => null,
            'status' => 'FAILED',
            'taxResult' => 'memory-id.is.null',
            'confirmationReferenceId' => null,
            'packetType' => 'ERROR',
            'fiscalId' => null,
        ]);

        $submission = DB::table('tax_invoice_outbox')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $submissionId)
            ->first();

        $this->assertSame('rejected_by_provider', $submission->status);
        $this->assertSame('memory-id.is.null', $submission->last_error_code);
        $this->assertNull($submission->confirmed_at);
    }

    public function test_stale_pending_inquiry_cannot_overwrite_a_terminal_acceptance(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $uid = '55555555-5555-4555-8555-555555555555';
        $reference = 'dddddddd-dddd-4ddd-8ddd-dddddddddddd';
        $submissionId = $this->outbox($workspace, $owner, $uid, 'accepted');

        DB::table('tax_invoice_outbox')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $submissionId)
            ->update([
                'provider_key' => 'self-tsp-v1.1',
                'provider_tracking_id' => $reference,
                'confirmed_at' => now(),
            ]);

        try {
            app(RecordTaxInvoiceSubmissionInquiry::class)->execute($workspace, [
                'uid' => $uid,
                'referenceNumber' => $reference,
                'status' => 'PENDING',
                'taxResult' => null,
                'confirmationReferenceId' => null,
                'packetType' => null,
                'fiscalId' => null,
            ]);
            $this->fail('A stale pending result must not overwrite final acceptance.');
        } catch (RuntimeException) {
            $this->assertTrue(true);
        }

        $this->assertSame('accepted', DB::table('tax_invoice_outbox')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $submissionId)
            ->value('status'));
        $this->assertSame(0, DB::table('tax_invoice_outbox_events')->where('submission_id', $submissionId)->count());
    }

    public function test_receipt_for_a_different_workspace_cannot_touch_the_current_tenant_outbox(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $otherOwner = User::factory()->create();
        $otherTenant = app(ProvisionPersonalTenant::class)->execute($otherOwner);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $otherTenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);
        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $otherOwner,
            ['name' => 'Other tenant outbox'],
            ['name' => 'Other tenant outbox organization', 'business_type' => 'retail'],
        );

        $this->expectException(RuntimeException::class);

        app(RecordTaxInvoiceSubmissionReceipt::class)->execute($otherWorkspace, [
            'uid' => '66666666-6666-4666-8666-666666666666',
            'referenceNumber' => 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee',
            'errorCode' => null,
            'errorDetail' => null,
        ]);
    }
}
