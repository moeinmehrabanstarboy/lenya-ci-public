<?php

namespace Tests\Feature\Tax;

use App\Models\Plan;
use App\Models\TaxCredential;
use App\Models\TaxFiscalMemory;
use App\Models\TaxpayerProfile;
use App\Models\User;
use App\Services\Tax\TaxCredentialSigningService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaxCredentialSigningServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_signing_fails_closed_when_no_external_provider_is_configured(): void
    {
        [$owner, $tenant, $workspace, $memory, $credential] = $this->activeCredential();

        config()->set('tax.credential_providers', []);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The configured tax credential provider is unavailable; signing is disabled.');

        app(TaxCredentialSigningService::class)->sign(
            $credential,
            $owner,
            'internal-test-payload',
            'protocol-algorithm-not-configured',
        );
    }

    public function test_draft_or_expired_credentials_cannot_be_used_for_signing(): void
    {
        [$owner, , , , $credential] = $this->activeCredential();
        $credential->forceFill([
            'status' => 'draft',
            'valid_until' => now()->subDay(),
        ])->save();

        $this->expectException(AuthorizationException::class);

        app(TaxCredentialSigningService::class)->sign(
            $credential->fresh(),
            $owner,
            'internal-test-payload',
            'protocol-algorithm-not-configured',
        );
    }

    /**
     * @return array{User, \App\Models\Tenant, \App\Models\Workspace, TaxFiscalMemory, TaxCredential}
     */
    private function activeCredential(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Credential signing isolation'],
            ['name' => 'Credential signing organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        $taxpayer = TaxpayerProfile::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'seller_legal_name' => 'Signing test taxpayer',
            'taxpayer_identifier' => 'SIGNING-TAXPAYER-001',
            'status' => 'draft',
            'created_by' => $owner->getKey(),
        ]);

        $memory = TaxFiscalMemory::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'taxpayer_profile_id' => $taxpayer->getKey(),
            'fiscal_memory_identifier' => 'SIGNING-MEMORY-001',
            'status' => 'draft',
            'created_by' => $owner->getKey(),
        ]);

        $credential = TaxCredential::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'fiscal_memory_id' => $memory->getKey(),
            'secret_provider' => 'unconfigured-test-provider',
            'secret_reference' => 'vault://not-configured/signing-key/version-1',
            'status' => 'active',
            'valid_from' => now()->subDay(),
            'valid_until' => now()->addDay(),
            'created_by' => $owner->getKey(),
        ]);

        return [$owner, $tenant, $workspace, $memory, $credential];
    }
}
