<?php

namespace Tests\Feature\Tax;

use App\Models\Plan;
use App\Models\TaxFiscalMemory;
use App\Models\TaxpayerProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tax\CreateTaxInvoiceDocument;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class TaxInvoiceDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_internal_document_is_encrypted_immutable_and_idempotent_per_revision(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه سند داخلی',
            'code' => 'TAX-DOC-01',
            'is_main' => true,
        ]);
        $taxpayer = $this->createTaxpayer($owner, $tenant, $workspace, 'TAXPAYER-DOC-001');
        $firstMemory = $this->createMemory(
            $owner,
            $tenant,
            $workspace,
            $taxpayer,
            (int) $branch->getKey(),
            'FISCAL-DOC-001',
        );
        $secondMemory = $this->createMemory(
            $owner,
            $tenant,
            $workspace,
            $taxpayer,
            (int) $branch->getKey(),
            'FISCAL-DOC-002',
        );

        $documentUid = (string) Str::uuid();
        $payload = [
            'snapshot_schema' => 'lenya.tax_invoice_snapshot.v2',
            'official_provider_schema' => false,
            'seller' => ['legal_name' => 'فروشنده آزمون'],
            'provenance' => ['external_submission_performed' => false],
        ];

        $document = app(CreateTaxInvoiceDocument::class)->execute(
            $workspace,
            $owner,
            (int) $firstMemory->getKey(),
            (int) $branch->getKey(),
            'sale_order',
            7001,
            1,
            $documentUid,
            $payload,
        );

        $auditRow = DB::table('audit_events')
            ->where('event_key', 'tax.invoice_document.created')
            ->where('subject_type', 'tax_invoice_document')
            ->where('subject_id', $document->getKey())
            ->first(['metadata']);

        $this->assertNotNull($auditRow);
        $auditMetadata = json_decode((string) $auditRow->metadata, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame((int) $firstMemory->getKey(), $auditMetadata['fiscal_memory_id']);
        $this->assertSame((int) $taxpayer->getKey(), $auditMetadata['taxpayer_profile_id']);
        $this->assertSame($document->payload_hash, $auditMetadata['payload_hash']);
        $this->assertArrayNotHasKey('taxpayer_identifier', $auditMetadata);
        $this->assertArrayNotHasKey('fiscal_memory_identifier', $auditMetadata);

        $decoded = json_decode((string) $document->payload_ciphertext, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($documentUid, $decoded['internal_document']['uid']);
        $this->assertSame(
            (int) $taxpayer->getKey(),
            $decoded['internal_document']['taxpayer_profile_id'],
        );
        $this->assertSame(
            (int) $firstMemory->getKey(),
            $decoded['internal_document']['fiscal_memory_id'],
        );
        $this->assertSame('lenya.tax-invoice.internal.v1', $decoded['internal_document']['schema_version']);
        $this->assertNull($decoded['internal_document']['official_schema_version']);
        $this->assertNull($decoded['internal_document']['official_tax_invoice_number']);
        $this->assertFalse($decoded['internal_document']['external_submission_performed']);

        $storedCiphertext = DB::table('tax_invoice_documents')
            ->where('id', $document->getKey())
            ->value('payload_ciphertext');
        $this->assertNotSame((string) $document->payload_ciphertext, (string) $storedCiphertext);
        $this->assertStringNotContainsString('TAXPAYER-DOC-001', (string) $storedCiphertext);
        $this->assertArrayNotHasKey('payload_ciphertext', $document->toArray());

        try {
            DB::table('tax_invoice_documents')
                ->where('id', $document->getKey())
                ->update(['payload_hash' => hash('sha256', 'tampered')]);
            $this->fail('An immutable tax invoice document must reject updates.');
        } catch (QueryException) {
            $this->assertDatabaseHas('tax_invoice_documents', [
                'id' => $document->getKey(),
                'payload_hash' => $document->payload_hash,
            ]);
        }

        try {
            DB::table('tax_invoice_documents')
                ->where('id', $document->getKey())
                ->delete();
            $this->fail('An immutable tax invoice document must reject deletion.');
        } catch (QueryException) {
            $this->assertDatabaseHas('tax_invoice_documents', [
                'id' => $document->getKey(),
                'payload_hash' => $document->payload_hash,
            ]);
        }

        $replayed = app(CreateTaxInvoiceDocument::class)->execute(
            $workspace,
            $owner,
            (int) $firstMemory->getKey(),
            (int) $branch->getKey(),
            'sale_order',
            7001,
            1,
            $documentUid,
            ['snapshot_schema' => 'changed-on-retry'],
        );

        $this->assertSame($document->getKey(), $replayed->getKey());
        $this->assertSame($document->payload_hash, $replayed->payload_hash);
        $this->assertSame($document->payload_ciphertext, $replayed->payload_ciphertext);
        $this->assertDatabaseCount('tax_invoice_documents', 1);
        $this->assertSame(
            1,
            DB::table('audit_events')
                ->where('event_key', 'tax.invoice_document.created')
                ->where('subject_id', $document->getKey())
                ->count(),
        );

        $revisionTwo = app(CreateTaxInvoiceDocument::class)->execute(
            $workspace,
            $owner,
            (int) $secondMemory->getKey(),
            (int) $branch->getKey(),
            'sale_order',
            7001,
            2,
            (string) Str::uuid(),
            [
                'snapshot_schema' => 'lenya.tax_invoice_snapshot.v2',
                'official_provider_schema' => false,
                'revision_note' => 'نسخه دوم',
                'provenance' => ['external_submission_performed' => false],
            ],
        );

        $this->assertSame(2, (int) $revisionTwo->revision);
        $this->assertSame((int) $secondMemory->getKey(), (int) $revisionTwo->fiscal_memory_id);
        $this->assertDatabaseCount('tax_invoice_documents', 2);
    }

    public function test_internal_document_requires_active_taxpayer_and_fiscal_memory(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه پیش‌نویس مالیاتی',
            'code' => 'TAX-DOC-DRAFT',
            'is_main' => true,
        ]);
        $taxpayer = $this->createTaxpayer($owner, $tenant, $workspace, 'TAXPAYER-DRAFT-DOC');
        $memory = $this->createMemory(
            $owner,
            $tenant,
            $workspace,
            $taxpayer,
            (int) $branch->getKey(),
            'FISCAL-DRAFT-DOC',
        );

        $taxpayer->forceFill(['status' => 'draft', 'verified_by' => null, 'verified_at' => null])->save();

        try {
            app(CreateTaxInvoiceDocument::class)->execute(
                $workspace,
                $owner,
                (int) $memory->getKey(),
                (int) $branch->getKey(),
                'sale_order',
                7008,
                1,
                (string) Str::uuid(),
                ['internal' => true],
            );
            $this->fail('A draft taxpayer profile must not create an internal tax document.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('taxpayer', $exception->errors());
        }

        $taxpayer->forceFill([
            'status' => 'active',
            'verified_by' => $owner->getKey(),
            'verified_at' => now(),
        ])->save();
        $memory->forceFill(['status' => 'draft', 'verified_by' => null, 'verified_at' => null])->save();

        try {
            app(CreateTaxInvoiceDocument::class)->execute(
                $workspace,
                $owner,
                (int) $memory->getKey(),
                (int) $branch->getKey(),
                'sale_order',
                7008,
                1,
                (string) Str::uuid(),
                ['internal' => true],
            );
            $this->fail('A draft fiscal memory must not create an internal tax document.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('fiscal_memory_id', $exception->errors());
        }

        $this->assertDatabaseCount('tax_invoice_documents', 0);
    }

    public function test_internal_document_rejects_private_keys_and_secret_references(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه محافظت سند',
            'code' => 'TAX-DOC-SECRET',
            'is_main' => true,
        ]);
        $taxpayer = $this->createTaxpayer($owner, $tenant, $workspace, 'TAXPAYER-SECRET-DOC');
        $memory = $this->createMemory(
            $owner,
            $tenant,
            $workspace,
            $taxpayer,
            (int) $branch->getKey(),
            'FISCAL-SECRET-DOC',
        );

        foreach ([
            ['credential' => ['private_key' => 'test-private-material']],
            ['nested' => ['privateKeyPem' => 'test-private-material']],
            ['secret_reference' => 'vault://taxpayer/private-key/version-1'],
            ['private_material' => "-----BEGIN PRIVATE KEY-----\nredacted-test-material\n-----END PRIVATE KEY-----"],
        ] as $unsafePayload) {
            try {
                app(CreateTaxInvoiceDocument::class)->execute(
                    $workspace,
                    $owner,
                    (int) $memory->getKey(),
                    (int) $branch->getKey(),
                    'sale_order',
                    7010,
                    1,
                    (string) Str::uuid(),
                    $unsafePayload,
                );
                $this->fail('A private key or Secret Manager reference must never be persisted in an invoice snapshot.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('payload', $exception->errors());
            }
        }

        $this->assertDatabaseCount('tax_invoice_documents', 0);
    }

    public function test_document_rejects_wrong_branch_and_foreign_workspace_memory(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $firstBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اول سند',
            'code' => 'TAX-DOC-A',
            'is_main' => true,
        ]);
        $secondBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم سند',
            'code' => 'TAX-DOC-B',
            'is_main' => false,
        ]);
        $taxpayer = $this->createTaxpayer($owner, $tenant, $workspace, 'TAXPAYER-DOC-002');
        $otherBranchMemory = $this->createMemory(
            $owner,
            $tenant,
            $workspace,
            $taxpayer,
            (int) $secondBranch->getKey(),
            'FISCAL-DOC-BRANCH',
        );

        try {
            app(CreateTaxInvoiceDocument::class)->execute(
                $workspace,
                $owner,
                (int) $otherBranchMemory->getKey(),
                (int) $firstBranch->getKey(),
                'sale_order',
                7002,
                1,
                (string) Str::uuid(),
                ['internal' => true],
            );
            $this->fail('A branch-specific fiscal memory must not be used by another branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('fiscal_memory_id', $exception->errors());
        }

        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری دیگر برای تست'],
            ['name' => 'سازمان دیگر برای تست', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);
        $otherTaxpayer = $this->createTaxpayer(
            $owner,
            $tenant,
            $otherWorkspace,
            'TAXPAYER-OTHER-WORKSPACE',
        );
        $foreignMemory = $this->createMemory(
            $owner,
            $tenant,
            $otherWorkspace,
            $otherTaxpayer,
            null,
            'FISCAL-OTHER-WORKSPACE',
        );

        $this->expectException(ModelNotFoundException::class);
        app(CreateTaxInvoiceDocument::class)->execute(
            $workspace,
            $owner,
            (int) $foreignMemory->getKey(),
            null,
            'sale_order',
            7003,
            1,
            (string) Str::uuid(),
            ['internal' => true],
        );
    }

    public function test_branch_manager_cannot_use_workspace_level_fiscal_memory(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مدیر محدود',
            'code' => 'TAX-DOC-MGR',
            'is_main' => true,
        ]);
        $taxpayer = $this->createTaxpayer($owner, $tenant, $workspace, 'TAXPAYER-DOC-003');
        $workspaceMemory = $this->createMemory(
            $owner,
            $tenant,
            $workspace,
            $taxpayer,
            null,
            'FISCAL-WORKSPACE-ONLY',
        );

        $manager = User::factory()->create();
        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $manager->getKey(),
            'role' => 'member',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $manager->getKey(),
            'role' => 'manager',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $manager->getKey(),
            'role' => 'branch_manager',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            app(CreateTaxInvoiceDocument::class)->execute(
                $workspace,
                $manager,
                (int) $workspaceMemory->getKey(),
                (int) $branch->getKey(),
                'sale_order',
                7004,
                1,
                (string) Str::uuid(),
                ['internal' => true],
            );
            $this->fail('A branch manager must not use a workspace-level fiscal memory.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    public function test_database_rejects_document_taxpayer_that_does_not_own_its_fiscal_memory(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $taxpayer = $this->createTaxpayer($owner, $tenant, $workspace, 'TAXPAYER-DOC-004');
        $otherTaxpayer = $this->createTaxpayer($owner, $tenant, $workspace, 'TAXPAYER-DOC-005');
        $memory = $this->createMemory(
            $owner,
            $tenant,
            $workspace,
            $taxpayer,
            null,
            'FISCAL-DOC-RELATION',
        );

        $this->expectException(QueryException::class);
        DB::table('tax_invoice_documents')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => null,
            'taxpayer_profile_id' => $otherTaxpayer->getKey(),
            'fiscal_memory_id' => $memory->getKey(),
            'source_type' => 'sale_order',
            'source_id' => 7005,
            'revision' => 1,
            'document_uid' => (string) Str::uuid(),
            'idempotency_key' => 'manual-invalid-tax-document-7005',
            'document_schema_version' => 'lenya.tax-invoice.internal.v1',
            'official_schema_version' => null,
            'payload_ciphertext' => 'not-a-real-ciphertext',
            'payload_hash' => hash('sha256', '{}'),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
        ]);
    }

    public function test_outbox_document_link_is_unique_and_keeps_the_immutable_document_hash(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه لینک Outbox',
            'code' => 'TAX-DOC-OUTBOX',
            'is_main' => true,
        ]);
        $taxpayer = $this->createTaxpayer($owner, $tenant, $workspace, 'TAXPAYER-DOC-006');
        $memory = $this->createMemory(
            $owner,
            $tenant,
            $workspace,
            $taxpayer,
            (int) $branch->getKey(),
            'FISCAL-DOC-OUTBOX',
        );
        $document = app(CreateTaxInvoiceDocument::class)->execute(
            $workspace,
            $owner,
            (int) $memory->getKey(),
            (int) $branch->getKey(),
            'sale_order',
            7006,
            1,
            (string) Str::uuid(),
            ['internal' => true],
        );

        $row = [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'tax_profile_id' => null,
            'tax_invoice_document_id' => $document->getKey(),
            'source_type' => 'sale_order',
            'source_id' => 7006,
            'invoice_uid' => $document->document_uid,
            'idempotency_key' => 'test-tax-doc-outbox-7006-1',
            'payload_ciphertext' => $document->getRawOriginal('payload_ciphertext'),
            'payload_hash' => $document->payload_hash,
            'status' => 'awaiting_provider',
            'provider_key' => 'unconfigured',
            'attempts' => 0,
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ];

        DB::table('tax_invoice_outbox')->insert($row);
        $this->assertDatabaseHas('tax_invoice_outbox', [
            'tax_invoice_document_id' => $document->getKey(),
            'payload_hash' => $document->payload_hash,
        ]);

        $row['invoice_uid'] = (string) Str::uuid();
        $row['idempotency_key'] = 'test-tax-doc-outbox-7006-2';
        $this->expectException(QueryException::class);
        DB::table('tax_invoice_outbox')->insert($row);
    }

    /**
     * @return array{User, Tenant, Workspace}
     */
    public function test_document_rejects_a_fiscal_memory_owned_by_another_tenant(): void
    {
        [$owner, $tenant, $workspace] = $this->business();

        $otherOwner = User::factory()->create();
        $otherTenant = app(ProvisionPersonalTenant::class)->execute($otherOwner);
        $otherPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $otherTenant->subscription()->firstOrFail()->update(['plan_id' => $otherPlan->getKey()]);
        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $otherOwner,
            ['name' => 'فضای کاری مؤدی دیگر'],
            ['name' => 'سازمان مؤدی دیگر', 'business_type' => 'retail'],
        );

        app(CurrentTenant::class)->set($otherTenant);
        $foreignTaxpayer = TaxpayerProfile::query()->create([
            'tenant_id' => $otherTenant->getKey(),
            'workspace_id' => $otherWorkspace->getKey(),
            'seller_legal_name' => 'مؤدی فضای دیگر',
            'taxpayer_identifier' => 'FOREIGN-TENANT-TAXPAYER',
            'status' => 'draft',
            'created_by' => $otherOwner->getKey(),
        ]);
        $foreignMemory = TaxFiscalMemory::query()->create([
            'tenant_id' => $otherTenant->getKey(),
            'workspace_id' => $otherWorkspace->getKey(),
            'taxpayer_profile_id' => $foreignTaxpayer->getKey(),
            'branch_id' => null,
            'fiscal_memory_identifier' => 'FOREIGN-TENANT-MEMORY',
            'status' => 'draft',
            'created_by' => $otherOwner->getKey(),
        ]);

        app(CurrentTenant::class)->set($tenant);

        $this->expectException(ModelNotFoundException::class);
        app(CreateTaxInvoiceDocument::class)->execute(
            $workspace,
            $owner,
            (int) $foreignMemory->getKey(),
            null,
            'sale_order',
            7007,
            1,
            (string) Str::uuid(),
            ['internal' => true],
        );
    }

    private function business(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Tax invoice document integrity'],
            ['name' => 'Tax invoice document integrity organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    private function createTaxpayer(
        User $owner,
        Tenant $tenant,
        Workspace $workspace,
        string $identifier,
    ): TaxpayerProfile {
        return TaxpayerProfile::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'seller_legal_name' => 'مؤدی آزمون سند داخلی',
            'taxpayer_identifier' => $identifier,
            'economic_code' => null,
            'status' => 'active',
            'verified_by' => $owner->getKey(),
            'verified_at' => now(),
            'created_by' => $owner->getKey(),
        ]);
    }

    private function createMemory(
        User $owner,
        Tenant $tenant,
        Workspace $workspace,
        TaxpayerProfile $taxpayer,
        ?int $branchId,
        string $identifier,
    ): TaxFiscalMemory {
        return TaxFiscalMemory::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'taxpayer_profile_id' => $taxpayer->getKey(),
            'branch_id' => $branchId,
            'fiscal_memory_identifier' => $identifier,
            'label' => 'حافظه آزمایشی',
            'status' => 'active',
            'verified_by' => $owner->getKey(),
            'verified_at' => now(),
            'created_by' => $owner->getKey(),
        ]);
    }
}
