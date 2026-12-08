<?php

namespace Tests\Feature\Tax;

use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tax\ApproveTaxInvoiceProviderSchema;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Regression coverage for the operator-reviewed V7.9 gate and global invoice tax ID reservation.
 */
class TaxInvoiceProviderSchemaApprovalTest extends TestCase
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
            ['name' => 'Provider schema approval'],
            ['name' => 'Provider schema approval organization', 'business_type' => 'retail'],
        );

        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    private function profile(User $owner, Workspace $workspace): int
    {
        return (int) DB::table('tax_invoice_profiles')->insertGetId([
            'tenant_id' => $workspace->tenant_id,
            'workspace_id' => $workspace->getKey(),
            'branch_id' => null,
            'scope_key' => 'workspace',
            'seller_legal_name' => 'فروشگاه آزمایشی',
            'taxpayer_identifier' => Crypt::encryptString('1234567890'),
            'terminal_id' => Crypt::encryptString('TERMINAL-SCHEMA-TEST'),
            'economic_code' => null,
            'environment' => 'sandbox',
            'provider_key' => 'unconfigured',
            'status' => 'ready_for_sandbox',
            'created_by' => $owner->getKey(),
            'updated_by' => $owner->getKey(),
            'reviewed_at' => now(),
            'reviewed_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function submission(User $owner, Workspace $workspace, int $profileId): int
    {
        $snapshot = [
            'snapshot_schema' => 'lenya.tax_invoice_snapshot.v1',
            'official_provider_schema' => false,
            'provider_key' => 'unconfigured',
            'environment' => 'sandbox',
            'seller' => [
                'taxpayer_identifier' => '1234567890',
            ],
            'provenance' => [
                'operator_schema_review_attested' => false,
                'external_submission_performed' => false,
            ],
        ];
        $json = json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return (int) DB::table('tax_invoice_outbox')->insertGetId([
            'tenant_id' => $workspace->tenant_id,
            'workspace_id' => $workspace->getKey(),
            'branch_id' => null,
            'tax_profile_id' => $profileId,
            'source_type' => 'sale_order',
            'source_id' => random_int(1, 1000000),
            'invoice_uid' => (string) str()->uuid(),
            'idempotency_key' => 'schema-approval-'.str()->uuid(),
            'payload_ciphertext' => Crypt::encryptString($json),
            'payload_hash' => hash('sha256', $json),
            'status' => 'awaiting_provider',
            'provider_key' => 'unconfigured',
            'attempts' => 0,
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function invoice(string $taxId = 'A111220E1B9155CB1F18C7'): array
    {
        return [
            'header' => [
                'taxid' => $taxId,
                'indatim' => '1796668200000',
                'ins' => '1',
                'tins' => '1234567890',
            ],
            'body' => [[
                'sstid' => '1234567890123',
                'am' => '1',
                'fee' => '100.00',
                'vra' => '0',
            ]],
        ];
    }

    public function test_owner_can_approve_a_normalized_v79_invoice_and_reserve_its_tax_id(): void
    {
        [$owner, , $workspace] = $this->business();
        $profileId = $this->profile($owner, $workspace);
        $submissionId = $this->submission($owner, $workspace, $profileId);

        app(ApproveTaxInvoiceProviderSchema::class)->execute(
            $workspace,
            $owner,
            $submissionId,
            $this->invoice(),
            true,
        );

        $outbox = DB::table('tax_invoice_outbox')->where('id', $submissionId)->first();
        $snapshotJson = Crypt::decryptString((string) $outbox->payload_ciphertext);
        $snapshot = json_decode($snapshotJson, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('A111220E1B9155CB1F18C7', $outbox->provider_tax_id);
        $this->assertNotNull($outbox->provider_schema_verified_at);
        $this->assertSame(hash('sha256', $snapshotJson), $outbox->payload_hash);
        $this->assertSame('RC_IITP.IS_V7.9', $snapshot['invoice_schema_version']);
        $this->assertSame('1234567890', $snapshot['provider_invoice']['header']['tins']);
        $this->assertSame('A111220E1B9155CB1F18C7', $snapshot['provider_invoice']['header']['taxid']);
        $this->assertTrue($snapshot['provenance']['operator_schema_review_attested']);
        $this->assertTrue($snapshot['provenance']['operator_schema_review_attested']);
        $this->assertSame((int) $owner->getKey(), $snapshot['provenance']['schema_reviewed_by']);
        $this->assertSame(1, DB::table('tax_invoice_outbox_events')
            ->where('submission_id', $submissionId)
            ->where('event_key', 'provider_schema_approved')
            ->count());
        $this->assertSame(1, DB::table('audit_events')
            ->where('subject_type', 'tax_invoice_outbox')
            ->where('subject_id', $submissionId)
            ->where('event_key', 'tax_invoice.outbox.provider_schema_approved')
            ->count());
    }

    public function test_schema_approval_rejects_a_seller_tin_that_does_not_match_the_profile(): void
    {
        [$owner, , $workspace] = $this->business();
        $profileId = $this->profile($owner, $workspace);
        $submissionId = $this->submission($owner, $workspace, $profileId);
        $invoice = $this->invoice();
        $invoice['header']['tins'] = '9999999999';

        $this->expectException(ValidationException::class);

        app(ApproveTaxInvoiceProviderSchema::class)->execute(
            $workspace,
            $owner,
            $submissionId,
            $invoice,
            true,
        );
    }

    public function test_schema_approval_rejects_a_tax_id_already_reserved_by_another_invoice(): void
    {
        [$owner, , $workspace] = $this->business();
        $profileId = $this->profile($owner, $workspace);
        $firstId = $this->submission($owner, $workspace, $profileId);
        $secondId = $this->submission($owner, $workspace, $profileId);

        app(ApproveTaxInvoiceProviderSchema::class)->execute(
            $workspace,
            $owner,
            $firstId,
            $this->invoice(),
            true,
        );

        $this->expectException(ValidationException::class);

        app(ApproveTaxInvoiceProviderSchema::class)->execute(
            $workspace,
            $owner,
            $secondId,
            $this->invoice(),
            true,
        );
    }

    public function test_schema_approval_requires_an_explicit_operator_attestation(): void
    {
        [$owner, , $workspace] = $this->business();
        $profileId = $this->profile($owner, $workspace);
        $submissionId = $this->submission($owner, $workspace, $profileId);

        $this->expectException(ValidationException::class);

        app(ApproveTaxInvoiceProviderSchema::class)->execute(
            $workspace,
            $owner,
            $submissionId,
            $this->invoice(),
            false,
        );
    }
}
