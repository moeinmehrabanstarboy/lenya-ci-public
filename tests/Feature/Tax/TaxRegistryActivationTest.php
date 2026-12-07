<?php

namespace Tests\Feature\Tax;

use App\Contracts\Tax\TaxCredentialProvider;
use App\Models\Plan;
use App\Models\TaxCredential;
use App\Models\TaxFiscalMemory;
use App\Models\TaxpayerProfile;
use App\Models\User;
use App\Services\Tax\ActivateTaxCredential;
use App\Services\Tax\RegisterTaxCredentialReference;
use App\Services\Tax\RegisterTaxFiscalMemory;
use App\Services\Tax\RegisterTaxpayerProfile;
use App\Services\Tax\VerifyTaxFiscalMemory;
use App\Services\Tax\VerifyTaxpayerProfile;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class TaxRegistryActivationTest extends TestCase
{
    use RefreshDatabase;

    public function test_taxpayer_and_fiscal_memory_activation_is_owner_attested_and_audited(): void
    {
        [$owner, $tenant, $workspace] = $this->business();

        $taxpayer = app(RegisterTaxpayerProfile::class)->execute(
            $workspace,
            $owner,
            'مؤدی آزمون تأیید داخلی',
            'TAXPAYER-ATTEST-001',
        );

        $verifiedTaxpayer = app(VerifyTaxpayerProfile::class)->execute(
            $workspace,
            $owner,
            (int) $taxpayer->getKey(),
        );

        self::assertSame('active', $verifiedTaxpayer->status);
        self::assertSame((int) $owner->getKey(), (int) $verifiedTaxpayer->verified_by);
        self::assertNotNull($verifiedTaxpayer->verified_at);

        $memory = app(RegisterTaxFiscalMemory::class)->execute(
            $workspace,
            $owner,
            (int) $taxpayer->getKey(),
            null,
            'FISCAL-MEMORY-ATTEST-001',
            'حافظه آزمون',
        );

        $verifiedMemory = app(VerifyTaxFiscalMemory::class)->execute(
            $workspace,
            $owner,
            (int) $memory->getKey(),
        );

        self::assertSame('active', $verifiedMemory->status);
        self::assertSame((int) $owner->getKey(), (int) $verifiedMemory->verified_by);
        self::assertNotNull($verifiedMemory->verified_at);

        $events = DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('event_key', ['taxpayer.profile.verified', 'tax.fiscal_memory.verified'])
            ->orderBy('id')
            ->get();

        self::assertCount(2, $events);
        self::assertSame('taxpayer.profile.verified', $events[0]->event_key);
        self::assertSame('tax.fiscal_memory.verified', $events[1]->event_key);

        $taxpayerMetadata = json_decode((string) $events[0]->metadata, true);
        $memoryMetadata = json_decode((string) $events[1]->metadata, true);
        self::assertSame('owner_attested', $taxpayerMetadata['verification_method']);
        self::assertSame('owner_attested', $memoryMetadata['verification_method']);
        self::assertSame((int) $taxpayer->getKey(), $memoryMetadata['taxpayer_profile_id']);
    }

    public function test_fiscal_memory_cannot_be_verified_before_its_taxpayer(): void
    {
        [$owner, , $workspace] = $this->business();

        $taxpayer = app(RegisterTaxpayerProfile::class)->execute(
            $workspace,
            $owner,
            'مؤدی پیش‌نویس',
            'TAXPAYER-DRAFT-PARENT-001',
        );
        $memory = app(RegisterTaxFiscalMemory::class)->execute(
            $workspace,
            $owner,
            (int) $taxpayer->getKey(),
            null,
            'FISCAL-MEMORY-DRAFT-PARENT-001',
        );

        try {
            app(VerifyTaxFiscalMemory::class)->execute(
                $workspace,
                $owner,
                (int) $memory->getKey(),
            );
            self::fail('A fiscal memory must not activate before its taxpayer profile.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('fiscal_memory', $exception->errors());
        }

        self::assertDatabaseHas('tax_fiscal_memories', [
            'id' => $memory->getKey(),
            'status' => 'draft',
            'verified_by' => null,
            'verified_at' => null,
        ]);
    }

    public function test_credential_activation_requires_a_matching_provider_certificate(): void
    {
        [$owner, $tenant, $workspace, $taxpayer, $memory] = $this->verifiedMemory();
        $certificate = $this->createTestCertificate();
        $provider = new FakeRegistryTaxCredentialProvider($certificate['pem']);

        $credential = app(RegisterTaxCredentialReference::class)->execute(
            $workspace,
            $owner,
            (int) $memory->getKey(),
            [
                'secret_provider' => 'test-vault',
                'secret_reference' => 'vault://taxpayer/credential/version-1',
                'public_certificate_fingerprint' => $certificate['fingerprint'],
                'certificate_serial' => null,
                'valid_from' => $certificate['valid_from'],
                'valid_until' => $certificate['valid_until'],
            ],
        );

        $this->app->instance(FakeRegistryTaxCredentialProvider::class, $provider);
        config()->set('tax.credential_providers', [
            'test-vault' => FakeRegistryTaxCredentialProvider::class,
        ]);

        $activated = app(ActivateTaxCredential::class)->execute(
            $workspace,
            $owner,
            (int) $credential->getKey(),
        );

        self::assertSame('active', $activated->status);
        self::assertSame((int) $owner->getKey(), (int) $activated->activated_by);
        self::assertNotNull($activated->activated_at);
        self::assertTrue($provider->certificateRead);
        self::assertFalse($provider->signCalled);

        $event = DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'tax.credential.activated')
            ->where('subject_id', $credential->getKey())
            ->first();

        self::assertNotNull($event);
        $metadata = json_decode((string) $event->metadata, true);
        self::assertSame((int) $memory->getKey(), $metadata['fiscal_memory_id']);
        self::assertSame('test-vault', $metadata['secret_provider']);
        self::assertSame($certificate['fingerprint'], $metadata['certificate_fingerprint']);
        self::assertSame('provider_certificate_verified', $metadata['activation_method']);
        self::assertStringNotContainsString('vault://', (string) $event->metadata);
    }

    public function test_credential_activation_fails_closed_when_provider_is_unconfigured(): void
    {
        [$owner, , $workspace, , $memory] = $this->verifiedMemory();
        $certificate = $this->createTestCertificate();

        $credential = app(RegisterTaxCredentialReference::class)->execute(
            $workspace,
            $owner,
            (int) $memory->getKey(),
            [
                'secret_provider' => 'missing-vault',
                'secret_reference' => 'vault://taxpayer/missing/version-1',
                'public_certificate_fingerprint' => $certificate['fingerprint'],
                'valid_from' => $certificate['valid_from'],
                'valid_until' => $certificate['valid_until'],
            ],
        );

        config()->set('tax.credential_providers', []);

        try {
            app(ActivateTaxCredential::class)->execute(
                $workspace,
                $owner,
                (int) $credential->getKey(),
            );
            self::fail('Credential activation must fail while the external provider is unconfigured.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('credential', $exception->errors());
        }

        self::assertDatabaseHas('tax_credentials', [
            'id' => $credential->getKey(),
            'status' => 'draft',
            'activated_by' => null,
            'activated_at' => null,
        ]);
    }

    public function test_credential_activation_rejects_a_mismatched_certificate_without_activating(): void
    {
        [$owner, $tenant, $workspace, , $memory] = $this->verifiedMemory();
        $certificate = $this->createTestCertificate();
        $provider = new FakeRegistryTaxCredentialProvider($certificate['pem']);

        $credential = app(RegisterTaxCredentialReference::class)->execute(
            $workspace,
            $owner,
            (int) $memory->getKey(),
            [
                'secret_provider' => 'test-vault',
                'secret_reference' => 'vault://taxpayer/mismatched-certificate/version-1',
                'public_certificate_fingerprint' => str_repeat('0', 64),
                'valid_from' => $certificate['valid_from'],
                'valid_until' => $certificate['valid_until'],
            ],
        );

        $this->app->instance(FakeRegistryTaxCredentialProvider::class, $provider);
        config()->set('tax.credential_providers', [
            'test-vault' => FakeRegistryTaxCredentialProvider::class,
        ]);

        try {
            app(ActivateTaxCredential::class)->execute(
                $workspace,
                $owner,
                (int) $credential->getKey(),
            );
            self::fail('A provider certificate with a different fingerprint must not activate.');
        } catch (AuthorizationException $exception) {
            self::assertSame(
                'Tax credential certificate does not match its registered fingerprint.',
                $exception->getMessage(),
            );
        }

        self::assertTrue($provider->certificateRead);
        self::assertDatabaseHas('tax_credentials', [
            'id' => $credential->getKey(),
            'status' => 'draft',
            'activated_by' => null,
        ]);
        self::assertDatabaseMissing('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'tax.credential.activated',
            'subject_id' => $credential->getKey(),
        ]);
    }

    public function test_credential_activation_rejects_provider_output_containing_private_key_material(): void
    {
        [$owner, $tenant, $workspace, , $memory] = $this->verifiedMemory();
        $certificate = $this->createTestCertificate();
        $provider = new FakeRegistryTaxCredentialProvider(
            $certificate['pem']."\n-----BEGIN PRIVATE KEY-----\nredacted-test-material\n-----END PRIVATE KEY-----",
        );

        $credential = app(RegisterTaxCredentialReference::class)->execute(
            $workspace,
            $owner,
            (int) $memory->getKey(),
            [
                'secret_provider' => 'test-vault',
                'secret_reference' => 'vault://taxpayer/private-key-bundle/version-1',
                'public_certificate_fingerprint' => $certificate['fingerprint'],
                'valid_from' => $certificate['valid_from'],
                'valid_until' => $certificate['valid_until'],
            ],
        );

        $this->app->instance(FakeRegistryTaxCredentialProvider::class, $provider);
        config()->set('tax.credential_providers', [
            'test-vault' => FakeRegistryTaxCredentialProvider::class,
        ]);

        try {
            app(ActivateTaxCredential::class)->execute(
                $workspace,
                $owner,
                (int) $credential->getKey(),
            );
            self::fail('A provider response containing private-key material must be rejected.');
        } catch (AuthorizationException $exception) {
            self::assertStringContainsString('private-key material is forbidden', $exception->getMessage());
        }

        self::assertDatabaseHas('tax_credentials', [
            'id' => $credential->getKey(),
            'status' => 'draft',
            'activated_by' => null,
        ]);
        self::assertDatabaseMissing('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'tax.credential.activated',
            'subject_id' => $credential->getKey(),
        ]);
    }

    public function test_credential_activation_rechecks_state_after_provider_certificate_retrieval(): void
    {
        [$owner, $tenant, $workspace, , $memory] = $this->verifiedMemory();
        $certificate = $this->createTestCertificate();
        $provider = new FakeRegistryTaxCredentialProvider($certificate['pem']);

        $credential = app(RegisterTaxCredentialReference::class)->execute(
            $workspace,
            $owner,
            (int) $memory->getKey(),
            [
                'secret_provider' => 'test-vault',
                'secret_reference' => 'vault://taxpayer/rotated-during-activation/version-1',
                'public_certificate_fingerprint' => $certificate['fingerprint'],
                'valid_from' => $certificate['valid_from'],
                'valid_until' => $certificate['valid_until'],
            ],
        );

        $provider->duringCertificateRead = static function (TaxCredential $credential): void {
            TaxCredential::query()
                ->whereKey($credential->getKey())
                ->update([
                    'status' => 'revoked',
                    'revoked_at' => now(),
                ]);
        };

        $this->app->instance(FakeRegistryTaxCredentialProvider::class, $provider);
        config()->set('tax.credential_providers', [
            'test-vault' => FakeRegistryTaxCredentialProvider::class,
        ]);

        try {
            app(ActivateTaxCredential::class)->execute(
                $workspace,
                $owner,
                (int) $credential->getKey(),
            );
            self::fail('A credential revoked during provider retrieval must not activate.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('credential', $exception->errors());
        }

        self::assertDatabaseHas('tax_credentials', [
            'id' => $credential->getKey(),
            'status' => 'revoked',
            'activated_by' => null,
            'activated_at' => null,
        ]);
        self::assertDatabaseMissing('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'tax.credential.activated',
            'subject_id' => $credential->getKey(),
        ]);
    }


    public function test_legacy_active_credential_without_activation_audit_metadata_is_not_accepted_as_verified(): void
    {
        [$owner, , $workspace, , $memory] = $this->verifiedMemory();
        $certificate = $this->createTestCertificate();

        $credential = app(RegisterTaxCredentialReference::class)->execute(
            $workspace,
            $owner,
            (int) $memory->getKey(),
            [
                'secret_provider' => 'legacy-vault',
                'secret_reference' => 'vault://legacy/credential/version-1',
                'public_certificate_fingerprint' => $certificate['fingerprint'],
                'valid_from' => $certificate['valid_from'],
                'valid_until' => $certificate['valid_until'],
            ],
        );

        // Simulate a legacy row whose status was set active before the
        // recorded activation actor/timestamp became mandatory.
        $credential->forceFill([
            'status' => 'active',
            'activated_at' => null,
            'activated_by' => null,
        ])->save();

        config()->set('tax.credential_providers', []);

        try {
            app(ActivateTaxCredential::class)->execute(
                $workspace,
                $owner,
                (int) $credential->getKey(),
            );
            self::fail('A legacy active row without an activation audit record must not be accepted.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('credential', $exception->errors());
        }

        self::assertDatabaseHas('tax_credentials', [
            'id' => $credential->getKey(),
            'status' => 'active',
            'activated_at' => null,
            'activated_by' => null,
        ]);
    }

    public function test_branch_manager_cannot_verify_taxpayer_or_fiscal_memory(): void
    {
        [$owner, $tenant, $workspace, $taxpayer, $memory] = $this->verifiedMemory();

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

        try {
            app(VerifyTaxpayerProfile::class)->execute(
                $workspace,
                $manager,
                (int) $taxpayer->getKey(),
            );
            self::fail('A branch/workspace manager must not attest taxpayer identity.');
        } catch (HttpException $exception) {
            self::assertSame(403, $exception->getStatusCode());
        }

        try {
            app(VerifyTaxFiscalMemory::class)->execute(
                $workspace,
                $manager,
                (int) $memory->getKey(),
            );
            self::fail('A branch/workspace manager must not attest fiscal-memory identity.');
        } catch (HttpException $exception) {
            self::assertSame(403, $exception->getStatusCode());
        }
    }

    /**
     * @return array{User, \App\Models\Tenant, \App\Models\Workspace}
     */
    private function business(): array
    {
        config()->set('tax.identifier_index.current_version', 'test-v1');
        config()->set('tax.identifier_index.keys', [
            'test-v1' => str_repeat('k', 64),
        ]);

        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Tax activation test'],
            ['name' => 'Tax activation organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    /**
     * @return array{User, \App\Models\Tenant, \App\Models\Workspace, TaxpayerProfile, TaxFiscalMemory}
     */
    private function verifiedMemory(): array
    {
        [$owner, $tenant, $workspace] = $this->business();

        $taxpayer = app(RegisterTaxpayerProfile::class)->execute(
            $workspace,
            $owner,
            'مؤدی فعال آزمون',
            'TAXPAYER-ACTIVE-001',
        );
        $taxpayer = app(VerifyTaxpayerProfile::class)->execute(
            $workspace,
            $owner,
            (int) $taxpayer->getKey(),
        );

        $memory = app(RegisterTaxFiscalMemory::class)->execute(
            $workspace,
            $owner,
            (int) $taxpayer->getKey(),
            null,
            'FISCAL-MEMORY-ACTIVE-001',
        );
        $memory = app(VerifyTaxFiscalMemory::class)->execute(
            $workspace,
            $owner,
            (int) $memory->getKey(),
        );

        return [$owner, $tenant, $workspace, $taxpayer, $memory];
    }

    /**
     * @return array{pem: string, fingerprint: string, valid_from: string, valid_until: string}
     */
    private function createTestCertificate(): array
    {
        $privateKey = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => 2048,
        ]);
        self::assertNotFalse($privateKey);

        $request = openssl_csr_new(
            ['commonName' => 'tax-registry-test.invalid'],
            $privateKey,
            ['digest_alg' => 'sha256'],
        );
        self::assertNotFalse($request);

        $signed = openssl_csr_sign(
            $request,
            null,
            $privateKey,
            2,
            ['digest_alg' => 'sha256'],
        );
        self::assertNotFalse($signed);

        $pem = '';
        self::assertTrue(openssl_x509_export($signed, $pem));
        $parsed = openssl_x509_parse($signed, false);
        self::assertIsArray($parsed);

        $fingerprint = openssl_x509_fingerprint($signed, 'sha256');
        self::assertIsString($fingerprint);

        return [
            'pem' => $pem,
            'fingerprint' => strtolower($fingerprint),
            'valid_from' => gmdate('Y-m-d H:i:s', (int) $parsed['validFrom_time_t']),
            'valid_until' => gmdate('Y-m-d H:i:s', (int) $parsed['validTo_time_t']),
        ];
    }
}

final class FakeRegistryTaxCredentialProvider implements TaxCredentialProvider
{
    public bool $certificateRead = false;

    public bool $signCalled = false;

    public ?\Closure $duringCertificateRead = null;

    public function __construct(private readonly string $certificate) {}

    public function sign(
        TaxCredential $credential,
        string $message,
        string $algorithm,
        array $parameters = [],
    ): string {
        $this->signCalled = true;

        return 'test-signature';
    }

    public function publicCertificate(TaxCredential $credential): string
    {
        $this->certificateRead = true;
        if ($this->duringCertificateRead !== null) {
            ($this->duringCertificateRead)($credential);
        }

        return $this->certificate;
    }
}
