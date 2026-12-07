<?php

namespace Tests\Unit\Tax;

use App\Services\Tax\Protocol\TaxMoadianV11TokenResponseParser;
use Tests\TestCase;
use UnexpectedValueException;

class TaxMoadianV11TokenResponseParserTest extends TestCase
{
    public function test_it_uses_the_earlier_of_jwt_expiry_and_absolute_millisecond_expiry(): void
    {
        $now = 1_700_000_000;
        $jwtExpiry = $now + 7200;
        $token = $this->token(['exp' => $jwtExpiry]);

        $parsed = (new TaxMoadianV11TokenResponseParser())->parse([
            'result' => ['packetType' => 'TOKEN_RESULT', 'data' => [
                'token' => $token,
                'expiresIn' => ($jwtExpiry + 300) * 1000,
            ]],
        ], $now);

        $this->assertSame($token, $parsed['token']);
        $this->assertSame($jwtExpiry, $parsed['expiresAt']);
    }

    public function test_it_supports_a_relative_expiry_and_never_extends_beyond_jwt_exp(): void
    {
        $now = 1_700_000_000;
        $jwtExpiry = $now + 1800;
        $token = $this->token(['exp' => $jwtExpiry]);

        $parsed = (new TaxMoadianV11TokenResponseParser())->parse([
            'result' => ['packetType' => 'TOKEN_RESULT', 'data' => [
                'token' => $token,
                'expiresIn' => 600,
            ]],
        ], $now);

        $this->assertSame($now + 600, $parsed['expiresAt']);
    }

    public function test_it_rejects_expired_or_malformed_tokens(): void
    {
        $parser = new TaxMoadianV11TokenResponseParser();

        foreach ([
            ['packetType' => 'OTHER', 'data' => ['token' => $this->token(['exp' => 1]), 'expiresIn' => 100]],
            ['packetType' => 'TOKEN_RESULT', 'data' => ['token' => 'not-a-jwt', 'expiresIn' => 100]],
            ['packetType' => 'TOKEN_RESULT', 'data' => ['token' => $this->token(['exp' => 1]), 'expiresIn' => 100]],
            ['packetType' => 'TOKEN_RESULT', 'data' => ['token' => $this->token(['exp' => 'bad']), 'expiresIn' => 100]],
        ] as $result) {
            try {
                $parser->parse(['result' => $result], 1_700_000_000);
                $this->fail('Invalid token response must be rejected.');
            } catch (UnexpectedValueException) {
                $this->assertTrue(true);
            }
        }
    }

    private function token(array $claims): string
    {
        $encode = static fn (array $value): string => rtrim(
            strtr(base64_encode(json_encode($value, JSON_THROW_ON_ERROR)), '+/', '-_'),
            '=',
        );

        return $encode(['alg' => 'HS512']).'.'.$encode($claims).'.'.base64_encode('signature');
    }
}
