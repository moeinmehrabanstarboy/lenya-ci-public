<?php

namespace Tests\Unit\Tax;

use App\Services\Tax\TaxIdentifierFingerprint;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TaxIdentifierFingerprintTest extends TestCase
{
    public function test_fingerprint_is_deterministic_within_a_workspace_and_isolated_between_workspaces(): void
    {
        config(['tax.self_tsp.identifier_hmac_key' => str_repeat('k', 32)]);
        $fingerprints = app(TaxIdentifierFingerprint::class);

        $first = $fingerprints->make('FM-SHARED-IDENTIFIER', 100, 200);

        $this->assertSame(
            $first,
            $fingerprints->make('FM-SHARED-IDENTIFIER', 100, 200),
        );
        $this->assertNotSame(
            $first,
            $fingerprints->make('FM-SHARED-IDENTIFIER', 101, 200),
        );
        $this->assertNotSame(
            $first,
            $fingerprints->make('FM-SHARED-IDENTIFIER', 100, 201),
        );
    }

    public function test_fingerprint_fails_closed_without_a_dedicated_hmac_secret(): void
    {
        config(['tax.self_tsp.identifier_hmac_key' => null]);

        $this->expectException(ValidationException::class);

        app(TaxIdentifierFingerprint::class)->make('FM-TEST', 100, 200);
    }
}
