<?php

namespace Tests\Feature\Tax;

use App\Contracts\Tax\TaxCredentialProvider;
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
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TaxCredentialSigningServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('tax.protocol.signing_enabled', true);
    }

    public function test_protocol_signing_remains_disabled_until_the_official_contract_is_verified(): void
    {
        [$owner, $tenant, $workspace, , $credential] = $this->activeCredential();
        config()->set('tax.protocol.signing_enabled', false);

        try {
            app(TaxCredentialSigningService::class)->sign(
                $credential,
                $owner,
                'internal-test-payload',
                'protocol-test-only',
            );
            self::fail('Protocol signing must remain disabled before official contract verification.');
        } catch (\RuntimeException $exception) {
            self::assertSame(
                'Tax protocol signing is disabled until the official contract and provider adapter are verified.',
                $exception->getMessage(),
            );
        }

        self::assertDatabaseMissing('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'tax.credential.signed',
            'subject_id' => $credential->getKey(),
        ]);
    }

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

    public function test_signing_requires_an_active_taxpayer_and_fiscal_memory(): void
    {
        [$owner, , , $memory, $credential] = $this->activeCredential();
        config()->set('tax.credential_providers', []);

        $memory->forceFill(['status' => 'draft'])->save();

        try {
            app(TaxCredentialSigningService::class)->sign(
                $credential,
                $owner,
                'internal-test-payload',
                'protocol-test-only',
            );
            self::fail('An unverified fiscal memory must not be used for signing.');
        } catch (AuthorizationException $exception) {
            self::assertSame(
                'Tax credential fiscal-memory scope is not verified and active.',
                $exception->getMessage(),
            );
        }

        $memory->forceFill(['status' => 'active'])->save();
        $memory->taxpayerProfile()->update(['status' => 'draft']);

        try {
            app(TaxCredentialSigningService::class)->sign(
                $credential,
                $owner,
                'internal-test-payload',
                'protocol-test-only',
            );
            self::fail('An unverified taxpayer profile must not be used for signing.');
        } catch (AuthorizationException $exception) {
            self::assertSame('Taxpayer profile is not verified and active.', $exception->getMessage());
        }
    }

    public function test_signing_uses_persisted_credential_state_instead_of_mutable_model_attributes(): void
    {
        [$owner, , , , $credential] = $this->activeCredential();
        $certificate = $this->createTestCertificate();
        $provider = new FakeTaxCredentialProvider($certificate['pem']);

        $this->app->instance(FakeTaxCredentialProvider::class, $provider);
        config()->set('tax.credential_providers', [
            'forged-provider' => FakeTaxCredentialProvider::class,
        ]);

        // These unsaved attributes must never redirect the signing operation.
        $credential->setAttribute('secret_provider', 'forged-provider');
        $credential->setAttribute('secret_reference', 'vault://attacker/changed-reference');

        try {
            app(TaxCredentialSigningService::class)->sign(
                $credential,
                $owner,
                'internal-test-payload',
                'protocol-test-only',
            );
            self::fail('An unpersisted provider change must not be used for signing.');
        } catch (\RuntimeException $exception) {
            self::assertSame(
                'The configured tax credential provider is unavailable; signing is disabled.',
                $exception->getMessage(),
            );
        }

        self::assertFalse($provider->signCalled);
    }

    public function test_signing_rejects_a_provider_certificate_with_a_different_registered_fingerprint(): void
    {
        [$owner, , , , $credential] = $this->activeCredential();
        $certificate = $this->createTestCertificate();
        $provider = new FakeTaxCredentialProvider($certificate['pem']);

        $credential->forceFill([
            'secret_provider' => 'test-provider',
            'public_certificate_fingerprint' => str_repeat('0', 64),
            'valid_from' => $certificate['valid_from'],
            'valid_until' => $certificate['valid_until'],
        ])->save();

        $this->app->instance(FakeTaxCredentialProvider::class, $provider);
        config()->set('tax.credential_providers', [
            'test-provider' => FakeTaxCredentialProvider::class,
        ]);

        try {
            app(TaxCredentialSigningService::class)->sign(
                $credential->fresh(),
                $owner,
                'internal-test-payload',
                'protocol-test-only',
            );
            self::fail('A certificate that does not match the stored fingerprint must not be used.');
        } catch (AuthorizationException $exception) {
            self::assertSame(
                'Tax credential certificate does not match its registered fingerprint.',
                $exception->getMessage(),
            );
        }

        self::assertFalse($provider->signCalled);
    }

    public function test_signing_rejects_a_registered_validity_window_that_exceeds_the_certificate(): void
    {
        [$owner, , , , $credential] = $this->activeCredential();
        $certificate = $this->createTestCertificate();
        $provider = new FakeTaxCredentialProvider($certificate['pem']);

        $credential->forceFill([
            'secret_provider' => 'test-provider',
            'public_certificate_fingerprint' => $certificate['fingerprint'],
            'valid_from' => now()->subDays(3),
            'valid_until' => $certificate['valid_until'],
        ])->save();

        $this->app->instance(FakeTaxCredentialProvider::class, $provider);
        config()->set('tax.credential_providers', [
            'test-provider' => FakeTaxCredentialProvider::class,
        ]);

        try {
            app(TaxCredentialSigningService::class)->sign(
                $credential->fresh(),
                $owner,
                'internal-test-payload',
                'protocol-test-only',
            );
            self::fail('A registered credential period must not begin before its certificate.');
        } catch (AuthorizationException $exception) {
            self::assertSame(
                'Tax credential certificate is outside its registered validity period.',
                $exception->getMessage(),
            );
        }

        self::assertFalse($provider->signCalled);
    }

    public function test_signing_rejects_an_unparseable_provider_certificate(): void
    {
        [$owner, , , , $credential] = $this->activeCredential();
        $provider = new FakeTaxCredentialProvider('not-a-valid-x509-certificate');

        $credential->forceFill([
            'secret_provider' => 'test-provider',
            'public_certificate_fingerprint' => hash('sha256', 'expected-certificate'),
            'valid_from' => now()->subDay(),
            'valid_until' => now()->addDay(),
        ])->save();

        $this->app->instance(FakeTaxCredentialProvider::class, $provider);
        config()->set('tax.credential_providers', [
            'test-provider' => FakeTaxCredentialProvider::class,
        ]);

        try {
            app(TaxCredentialSigningService::class)->sign(
                $credential->fresh(),
                $owner,
                'internal-test-payload',
                'protocol-test-only',
            );
            self::fail('An unparseable provider certificate must never reach the signing operation.');
        } catch (AuthorizationException $exception) {
            self::assertSame(
                'Only one public X.509 certificate may be provided; private-key material is forbidden.',
                $exception->getMessage(),
            );
        }

        self::assertFalse($provider->signCalled);
    }

    public function test_signing_checks_the_matching_certificate_then_delegates_to_the_configured_provider(): void
    {
        [$owner, $tenant, $workspace, $memory, $credential] = $this->activeCredential();
        $certificate = $this->createTestCertificate();
        $provider = new FakeTaxCredentialProvider($certificate['pem']);

        $credential->forceFill([
            'secret_provider' => 'test-provider',
            'public_certificate_fingerprint' => $certificate['fingerprint'],
            'valid_from' => $certificate['valid_from'],
            'valid_until' => $certificate['valid_until'],
        ])->save();

        $persistedReference = $credential->fresh()->secret_reference;
        $credential->setAttribute('secret_reference', 'vault://attacker/changed-reference');

        $this->app->instance(FakeTaxCredentialProvider::class, $provider);
        config()->set('tax.credential_providers', [
            'test-provider' => FakeTaxCredentialProvider::class,
        ]);

        $signature = app(TaxCredentialSigningService::class)->sign(
            $credential,
            $owner,
            'internal-test-payload',
            'protocol-test-only',
        );

        self::assertSame('test-signature', $signature);
        self::assertTrue($provider->signCalled);
        self::assertSame($persistedReference, $provider->receivedSecretReference);

        $events = DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'tax.credential.signed')
            ->where('subject_id', $credential->getKey())
            ->get();

        self::assertCount(1, $events);
        $metadata = json_decode((string) $events->first()->metadata, true);
        self::assertSame((int) $memory->getKey(), $metadata['fiscal_memory_id']);
        self::assertSame('test-provider', $metadata['secret_provider']);
        self::assertSame($certificate['fingerprint'], $metadata['certificate_fingerprint']);
        self::assertSame(strlen('internal-test-payload'), $metadata['message_length']);
        self::assertSame(strlen('test-signature'), $metadata['signature_length']);
        self::assertStringNotContainsString('vault://', (string) $events->first()->metadata);
        self::assertStringNotContainsString('internal-test-payload', (string) $events->first()->metadata);
        self::assertStringNotContainsString('test-signature', (string) $events->first()->metadata);
    }

    /**
     * @return array{User, \App\Models\Tenant, \App\Models\Workspace, TaxFiscalMemory, TaxCredential}
     */
    public function test_signing_discards_signature_when_provider_certificate_rotates_during_signing(): void
    {
        [$owner, $tenant, $workspace, , $credential] = $this->activeCredential();
        $firstCertificate = $this->createTestCertificate();
        $rotatedCertificate = $this->createTestCertificate();
        $provider = new FakeTaxCredentialProvider($firstCertificate['pem']);
        $provider->certificateAfterSign = $rotatedCertificate['pem'];

        $credential->forceFill([
            'secret_provider' => 'test-provider',
            'public_certificate_fingerprint' => $firstCertificate['fingerprint'],
            'valid_from' => $firstCertificate['valid_from'],
            'valid_until' => $firstCertificate['valid_until'],
        ])->save();

        $this->app->instance(FakeTaxCredentialProvider::class, $provider);
        config()->set('tax.credential_providers', [
            'test-provider' => FakeTaxCredentialProvider::class,
        ]);

        try {
            app(TaxCredentialSigningService::class)->sign(
                $credential->fresh(),
                $owner,
                'internal-test-payload',
                'protocol-test-only',
            );
            self::fail('A signature created while the provider certificate rotates must not be returned.');
        } catch (AuthorizationException $exception) {
            self::assertSame(
                'Tax credential certificate does not match its registered fingerprint.',
                $exception->getMessage(),
            );
        }

        self::assertTrue($provider->signCalled);
        self::assertDatabaseMissing('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'tax.credential.signed',
            'subject_id' => $credential->getKey(),
        ]);
    }

    public function test_signing_discards_signature_when_credential_is_revoked_during_provider_call(): void
    {
        [$owner, $tenant, $workspace, $memory, $credential] = $this->activeCredential();
        $certificate = $this->createTestCertificate();
        $provider = new FakeTaxCredentialProvider($certificate['pem']);

        $credential->forceFill([
            'secret_provider' => 'test-provider',
            'public_certificate_fingerprint' => $certificate['fingerprint'],
            'valid_from' => $certificate['valid_from'],
            'valid_until' => $certificate['valid_until'],
        ])->save();

        $provider->duringSign = static function (TaxCredential $credential): void {
            TaxCredential::query()
                ->whereKey($credential->getKey())
                ->update([
                    'status' => 'revoked',
                    'revoked_at' => now(),
                ]);
        };

        $this->app->instance(FakeTaxCredentialProvider::class, $provider);
        config()->set('tax.credential_providers', [
            'test-provider' => FakeTaxCredentialProvider::class,
        ]);

        try {
            app(TaxCredentialSigningService::class)->sign(
                $credential->fresh(),
                $owner,
                'internal-test-payload',
                'protocol-test-only',
            );
            self::fail('A signature produced after revocation must not be returned.');
        } catch (AuthorizationException $exception) {
            self::assertSame(
                'Tax credential or its fiscal-memory scope changed during signing.',
                $exception->getMessage(),
            );
        }

        self::assertTrue($provider->signCalled);
        self::assertDatabaseHas('tax_credentials', [
            'id' => $credential->getKey(),
            'status' => 'revoked',
        ]);
        self::assertDatabaseMissing('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'tax.credential.signed',
            'subject_id' => $credential->getKey(),
        ]);
    }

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
            'status' => 'active',
            'verified_by' => $owner->getKey(),
            'verified_at' => now(),
            'created_by' => $owner->getKey(),
        ]);

        $memory = TaxFiscalMemory::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'taxpayer_profile_id' => $taxpayer->getKey(),
            'fiscal_memory_identifier' => 'SIGNING-MEMORY-001',
            'status' => 'active',
            'verified_by' => $owner->getKey(),
            'verified_at' => now(),
            'created_by' => $owner->getKey(),
        ]);

        $credential = TaxCredential::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'fiscal_memory_id' => $memory->getKey(),
            'secret_provider' => 'unconfigured-test-provider',
            'secret_reference' => 'vault://not-configured/signing-key/version-1',
            'status' => 'active',
            'activated_at' => now()->subMinute(),
            'activated_by' => $owner->getKey(),
            'valid_from' => now()->subDay(),
            'valid_until' => now()->addDay(),
            'created_by' => $owner->getKey(),
        ]);

        return [$owner, $tenant, $workspace, $memory, $credential];
    }

    /**
     * Generate an ephemeral self-signed certificate for isolated unit coverage.
     * The private key is held only in this test process and is never persisted.
     *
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
            ['commonName' => 'tax-credential-test.invalid'],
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

final class FakeTaxCredentialProvider implements TaxCredentialProvider
{
    public bool $signCalled = false;

    public ?string $receivedSecretReference = null;

    public ?string $certificateAfterSign = null;

    public ?\Closure $duringSign = null;

    public function __construct(private readonly string $certificate) {}

    public function sign(
        TaxCredential $credential,
        string $message,
        string $algorithm,
        array $parameters = [],
    ): string {
        $this->signCalled = true;
        $this->receivedSecretReference = $credential->secret_reference;
        if ($this->duringSign !== null) {
            ($this->duringSign)($credential);
        }

        return 'test-signature';
    }

    public function publicCertificate(TaxCredential $credential): string
    {
        return $this->signCalled && $this->certificateAfterSign !== null
            ? $this->certificateAfterSign
            : $this->certificate;
    }
}
