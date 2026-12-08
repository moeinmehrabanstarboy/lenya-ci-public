<?php

namespace App\Services\Tax\Credentials;

use InvalidArgumentException;
use OpenSSLAsymmetricKey;
use RuntimeException;
use Throwable;

/**
 * PKCS#11-backed signing provider for OpenSSL 3 provider modules.
 *
 * The application stores only a PKCS#11 URI. PINs and private-key bytes must
 * remain in the HSM middleware/host secret store and never appear in the URI.
 */
class OpenSslPkcs11TaxCredentialKeyProvider implements TaxCredentialKeyProvider
{
    private ?bool $availability = null;

    public function __construct(
        private readonly OpenSslCommandExecutor $commands,
    ) {}

    public function driverName(): string
    {
        return 'openssl-pkcs11';
    }

    public function isAvailable(): bool
    {
        if ($this->availability !== null) {
            return $this->availability;
        }

        if (! (bool) config('tax.self_tsp.credentials.pkcs11.enabled', false)) {
            return $this->availability = false;
        }

        $binary = $this->opensslBinary();
        $provider = $this->providerName();
        $caBundle = config('tax.self_tsp.credentials.pkcs11.ca_bundle');
        $crlBundle = config('tax.self_tsp.credentials.pkcs11.crl_bundle');
        $revocationMode = config('tax.self_tsp.credentials.pkcs11.revocation_mode', 'leaf');

        if ($binary === null
            || $provider === null
            || ! is_string($caBundle)
            || $caBundle === ''
            || ! is_file($caBundle)
            || ! is_string($crlBundle)
            || $crlBundle === ''
            || ! is_file($crlBundle)
            || ! in_array($revocationMode, ['leaf', 'all'], true)) {
            return $this->availability = false;
        }

        try {
            $output = $this->commands->execute([
                $binary,
                'list',
                '-providers',
                '-provider',
                'default',
                '-provider',
                $provider,
            ]);

            $currentProvider = null;
            $providerIsActive = false;

            foreach (preg_split('/\\R/', $output) ?: [] as $line) {
                if (preg_match('/^\\s{2}([A-Za-z0-9_-]+)\\s*$/D', $line, $matches) === 1) {
                    $currentProvider = $matches[1];

                    continue;
                }

                if ($currentProvider === $provider
                    && preg_match('/^\\s{4}status:\\s*active\\s*$/D', $line) === 1) {
                    $providerIsActive = true;

                    break;
                }
            }

            $this->availability = $providerIsActive;
        } catch (Throwable) {
            $this->availability = false;
        }

        return $this->availability;
    }

    public function assertKeyMatchesCertificate(string $keyReference, string $certificatePem): void
    {
        $keyReference = $this->validatedKeyReference($keyReference);
        $binary = $this->requireAvailable();
        $provider = $this->providerName();

        $certificate = @openssl_x509_read($certificatePem);
        if ($certificate === false) {
            throw new InvalidArgumentException('A parseable public X.509 certificate is required.');
        }

        $certificatePublicKey = openssl_pkey_get_public($certificate);
        $certificateDetails = $certificatePublicKey instanceof OpenSSLAsymmetricKey
            ? openssl_pkey_get_details($certificatePublicKey)
            : false;

        if (! is_array($certificateDetails)
            || ($certificateDetails['type'] ?? null) !== OPENSSL_KEYTYPE_RSA
            || (int) ($certificateDetails['bits'] ?? 0) < 2048) {
            throw new InvalidArgumentException('The PKCS#11 signing certificate must contain an RSA key of at least 2048 bits.');
        }

        $this->verifyCertificateTrustAndRevocation($binary, $provider, $certificatePem);

        $externalPublicKeyPem = $this->commands->execute([
            $binary,
            'pkey',
            '-provider',
            'default',
            '-provider',
            $provider,
            '-in',
            $keyReference,
            '-pubout',
        ]);

        $externalPublicKey = @openssl_pkey_get_public($externalPublicKeyPem);
        $externalDetails = $externalPublicKey instanceof OpenSSLAsymmetricKey
            ? openssl_pkey_get_details($externalPublicKey)
            : false;

        if (! is_array($externalDetails)
            || ($externalDetails['type'] ?? null) !== OPENSSL_KEYTYPE_RSA
            || ! hash_equals(
                $this->publicKeyDer($certificateDetails['key'] ?? ''),
                $this->publicKeyDer($externalDetails['key'] ?? ''),
            )) {
            throw new RuntimeException('The external PKCS#11 key does not match the registered certificate.');
        }
    }

    public function sign(string $keyReference, string $algorithm, string $message): string
    {
        $keyReference = $this->validatedKeyReference($keyReference);
        $binary = $this->requireAvailable();
        $provider = $this->providerName();

        if ($algorithm !== 'SHA256WITHRSA') {
            throw new InvalidArgumentException('The PKCS#11 provider only permits the configured RSA/SHA-256 signing contract.');
        }

        if ($message === '') {
            throw new InvalidArgumentException('A non-empty canonical message is required for signing.');
        }

        $signature = $this->commands->execute([
            $binary,
            'pkeyutl',
            '-provider',
            'default',
            '-provider',
            $provider,
            '-sign',
            '-rawin',
            '-digest',
            'sha256',
            '-pkeyopt',
            'rsa_padding_mode:pkcs1',
            '-inkey',
            $keyReference,
        ], $message);

        if ($signature === '') {
            throw new RuntimeException('The PKCS#11 provider returned an empty signature.');
        }

        return base64_encode($signature);
    }

    private function verifyCertificateTrustAndRevocation(
        string $binary,
        string $provider,
        string $certificatePem,
    ): void {
        $caBundle = (string) config('tax.self_tsp.credentials.pkcs11.ca_bundle');
        $crlBundle = (string) config('tax.self_tsp.credentials.pkcs11.crl_bundle');
        $revocationMode = config('tax.self_tsp.credentials.pkcs11.revocation_mode', 'leaf');
        $temporaryFile = tempnam(sys_get_temp_dir(), 'lenya-tax-cert-');

        if ($temporaryFile === false) {
            throw new RuntimeException('A temporary certificate validation file could not be created.');
        }

        try {
            if (file_put_contents($temporaryFile, $certificatePem, LOCK_EX) === false) {
                throw new RuntimeException('The temporary certificate validation file could not be written.');
            }

            @chmod($temporaryFile, 0600);
            $revocationFlag = $revocationMode === 'all' ? '-crl_check_all' : '-crl_check';

            $output = $this->commands->execute([
                $binary,
                'verify',
                '-provider',
                'default',
                '-provider',
                $provider,
                '-CAfile',
                $caBundle,
                '-CRLfile',
                $crlBundle,
                $revocationFlag,
                '-purpose',
                'any',
                $temporaryFile,
            ]);

            if (! str_contains($output, ': OK')) {
                throw new RuntimeException('The signing certificate did not pass the configured trust and revocation policy.');
            }
        } finally {
            if (is_file($temporaryFile)) {
                @unlink($temporaryFile);
            }
        }
    }

    private function publicKeyDer(string $publicKeyPem): string
    {
        $base64 = preg_replace(
            '/-----BEGIN PUBLIC KEY-----|-----END PUBLIC KEY-----|\s+/',
            '',
            $publicKeyPem,
        );

        $der = is_string($base64) ? base64_decode($base64, true) : false;

        if (! is_string($der) || $der === '') {
            throw new RuntimeException('A public key could not be normalized for certificate matching.');
        }

        return $der;
    }

    private function validatedKeyReference(string $keyReference): string
    {
        $keyReference = trim($keyReference);

        if (strlen($keyReference) > 2048
            || preg_match('/^pkcs11:[A-Za-z0-9._~%+=,;:\/-]+$/D', $keyReference) !== 1
            || preg_match('/%(?![A-Fa-f0-9]{2})/', $keyReference) === 1
            || preg_match('/(?:^|;)type=private(?:;|$)/i', $keyReference) !== 1) {
            throw new InvalidArgumentException('A valid PKCS#11 private-key URI is required.');
        }

        // Decode repeatedly so percent-encoded or nested percent-encoded PIN attributes cannot bypass the check.
        $decodedReference = $keyReference;

        for ($attempt = 0; $attempt < 8; $attempt++) {
            if (stripos($decodedReference, 'pin-value') !== false
                || stripos($decodedReference, 'pin-source') !== false) {
                throw new InvalidArgumentException('A PKCS#11 URI must not contain embedded PIN material.');
            }

            $nextReference = rawurldecode($decodedReference);

            if ($nextReference === $decodedReference) {
                break;
            }

            $decodedReference = $nextReference;
        }

        if (stripos($decodedReference, 'pin-value') !== false
            || stripos($decodedReference, 'pin-source') !== false) {
            throw new InvalidArgumentException('A PKCS#11 URI must not contain embedded PIN material.');
        }

        return $keyReference;
    }

    private function requireAvailable(): string
    {
        if (! $this->isAvailable()) {
            throw new RuntimeException('The PKCS#11 HSM provider, trust bundle or revocation list is unavailable.');
        }

        return $this->opensslBinary() ?? throw new RuntimeException('OpenSSL is not configured.');
    }

    private function opensslBinary(): ?string
    {
        $binary = config('tax.self_tsp.credentials.pkcs11.openssl_binary', 'openssl');

        return is_string($binary) && trim($binary) !== '' ? trim($binary) : null;
    }

    private function providerName(): ?string
    {
        $provider = config('tax.self_tsp.credentials.pkcs11.provider', 'pkcs11');

        return is_string($provider)
            && preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $provider) === 1
                ? $provider
                : null;
    }
}
