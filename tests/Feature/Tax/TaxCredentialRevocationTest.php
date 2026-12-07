<?php

namespace Tests\Feature\Tax;

use App\Models\Plan;
use App\Models\TaxCredential;
use App\Models\TaxFiscalMemory;
use App\Models\TaxpayerProfile;
use App\Models\User;
use App\Services\Tax\RevokeTaxCredential;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TaxCredentialRevocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_revocation_is_idempotent_and_audits_only_redacted_metadata(): void
    {
        [$owner, $tenant, $workspace, $memory, $credential] = $this->credentialFixture();

        $revoked = app(RevokeTaxCredential::class)->execute(
            $workspace,
            $owner,
            (int) $credential->getKey(),
            'credential_compromised',
        );

        $this->assertSame('revoked', $revoked->status);
        $this->assertNotNull($revoked->revoked_at);
        $this->assertSame($owner->getKey(), $revoked->updated_by);

        app(RevokeTaxCredential::class)->execute(
            $workspace,
            $owner,
            (int) $credential->getKey(),
            'credential_compromised',
        );

        $events = DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'tax.credential.revoked')
            ->where('subject_id', $credential->getKey())
            ->get();

        $this->assertCount(1, $events);
        $metadata = json_decode((string) $events->first()->metadata, true);

        $this->assertSame((int) $memory->getKey(), $metadata['fiscal_memory_id']);
        $this->assertSame('active', $metadata['previous_status']);
        $this->assertSame('credential_compromised', $metadata['reason_code']);
        $this->assertSame('revoked', $metadata['status']);
        $this->assertStringNotContainsString('vault://', (string) $events->first()->metadata);
        $this->assertStringNotContainsString('PRIVATE KEY', (string) $events->first()->metadata);
    }

    public function test_invalid_revocation_reason_is_rejected_without_changing_the_credential(): void
    {
        [$owner, , $workspace, , $credential] = $this->credentialFixture();

        try {
            app(RevokeTaxCredential::class)->execute(
                $workspace,
                $owner,
                (int) $credential->getKey(),
                'arbitrary-user-text',
            );
            $this->fail('A revocation reason outside the supported allow-list must be rejected.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('reason_code', $exception->errors());
        }

        $this->assertSame('active', $credential->fresh()->status);
        $this->assertNull($credential->fresh()->revoked_at);
    }

    /**
     * @return array{User, \App\Models\Tenant, \App\Models\Workspace, TaxFiscalMemory, TaxCredential}
     */
    private function credentialFixture(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Tax credential revocation'],
            ['name' => 'Tax credential revocation organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        $taxpayer = TaxpayerProfile::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'seller_legal_name' => 'Revocation test taxpayer',
            'taxpayer_identifier' => 'REVOKE-TAXPAYER-001',
            'status' => 'draft',
            'created_by' => $owner->getKey(),
        ]);

        $memory = TaxFiscalMemory::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'taxpayer_profile_id' => $taxpayer->getKey(),
            'fiscal_memory_identifier' => 'REVOKE-MEMORY-001',
            'status' => 'draft',
            'created_by' => $owner->getKey(),
        ]);

        $credential = TaxCredential::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'fiscal_memory_id' => $memory->getKey(),
            'secret_provider' => 'test-vault',
            'secret_reference' => 'vault://private/never-log-this-reference',
            'status' => 'active',
            'valid_from' => now()->subDay(),
            'valid_until' => now()->addDay(),
            'created_by' => $owner->getKey(),
        ]);

        return [$owner, $tenant, $workspace, $memory, $credential];
    }
}
