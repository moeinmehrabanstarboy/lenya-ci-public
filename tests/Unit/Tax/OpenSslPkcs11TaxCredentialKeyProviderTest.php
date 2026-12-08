<?php

namespace Tests\Unit\Tax;

use App\Services\Tax\Credentials\OpenSslCommandExecutor;
use App\Services\Tax\Credentials\OpenSslPkcs11TaxCredentialKeyProvider;
use InvalidArgumentException;
use Mockery;
use OpenSSLAsymmetricKey;
use Tests\TestCase;

class OpenSslPkcs11TaxCredentialKeyProviderTest extends TestCase
{
    /** @var array<int, string> */
    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }

        parent::tearDown();
    }

    public function test_provider_fails_closed_when_not_explicitly_enabled(): void
    {
        config(['tax.self_tsp.credentials.pkcs11.enabled' => false]);

        $commands = Mockery::mock(OpenSslCommandExecutor::class);
        $commands->shouldNotReceive('execute');

        self::assertFalse((new OpenSslPkcs11TaxCredentialKeyProvider($commands))->isAvailable());
    }

    public function test_provider_requires_trust_and_revocation_material_before_it_is_available(): void
    {
        $this->configureProvider();
        config(['tax.self_tsp.credentials.pkcs11.crl_bundle' => '/missing/revocation-list.pem']);

        $commands = Mockery::mock(OpenSslCommandExecutor::class);
        $commands->shouldNotReceive('execute');

        self::assertFalse((new OpenSslPkcs11TaxCredentialKeyProvider($commands))->isAvailable());
    }

    public function test_provider_requires_the_expected_openssl_pkcs11_provider_to_be_loaded(): void
    {
        $this->configureProvider();
        $commands = Mockery::mock(OpenSslCommandExecutor::class);
        $commands->shouldReceive('execute')
            ->once()
            ->andReturn("Providers:\n  default\n    name: OpenSSL Default Provider\n    status: active\n");

        self::assertFalse((new OpenSslPkcs11TaxCredentialKeyProvider($commands))->isAvailable());
    }

    public function test_provider_rejects_an_inactive_pkcs11_section_even_when_the_default_provider_is_active(): void
    {
        $this->configureProvider();
        $commands = Mockery::mock(OpenSslCommandExecutor::class);
        $commands->shouldReceive('execute')
            ->once()
            ->andReturn(implode(PHP_EOL, [
                'Providers:',
                '  default',
                '    name: OpenSSL Default Provider',
                '    status: active',
                '  pkcs11',
                '    name: PKCS#11 Provider',
                '    status: inactive',
            ]).PHP_EOL);

        self::assertFalse((new OpenSslPkcs11TaxCredentialKeyProvider($commands))->isAvailable());
    }

    public function test_signing_uses_pkcs1_v1_5_sha256_and_returns_base64_without_exposing_message_in_arguments(): void
    {
        $this->configureProvider();
        $commands = Mockery::mock(OpenSslCommandExecutor::class);
        $commands->shouldReceive('execute')
            ->once()
            ->withArgs(fn (array $arguments, ?string $input = null): bool => in_array('list', $arguments, true)
                && $input === null)
            ->andReturn("Providers:\n  pkcs11\n    name: PKCS#11 Provider\n    status: active\n");
        $commands->shouldReceive('execute')
            ->once()
            ->withArgs(function (array $arguments, ?string $input): bool {
                return in_array('pkeyutl', $arguments, true)
                    && in_array('-sign', $arguments, true)
                    && in_array('-rawin', $arguments, true)
                    && in_array('-digest', $arguments, true)
                    && in_array('sha256', $arguments, true)
                    && in_array('rsa_padding_mode:pkcs1', $arguments, true)
                    && in_array('pkcs11:token=tax;object=signing-key;type=private', $arguments, true)
                    && $input === '{"header":{"taxid":"fixture"}}';
            })
            ->andReturn("\x01\x02\x03signature");

        $provider = new OpenSslPkcs11TaxCredentialKeyProvider($commands);
        $signature = $provider->sign(
            'pkcs11:token=tax;object=signing-key;type=private',
            'SHA256WITHRSA',
            '{"header":{"taxid":"fixture"}}',
        );

        self::assertSame(base64_encode("\x01\x02\x03signature"), $signature);
    }

    public function test_provider_rejects_embedded_pin_values_in_pkcs11_uri(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $commands = Mockery::mock(OpenSslCommandExecutor::class);
        (new OpenSslPkcs11TaxCredentialKeyProvider($commands))->assertKeyMatchesCertificate(
            'pkcs11:token=tax;object=signing-key;type=private;pin-value=1234',
            'not-used',
        );
    }

    public function test_provider_rejects_percent_encoded_and_nested_encoded_pin_attributes(): void
    {
        $provider = new OpenSslPkcs11TaxCredentialKeyProvider(
            Mockery::mock(OpenSslCommandExecutor::class),
        );

        foreach ([
            'pkcs11:token=tax;object=signing-key;type=private;pin%2Dvalue=1234',
            'pkcs11:token=tax;object=signing-key;type=private;%2570in%252dsource=secret',
        ] as $keyReference) {
            try {
                $provider->assertKeyMatchesCertificate($keyReference, 'not-used');
                self::fail('Encoded PIN attributes must be rejected before provider access.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_key_binding_requires_certificate_trust_revocation_and_exact_public_key_match(): void
    {
        $this->configureProvider();

        $privateKey = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => 2048,
        ]);
        self::assertInstanceOf(OpenSSLAsymmetricKey::class, $privateKey);

        $request = openssl_csr_new(['commonName' => 'pkcs11.tax.local'], $privateKey, ['digest_alg' => 'sha256']);
        self::assertNotFalse($request);

        $certificate = openssl_csr_sign($request, null, $privateKey, 2, ['digest_alg' => 'sha256']);
        self::assertNotFalse($certificate);

        $certificatePem = '';
        self::assertTrue(openssl_x509_export($certificate, $certificatePem));
        $publicKey = openssl_pkey_get_public($certificate);
        self::assertInstanceOf(OpenSSLAsymmetricKey::class, $publicKey);
        $publicKeyPem = openssl_pkey_get_details($publicKey)['key'];

        $commands = Mockery::mock(OpenSslCommandExecutor::class);
        $commands->shouldReceive('execute')
            ->once()
            ->withArgs(fn (array $arguments): bool => in_array('list', $arguments, true))
            ->andReturn("Providers:\n  pkcs11\n    name: PKCS#11 Provider\n    status: active\n");
        $commands->shouldReceive('execute')
            ->once()
            ->withArgs(fn (array $arguments): bool => in_array('verify', $arguments, true)
                && in_array('-crl_check', $arguments, true)
                && in_array('-CAfile', $arguments, true)
                && in_array('-CRLfile', $arguments, true))
            ->andReturn("lenya-tax-cert: OK\n");
        $commands->shouldReceive('execute')
            ->once()
            ->withArgs(fn (array $arguments): bool => in_array('pkey', $arguments, true)
                && in_array('-pubout', $arguments, true))
            ->andReturn($publicKeyPem);

        $provider = new OpenSslPkcs11TaxCredentialKeyProvider($commands);
        $provider->assertKeyMatchesCertificate(
            'pkcs11:token=tax;object=signing-key;type=private',
            $certificatePem,
        );

        self::assertTrue(true);
    }

    private function configureProvider(): void
    {
        $opensslConfig = $this->temporaryFile();
        $caBundle = $this->temporaryFile();
        $crlBundle = $this->temporaryFile();

        config([
            'tax.self_tsp.credentials.pkcs11.enabled' => true,
            'tax.self_tsp.credentials.pkcs11.openssl_binary' => 'openssl',
            'tax.self_tsp.credentials.pkcs11.openssl_conf' => $opensslConfig,
            'tax.self_tsp.credentials.pkcs11.provider' => 'pkcs11',
            'tax.self_tsp.credentials.pkcs11.ca_bundle' => $caBundle,
            'tax.self_tsp.credentials.pkcs11.crl_bundle' => $crlBundle,
            'tax.self_tsp.credentials.pkcs11.revocation_mode' => 'leaf',
            'tax.self_tsp.credentials.pkcs11.timeout' => 10,
        ]);
    }

    private function temporaryFile(): string
    {
        $file = tempnam(sys_get_temp_dir(), 'lenya-tax-test-');

        self::assertNotFalse($file);
        $this->temporaryFiles[] = $file;

        return $file;
    }
}
