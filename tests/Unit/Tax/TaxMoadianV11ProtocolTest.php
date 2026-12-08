<?php

namespace Tests\Unit\Tax;

use App\Services\Tax\Credentials\TaxCredentialKeyProvider;
use App\Services\Tax\Protocol\TaxMoadianV11Canonicalizer;
use App\Services\Tax\Protocol\TaxMoadianV11EndpointRegistry;
use App\Services\Tax\Protocol\TaxMoadianV11PayloadEncryptor;
use App\Services\Tax\Protocol\TaxMoadianV11RequestSigner;
use InvalidArgumentException;
use Tests\TestCase;

class TaxMoadianV11ProtocolTest extends TestCase
{
    public function test_canonicalizer_sorts_keys_and_escapes_hashes_and_empty_values(): void
    {
        $canonicalizer = new TaxMoadianV11Canonicalizer;

        $this->assertSame('one#two', $canonicalizer->normalize(['z' => 'two', 'a' => 'one']));
        $this->assertSame('##x##y', $canonicalizer->normalize(['z' => 'x#y', 'a' => null]));
        $this->assertSame('false#true', $canonicalizer->normalize(['second' => true, 'first' => false]));
    }

    public function test_canonicalizer_matches_the_official_english_collation_example(): void
    {
        $canonicalizer = new TaxMoadianV11Canonicalizer;

        $this->assertSame(
            'v1#v4#v5#v2',
            $canonicalizer->normalize([
                'k2' => 'v1',
                'k4' => 'v2',
                'k3' => [
                    'k1' => 'v4',
                    'K5' => 'v5',
                ],
            ]),
        );
    }

    public function test_canonicalizer_flattens_nested_objects_and_preserves_array_order(): void
    {
        $canonicalizer = new TaxMoadianV11Canonicalizer;

        $this->assertSame(
            'FIRST#SECOND',
            $canonicalizer->normalize([
                'body' => [
                    ['sstid' => 'FIRST'],
                    ['sstid' => 'SECOND'],
                ],
            ]),
        );
    }

    public function test_root_arrays_are_wrapped_as_packets_without_reordering_items(): void
    {
        $this->assertSame(
            'A#B',
            (new TaxMoadianV11Canonicalizer)->normalize([
                ['value' => 'A'],
                ['value' => 'B'],
            ]),
        );
    }

    public function test_canonicalizer_rejects_scalar_roots_and_duplicate_flattened_keys(): void
    {
        $canonicalizer = new TaxMoadianV11Canonicalizer;

        try {
            $canonicalizer->normalize('not-an-object');
            $this->fail('A scalar root must be rejected.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }

        try {
            $canonicalizer->normalize(['a.b' => 'one', 'a' => ['b' => 'two']]);
            $this->fail('Colliding flattened keys must be rejected.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }
    }

    public function test_endpoint_registry_resolves_documented_self_tsp_and_tsp_routes(): void
    {
        $registry = new TaxMoadianV11EndpointRegistry;

        $this->assertSame(
            'https://tp.tax.gov.ir/req/api/self-tsp/async/normal-enqueue',
            $registry->resolve('self-tsp', 'normal-enqueue', 'https://tp.tax.gov.ir/req/'),
        );
        $this->assertSame(
            'https://tp.tax.gov.ir/req/api/tsp/sync/GET_SERVER_INFORMATION',
            $registry->resolve('tsp', 'GET_SERVER_INFORMATION', 'https://tp.tax.gov.ir/req'),
        );
    }

    public function test_endpoint_registry_rejects_untrusted_hosts_and_unsupported_methods(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new TaxMoadianV11EndpointRegistry)->resolve('self-tsp', 'GET_TOKEN', 'https://example.com/req');
    }

    public function test_request_signer_uses_the_versioned_sha256_rsa_algorithm_and_canonical_message(): void
    {
        $provider = new class implements TaxCredentialKeyProvider
        {
            public string $algorithm = '';

            public string $message = '';

            public function driverName(): string
            {
                return 'unit-test';
            }

            public function isAvailable(): bool
            {
                return true;
            }

            public function assertKeyMatchesCertificate(string $keyReference, string $certificatePem): void {}

            public function sign(string $keyReference, string $algorithm, string $message): string
            {
                $this->algorithm = $algorithm;
                $this->message = $message;

                return base64_encode(hash('sha256', $message, true));
            }
        };

        $signer = new TaxMoadianV11RequestSigner($provider, new TaxMoadianV11Canonicalizer);
        $signature = $signer->signRequest(
            ['requestTraceId' => 'trace-1', 'timestamp' => '100'],
            ['time' => 1, 'packet' => ['packetType' => 'GET_TOKEN']],
            'kms:tax-signing-key',
        );

        $this->assertSame(TaxMoadianV11RequestSigner::ALGORITHM, $provider->algorithm);
        $this->assertSame('GET_TOKEN#trace-1#1#100', $provider->message);
        $this->assertSame(base64_encode(hash('sha256', $provider->message, true)), $signature);
    }

    public function test_historical_v11_guide_encryption_sample_decrypts_with_documented_parameters(): void
    {
        $key = hex2bin('4fda3c622e966e0839441401bbd3b8f191d4267bf5f19b40812a34b212fd3ed9');
        $iv = $key;
        $this->assertIsString($key);
        $this->assertSame(32, strlen($key));

        $cipherAndTag = base64_decode(implode('', [
            'rvdYiGRTya68VppDwli9cGf+dEAfo6g9Eu4hsyqQe4vwY17F2dQvXgvK6OBGa12fAJZgQYBiHNynU',
            'B/ZUoWKxI8+la8b/F4sfnM+z3BGZvt2tSapKaqIArWSCrP9Uwji2UlmHaY5wbDiGO0Uvtu36ZYh1r',
            'UYzPaRj6c4gRQNXmD8SzRt4I2k2jlXQKu1xI6d36xC/hD41TJ0hKeCNxPEa0H8qZ+LXlooByLtjKs',
            'Uq5lz68eTdl/PoMqqW0KUC+fB7CIhRvQsQv70/gMrxFK28oUp6md/ZUuEnZnDk1xfYFqA0cLcwp3k',
            'ItUPkHqPA0/EAGSiTAiQezIwhfuWDSEYOA0IwxVDsUJqC7l6CKyPSADABqLZJGEKexUddFZLR4vDI',
            '74O6perZRl7jntMg3VHvjXLwtSY9B9byJo93pHK/vKNI6E9g+DoSRJFB5OT3QQHA5aoAVG7Z55DQf',
            'iu2iR582Z8oQivMCy5iyMcAoXtwEA+ZfZS+Ufg7fzIONn0GwXoNF3YCdmbE3MtuJTwpHuOFrFZ6h+',
            '4Aw9OamREPsyYRx5OsoL4f/DyEOVH095MSduuLFd5+3RqOtFjhAXqaEPmVW+J5GSbgHDtrxvTqSTy',
            'q4Y5QffahT69eBGDxW1WytljlrQBR8XXNULG6qOIZ/uOEs4ptQiMj6CD6o7oqADPRsy7eN5aq2Ft8',
            'xUJFYV9xfz4CPkJla4K0i8ULwYD7BtyNRu8g+61PiC3Cl8KXJs43Ls5moqC5lzwjpETE6ZmtKt0J4',
            'jW7o7fKj2UJyE8lMFPTZx0k6mAmsc8yWL/Yb6pkqptT2Rgl4qU+zDKRsrjpJhYlpgGkB0Np/ClN2z',
            '6HkkiIgrs6ABTEGErNnj9hxm8NGo/6kTWgO8psnVFRfswzS6t6S+mGzMFNyHkyzX4JkhGdnx+SCFA',
            '+XFL/f6HQPen89u/8N4rZ9VkwOEdzvGcQbcXt2QaLrE9Eug/H5ejDZQ2CGFm1dVyq6wVD2Rx0r+A7',
            'neb7vZoFU+LvBhSxpFSURDBNk0GBAQh80oTlqGZ+hC0J3+Wpyy3D1UjKqauIcQV61G0fXAVxCr8Fp',
            'BT8aGQhwIGhBvPWdFfeHwLSUf4wSifz+4/J1+ZveQ0dwmtKusnuLEO5VeL38ulDTFaZ9BjaEAUn6h',
            'nbNQbSdvmyq+lS9fQWz/hgaxuKUrSVBjEDUQTwn07LdLhTx55u7pp9IKfjifz420JyuKXV9kpMVL5',
            'FttgwJglp5tQHg/MKIMhG8/D+p2Ax/X/uuXVKXxPPJ2EYQgtadTj6E+PzoofBtIiSsWJskcVaj3Ci',
            'T4toLBzmXjB3TKIWc+RhN410dePAYTLhiwT0Y/cTgMN5Nr2Stst6iTsnLsNvwugYc7owegV7GzFfU',
            'D5O1ZReN7DPdELoLzwO2Viv6UpePwcLJ/ipTo6X9jqb9xqdDhpRvU6fCURof5H5v1fiXj48pRLLWC',
            'VAa9bCvbx07Q+w8ixpDpql65L3frOlW2M7bpQBhxlI8qy8qkxGb9ChXIYavUz',
        ]), true);

        $this->assertIsString($cipherAndTag);
        $this->assertGreaterThan(16, strlen($cipherAndTag));

        $tag = substr($cipherAndTag, -16);
        $ciphertext = substr($cipherAndTag, 0, -16);
        $xoredPayload = openssl_decrypt(
            $ciphertext,
            'aes-256-gcm',
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',
        );

        $this->assertIsString($xoredPayload);

        $payload = $this->xorWithRepeatedKey($xoredPayload, $key);
        $invoice = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('A111220E1B9155CB1F18C7', $invoice['header']['taxid']);
        $this->assertSame('1665490063785', $invoice['header']['indatim']);
        $this->assertSame('1254219865985', $invoice['body'][0]['sstid']);
        $this->assertSame('روغن بهران', $invoice['body'][0]['sstt']);
        $this->assertSame('6037991785693265', $invoice['payments'][0]['pcn']);
    }

    public function test_invoice_payload_is_encrypted_and_symmetric_key_is_wrapped_with_rsa_oaep_sha256(): void
    {
        $privateKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 4096]);
        $this->assertNotFalse($privateKey);

        $keyDetails = openssl_pkey_get_details($privateKey);
        $this->assertIsArray($keyDetails);
        $this->assertSame(4096, $keyDetails['bits']);

        $invoiceJson = '{"header":{"taxid":"TEST-TAX-ID"},"body":[{"sstid":"ITEM-1"}]}';
        $envelope = (new TaxMoadianV11PayloadEncryptor)->encrypt(
            $invoiceJson,
            (string) $keyDetails['key'],
            'server-encryption-key-id',
        );

        $this->assertSame('server-encryption-key-id', $envelope['encryptionKeyId']);
        $this->assertNotSame($invoiceJson, $envelope['data']);
        $this->assertSame(64, strlen($envelope['iv']));
        $this->assertNotSame('', $envelope['symmetricKey']);

        $wrappedKey = base64_decode($envelope['symmetricKey'], true);
        $this->assertIsString($wrappedKey);
        $this->assertSame(512, strlen($wrappedKey));
        $this->assertTrue(openssl_private_decrypt($wrappedKey, $encodedMessage, $privateKey, OPENSSL_NO_PADDING));
        // OpenSSL may omit the leading zero octet from a raw RSA result.
        $encodedMessage = str_pad($encodedMessage, 512, "\0", STR_PAD_LEFT);

        $aesKey = $this->decodeOaepSha256($encodedMessage);
        $this->assertSame(32, strlen($aesKey));

        $iv = hex2bin($envelope['iv']);
        $cipherAndTag = base64_decode($envelope['data'], true);
        $this->assertIsString($iv);
        $this->assertIsString($cipherAndTag);
        $this->assertGreaterThan(16, strlen($cipherAndTag));

        $tag = substr($cipherAndTag, -16);
        $ciphertext = substr($cipherAndTag, 0, -16);
        $xored = openssl_decrypt($ciphertext, 'aes-256-gcm', $aesKey, OPENSSL_RAW_DATA, $iv, $tag, '');
        $this->assertIsString($xored);
        $this->assertSame($invoiceJson, $this->xorWithRepeatedKey($xored, $aesKey));
    }

    public function test_invoice_encryption_uses_fresh_random_key_and_iv_for_each_packet(): void
    {
        $privateKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 4096]);
        $keyDetails = openssl_pkey_get_details($privateKey);
        $encryptor = new TaxMoadianV11PayloadEncryptor;

        $first = $encryptor->encrypt('{"header":{"taxid":"ONE"}}', (string) $keyDetails['key'], 'key-1');
        $second = $encryptor->encrypt('{"header":{"taxid":"ONE"}}', (string) $keyDetails['key'], 'key-1');

        $this->assertNotSame($first['iv'], $second['iv']);
        $this->assertNotSame($first['symmetricKey'], $second['symmetricKey']);
        $this->assertNotSame($first['data'], $second['data']);
    }

    public function test_invoice_encryption_rejects_2048_bit_server_keys(): void
    {
        $privateKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $keyDetails = openssl_pkey_get_details($privateKey);

        $this->expectException(InvalidArgumentException::class);

        (new TaxMoadianV11PayloadEncryptor)->encrypt(
            '{"header":{"taxid":"TEST"}}',
            (string) $keyDetails['key'],
            'key-1',
        );
    }

    private function decodeOaepSha256(string $encodedMessage): string
    {
        $hashLength = 32;
        $maskedSeed = substr($encodedMessage, 1, $hashLength);
        $maskedDataBlock = substr($encodedMessage, 1 + $hashLength);
        $seed = $maskedSeed ^ $this->mgf1($maskedDataBlock, $hashLength);
        $dataBlock = $maskedDataBlock ^ $this->mgf1($seed, strlen($maskedDataBlock));

        $this->assertSame(hash('sha256', '', true), substr($dataBlock, 0, $hashLength));
        $separator = strpos($dataBlock, "\x01", $hashLength);
        $this->assertNotFalse($separator);
        $this->assertSame(str_repeat("\0", $separator - $hashLength), substr($dataBlock, $hashLength, $separator - $hashLength));

        return substr($dataBlock, $separator + 1);
    }

    private function mgf1(string $seed, int $length): string
    {
        $mask = '';

        for ($counter = 0; strlen($mask) < $length; $counter++) {
            $mask .= hash('sha256', $seed.pack('N', $counter), true);
        }

        return substr($mask, 0, $length);
    }

    private function xorWithRepeatedKey(string $payload, string $key): string
    {
        $output = '';

        for ($offset = 0; $offset < strlen($payload); $offset += strlen($key)) {
            $block = substr($payload, $offset, strlen($key));
            $output .= $block ^ substr($key, 0, strlen($block));
        }

        return $output;
    }
}
