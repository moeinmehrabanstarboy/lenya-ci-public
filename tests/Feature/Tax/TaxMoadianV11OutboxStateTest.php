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
use LogicException;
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

    public function test_uid_only_enqueue_receipt_is_rejected_without_mutating_the_outbox(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $uid = '11111111-1111-4111-8111-111111111111';
        $submissionId = $this->outbox($workspace, $owner, $uid);

        try {
            app(RecordTaxInvoiceSubmissionReceipt::class)->execute($workspace, [
                'uid' => $uid,
                'referenceNumber' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                'errorCode' => null,
                'errorDetail' => null,
            ]);
            $this->fail('A receipt without a durable attempt UUID must never change invoice state.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('attempt-correlated', $exception->getMessage());
        }

        $submission = DB::table('tax_invoice_outbox')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $submissionId)
            ->first();

        $this->assertSame('awaiting_provider', $submission->status);
        $this->assertNull($submission->provider_tracking_id);
        $this->assertSame(0, DB::table('tax_invoice_outbox_events')
            ->where('submission_id', $submissionId)
            ->count());
    }

    public function test_uid_only_inquiry_is_rejected_without_mutating_the_outbox(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $uid = '33333333-3333-4333-8333-333333333333';
        $submissionId = $this->outbox($workspace, $owner, $uid, 'queued');

        try {
            app(RecordTaxInvoiceSubmissionInquiry::class)->execute($workspace, [
                'uid' => $uid,
                'referenceNumber' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
                'status' => 'SUCCESS',
                'taxResult' => 'SUCCESS',
                'confirmationReferenceId' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc',
                'packetType' => 'INQUIRY_RESULT',
                'fiscalId' => 'FM-TEST',
            ]);
            $this->fail('An inquiry without a durable attempt UUID must never change invoice state.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('attempt-correlated', $exception->getMessage());
        }

        $submission = DB::table('tax_invoice_outbox')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $submissionId)
            ->first();

        $this->assertSame('queued', $submission->status);
        $this->assertNull($submission->provider_confirmation_reference_id);
        $this->assertSame(0, DB::table('tax_invoice_outbox_events')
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

        $this->expectException(LogicException::class);

        app(RecordTaxInvoiceSubmissionReceipt::class)->execute($workspace, [
            'uid' => $uid,
            'referenceNumber' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
            'errorCode' => null,
            'errorDetail' => null,
        ]);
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
