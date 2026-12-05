<?php

namespace Tests;

use App\Support\Financial\DecimalAmount;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Backend feature tests assert HTTP/Inertia contracts, not built asset manifests.
        $this->withoutVite();
    }

    protected function assertDecimalSame(string $expected, string|int|float|null $actual): void
    {
        $this->assertSame($expected, DecimalAmount::format($actual));
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
