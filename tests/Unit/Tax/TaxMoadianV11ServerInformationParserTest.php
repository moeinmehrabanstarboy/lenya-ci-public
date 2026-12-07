<?php

namespace Tests\Unit\Tax;

use App\Services\Tax\Protocol\TaxMoadianV11ServerInformationParser;
use Tests\TestCase;
use UnexpectedValueException;

class TaxMoadianV11ServerInformationParserTest extends TestCase
{
    public function test_it_selects_the_rsa_4096_public_key_marked_for_invoice_encryption(): void
    {
        $private = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 4096]);
        $this->assertNotFalse($private);
        $details = openssl_pkey_get_details($private);
        $publicKey = preg_replace('/-----BEGIN PUBLIC KEY-----|-----END PUBLIC KEY-----|\s+/', '', (string) $details['key']);

        $parsed = (new TaxMoadianV11ServerInformationParser())->parse([
            'result' => [
                'packetType' => 'SERVER_INFORMATION',
                'data' => [
                    'serverTime' => 1655184692934,
                    'publicKeys' => [
                        ['key' => $publicKey, 'id' => '11111111-1111-4111-8111-111111111111', 'algorithm' => 'RSA', 'purpose' => 1],
                        ['key' => 'not-used', 'id' => '22222222-2222-4222-8222-222222222222', 'algorithm' => 'RSA', 'purpose' => 2],
                    ],
                ],
            ],
        ]);

        $this->assertSame(1655184692934, $parsed['serverTime']);
        $this->assertSame('11111111-1111-4111-8111-111111111111', $parsed['encryptionKeyId']);
        $this->assertSame(4096, $parsed['keyBits']);
        $this->assertSame($publicKey, $parsed['publicKey']);
    }

    public function test_it_rejects_missing_or_ambiguous_encryption_keys_and_undersized_keys(): void
    {
        $parser = new TaxMoadianV11ServerInformationParser();

        try {
            $parser->parse(['result' => ['packetType' => 'SERVER_INFORMATION', 'data' => ['serverTime' => 1, 'publicKeys' => []]]]);
            $this->fail('Missing encryption key must be rejected.');
        } catch (UnexpectedValueException) {
            $this->assertTrue(true);
        }

        $private = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $this->assertNotFalse($private);
        $details = openssl_pkey_get_details($private);
        $publicKey = preg_replace('/-----BEGIN PUBLIC KEY-----|-----END PUBLIC KEY-----|\s+/', '', (string) $details['key']);

        $this->expectException(UnexpectedValueException::class);
        $parser->parse([
            'result' => [
                'packetType' => 'SERVER_INFORMATION',
                'data' => [
                    'serverTime' => 1,
                    'publicKeys' => [[
                        'key' => $publicKey,
                        'id' => '11111111-1111-4111-8111-111111111111',
                        'algorithm' => 'RSA',
                        'purpose' => 1,
                    ]],
                ],
            ],
        ]);
    }

    public function test_it_rejects_non_server_response_packets(): void
    {
        $this->expectException(UnexpectedValueException::class);

        (new TaxMoadianV11ServerInformationParser())->parse([
            'result' => ['packetType' => 'OTHER', 'data' => []],
        ]);
    }
}
