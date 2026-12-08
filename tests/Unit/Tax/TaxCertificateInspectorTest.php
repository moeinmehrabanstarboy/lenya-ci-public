<?php

namespace Tests\Unit\Tax;

use App\Services\Tax\Credentials\TaxCertificateInspector;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class TaxCertificateInspectorTest extends TestCase
{
    public function test_it_rejects_non_pem_certificate_content(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new TaxCertificateInspector)->inspect('not-a-certificate');
    }

    public function test_it_rejects_rsa_signing_certificates_below_2048_bits(): void
    {
        $privateKey = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => 1024,
        ]);

        self::assertNotFalse($privateKey);
        $request = openssl_csr_new(['commonName' => 'weak.tax.local'], $privateKey, ['digest_alg' => 'sha256']);
        self::assertNotFalse($request);
        $certificate = openssl_csr_sign($request, null, $privateKey, 2, ['digest_alg' => 'sha256']);
        self::assertNotFalse($certificate);
        $pem = '';
        self::assertTrue(openssl_x509_export($certificate, $pem));

        $this->expectException(InvalidArgumentException::class);
        (new TaxCertificateInspector)->inspect($pem);
    }

    public function test_it_rejects_non_rsa_signing_certificates(): void
    {
        $privateKey = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            'curve_name' => 'prime256v1',
        ]);

        self::assertNotFalse($privateKey);
        $request = openssl_csr_new(['commonName' => 'ec.tax.local'], $privateKey, ['digest_alg' => 'sha256']);
        self::assertNotFalse($request);
        $certificate = openssl_csr_sign($request, null, $privateKey, 2, ['digest_alg' => 'sha256']);
        self::assertNotFalse($certificate);
        $pem = '';
        self::assertTrue(openssl_x509_export($certificate, $pem));

        $this->expectException(InvalidArgumentException::class);
        (new TaxCertificateInspector)->inspect($pem);
    }

    public function test_it_extracts_certificate_fingerprint_and_validity(): void
    {
        $privateKey = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => 2048,
        ]);

        self::assertNotFalse($privateKey);

        $request = openssl_csr_new(
            ['commonName' => 'test.tax.local'],
            $privateKey,
            ['digest_alg' => 'sha256'],
        );

        self::assertNotFalse($request);

        $certificate = openssl_csr_sign($request, null, $privateKey, 2, ['digest_alg' => 'sha256']);
        self::assertNotFalse($certificate);

        $pem = '';
        self::assertTrue(openssl_x509_export($certificate, $pem));

        $metadata = (new TaxCertificateInspector)->inspect($pem);

        self::assertSame(64, strlen($metadata->fingerprint));
        self::assertNotSame('', $metadata->serialNumber);
        self::assertLessThan($metadata->validUntil->getTimestamp(), $metadata->validFrom->getTimestamp());
    }
}
