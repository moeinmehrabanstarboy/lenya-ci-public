<?php

namespace Tests\Feature\Tax;

use App\Services\Tax\TaxPayloadSafetyGuard;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TaxPayloadSafetyGuardTest extends TestCase
{
    public function test_public_signature_and_certificate_metadata_are_not_treated_as_private_key_material(): void
    {
        app(TaxPayloadSafetyGuard::class)->assertSafe([
            'invoice_uid' => '00000000-0000-4000-8000-000000000001',
            'certificate_fingerprint' => str_repeat('a', 64),
            'signature' => 'public-signature-bytes',
            'seller' => ['legal_name' => 'فروشنده آزمون'],
        ]);

        self::assertTrue(true);
    }

    public function test_private_keys_and_secret_manager_references_are_rejected_recursively(): void
    {
        $unsafePayloads = [
            ['private_key' => 'unpersistable-test-material'],
            ['credential' => ['privateKeyPem' => 'unpersistable-test-material']],
            ['secret_reference' => 'vault://taxpayer/key/version-1'],
            ['description' => 'Imported from support notes: vault://taxpayer/key/version-2'],
            ['metadata' => ['provider_uri' => 'arn:aws:secretsmanager:eu-central-1:123456789012:secret:tax-key']],
            ['auth' => ['client_secret' => 'unpersistable-test-material']],
            ['material' => "-----BEGIN PRIVATE KEY-----\nredacted-test-material\n-----END PRIVATE KEY-----"],
            ['material' => "-----BEGIN OPENSSH PRIVATE KEY-----\nredacted-test-material\n-----END OPENSSH PRIVATE KEY-----"],
        ];

        foreach ($unsafePayloads as $payload) {
            try {
                app(TaxPayloadSafetyGuard::class)->assertSafe($payload);
                self::fail('Private key material or secret references must be rejected.');
            } catch (ValidationException $exception) {
                self::assertArrayHasKey('payload', $exception->errors());
            }
        }
    }
}
