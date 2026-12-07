<?php

namespace Tests\Feature\Tax;

use App\Models\Plan;
use App\Models\TaxCredential;
use App\Models\TaxFiscalMemory;
use App\Models\TaxpayerProfile;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TaxpayerFiscalMemoryCredentialTest extends TestCase
{
    use RefreshDatabase;

    public function test_taxpayer_can_have_multiple_encrypted_fiscal_memories_and_external_credential_references(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه حافظه مالیاتی',
            'code' => 'TAX-MEM-01',
            'is_main' => true,
        ]);

        $taxpayer = TaxpayerProfile::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'seller_legal_name' => 'مؤدی آزمایشی',
            'taxpayer_identifier' => 'TAXPAYER-TEST-123',
            'economic_code' => 'ECONOMIC-TEST-123',
            'status' => 'draft',
            'created_by' => $owner->getKey(),
        ]);

        $firstMemory = TaxFiscalMemory::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'taxpayer_profile_id' => $taxpayer->getKey(),
            'branch_id' => $branch->getKey(),
            'fiscal_memory_identifier' => 'FISCAL-MEMORY-TEST-001',
            'label' => 'پایانه صندوق اول',
            'status' => 'draft',
            'created_by' => $owner->getKey(),
        ]);

        $secondMemory = TaxFiscalMemory::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'taxpayer_profile_id' => $taxpayer->getKey(),
            'branch_id' => $branch->getKey(),
            'fiscal_memory_identifier' => 'FISCAL-MEMORY-TEST-002',
            'label' => 'پایانه صندوق دوم',
            'status' => 'draft',
            'created_by' => $owner->getKey(),
        ]);

        $credential = TaxCredential::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'fiscal_memory_id' => $firstMemory->getKey(),
            'secret_provider' => 'test-vault',
            'secret_reference' => 'vault://tenant-test/tax/signing-key/version-1',
            'public_certificate_fingerprint' => str_repeat('a', 64),
            'certificate_serial' => 'CERT-TEST-001',
            'valid_from' => '2026-01-01 00:00:00',
            'valid_until' => '2027-01-01 00:00:00',
            'status' => 'draft',
            'created_by' => $owner->getKey(),
        ]);

        $this->assertCount(2, $taxpayer->fiscalMemories()->get());
        $this->assertSame('TAXPAYER-TEST-123', $taxpayer->fresh()->taxpayer_identifier);
        $this->assertSame('FISCAL-MEMORY-TEST-001', $firstMemory->fresh()->fiscal_memory_identifier);
        $this->assertSame('FISCAL-MEMORY-TEST-002', $secondMemory->fresh()->fiscal_memory_identifier);
        $this->assertSame(
            'vault://tenant-test/tax/signing-key/version-1',
            $credential->fresh()->secret_reference,
        );

        $storedTaxpayerIdentifier = DB::table('taxpayer_profiles')
            ->where('id', $taxpayer->getKey())
            ->value('taxpayer_identifier');
        $storedMemoryIdentifier = DB::table('tax_fiscal_memories')
            ->where('id', $firstMemory->getKey())
            ->value('fiscal_memory_identifier');
        $storedSecretReference = DB::table('tax_credentials')
            ->where('id', $credential->getKey())
            ->value('secret_reference');

        $this->assertNotSame('TAXPAYER-TEST-123', $storedTaxpayerIdentifier);
        $this->assertNotSame('FISCAL-MEMORY-TEST-001', $storedMemoryIdentifier);
        $this->assertNotSame('vault://tenant-test/tax/signing-key/version-1', $storedSecretReference);
        $this->assertArrayNotHasKey('taxpayer_identifier', $taxpayer->toArray());
        $this->assertArrayNotHasKey('fiscal_memory_identifier', $firstMemory->toArray());
        $this->assertArrayNotHasKey('secret_reference', $credential->toArray());

        $this->assertFalse(Schema::hasColumn('tax_credentials', 'private_key'));
        $this->assertFalse(Schema::hasColumn('tax_credentials', 'private_key_ciphertext'));
        $this->assertDatabaseHas('tax_credentials', [
            'id' => $credential->getKey(),
            'fiscal_memory_id' => $firstMemory->getKey(),
            'status' => 'draft',
        ]);
    }

    public function test_branch_manager_with_tax_manage_permission_only_sees_assigned_branch_taxpayers(): void
    {
        [$owner, $tenant, $workspace] = $this->business();

        $assignedBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مجاز فهرست',
            'code' => 'TAX-LIST-A',
            'is_main' => true,
        ]);
        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه غیرمجاز فهرست',
            'code' => 'TAX-LIST-B',
            'is_main' => false,
        ]);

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
            'branch_id' => $assignedBranch->getKey(),
            'user_id' => $manager->getKey(),
            'role' => 'branch_manager',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $assignedTaxpayer = TaxpayerProfile::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'seller_legal_name' => 'مؤدی شعبه مجاز',
            'taxpayer_identifier' => 'TAX-LIST-ASSIGNED-001',
            'status' => 'active',
            'created_by' => $owner->getKey(),
        ]);
        TaxFiscalMemory::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'taxpayer_profile_id' => $assignedTaxpayer->getKey(),
            'branch_id' => $assignedBranch->getKey(),
            'fiscal_memory_identifier' => 'TAX-LIST-MEMORY-A',
            'status' => 'active',
            'created_by' => $owner->getKey(),
        ]);

        $otherTaxpayer = TaxpayerProfile::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'seller_legal_name' => 'مؤدی شعبه غیرمجاز',
            'taxpayer_identifier' => 'TAX-LIST-OTHER-001',
            'status' => 'active',
            'created_by' => $owner->getKey(),
        ]);
        TaxFiscalMemory::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'taxpayer_profile_id' => $otherTaxpayer->getKey(),
            'branch_id' => $otherBranch->getKey(),
            'fiscal_memory_identifier' => 'TAX-LIST-MEMORY-B',
            'status' => 'active',
            'created_by' => $owner->getKey(),
        ]);

        $this->assertTrue(app(\App\Support\Workspaces\WorkspacePermission::class)->allows(
            'manager',
            'tax_invoices.manage',
            (int) $workspace->getKey(),
        ));

        $this->actingAs($manager)
            ->get(route('workspaces.tax-invoices.registry', $workspace))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('workspaces/tax-invoices/registry')
                ->has('taxpayers', 1)
                ->where('taxpayers.0.sellerLegalName', 'مؤدی شعبه مجاز')
                ->where('taxpayers.0.fiscalMemoryCount', 1)
                ->has('memories', 1)
                ->where('memories.0.sellerLegalName', 'مؤدی شعبه مجاز')
                ->has('branches', 1)
            );
    }

    public function test_registry_verification_routes_record_internal_attestation_only(): void
    {
        [$owner, $tenant, $workspace] = $this->business();

        $taxpayer = TaxpayerProfile::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'seller_legal_name' => 'مؤدی تأیید مسیر',
            'taxpayer_identifier' => 'TAX-ROUTE-VERIFY-001',
            'status' => 'draft',
            'created_by' => $owner->getKey(),
        ]);
        $memory = TaxFiscalMemory::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'taxpayer_profile_id' => $taxpayer->getKey(),
            'fiscal_memory_identifier' => 'FISCAL-ROUTE-VERIFY-001',
            'status' => 'draft',
            'created_by' => $owner->getKey(),
        ]);

        $registryUrl = route('workspaces.tax-invoices.registry', $workspace);

        $this->actingAs($owner)
            ->from($registryUrl)
            ->post(
                route('workspaces.tax-invoices.registry.taxpayers.verify', [$workspace, $taxpayer]),
                ['confirmed' => true],
            )
            ->assertRedirect($registryUrl)
            ->assertSessionHas('success');

        $this->assertDatabaseHas('taxpayer_profiles', [
            'id' => $taxpayer->getKey(),
            'status' => 'active',
            'verified_by' => $owner->getKey(),
        ]);

        $this->actingAs($owner)
            ->from($registryUrl)
            ->post(
                route('workspaces.tax-invoices.registry.memories.verify', [$workspace, $memory]),
                ['confirmed' => true],
            )
            ->assertRedirect($registryUrl)
            ->assertSessionHas('success');

        $this->assertDatabaseHas('tax_fiscal_memories', [
            'id' => $memory->getKey(),
            'status' => 'active',
            'verified_by' => $owner->getKey(),
        ]);

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'taxpayer.profile.verified',
            'subject_id' => $taxpayer->getKey(),
            'actor_user_id' => $owner->getKey(),
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'tax.fiscal_memory.verified',
            'subject_id' => $memory->getKey(),
            'actor_user_id' => $owner->getKey(),
        ]);
    }

    public function test_credential_activation_route_fails_closed_when_provider_is_not_configured(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        config()->set('tax.credential_providers', []);

        $taxpayer = TaxpayerProfile::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'seller_legal_name' => 'مؤدی اعتبارنامه',
            'taxpayer_identifier' => 'TAX-ROUTE-CREDENTIAL-001',
            'status' => 'active',
            'verified_by' => $owner->getKey(),
            'verified_at' => now(),
            'created_by' => $owner->getKey(),
        ]);
        $memory = TaxFiscalMemory::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'taxpayer_profile_id' => $taxpayer->getKey(),
            'fiscal_memory_identifier' => 'FISCAL-ROUTE-CREDENTIAL-001',
            'status' => 'active',
            'verified_by' => $owner->getKey(),
            'verified_at' => now(),
            'created_by' => $owner->getKey(),
        ]);
        $credential = TaxCredential::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'fiscal_memory_id' => $memory->getKey(),
            'secret_provider' => 'unconfigured-vault',
            'secret_reference' => 'vault://taxpayer/credential/version-1',
            'public_certificate_fingerprint' => str_repeat('a', 64),
            'valid_from' => now()->subDay(),
            'valid_until' => now()->addDay(),
            'status' => 'draft',
            'created_by' => $owner->getKey(),
        ]);

        $registryUrl = route('workspaces.tax-invoices.registry', $workspace);

        $this->actingAs($owner)
            ->from($registryUrl)
            ->post(
                route('workspaces.tax-invoices.registry.credentials.activate', [$workspace, $credential]),
                ['confirmed' => true],
            )
            ->assertRedirect($registryUrl)
            ->assertSessionHasErrors('credential');

        $this->assertDatabaseHas('tax_credentials', [
            'id' => $credential->getKey(),
            'status' => 'draft',
            'activated_by' => null,
            'activated_at' => null,
        ]);
    }

    public function test_taxpayer_profiles_cannot_be_written_with_a_different_active_tenant_id(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $otherOwner = User::factory()->create();
        $otherTenant = app(ProvisionPersonalTenant::class)->execute($otherOwner);

        app(CurrentTenant::class)->set($tenant);

        try {
            TaxpayerProfile::query()->create([
                'tenant_id' => $otherTenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'seller_legal_name' => 'Cross-tenant attempt',
                'taxpayer_identifier' => 'SHOULD-NOT-PERSIST',
                'status' => 'draft',
                'created_by' => $owner->getKey(),
            ]);

            $this->fail('A taxpayer profile must not be written for a different active tenant.');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            $this->assertDatabaseMissing('taxpayer_profiles', [
                'seller_legal_name' => 'Cross-tenant attempt',
            ]);
        }
    }

    /**
     * @return array{User, \App\Models\Tenant, \App\Models\Workspace}
     */
    private function business(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Taxpayer domain test'],
            ['name' => 'Taxpayer domain test organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }
}
