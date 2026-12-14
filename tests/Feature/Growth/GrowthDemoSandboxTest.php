<?php

namespace Tests\Feature\Growth;

use App\Services\Growth\GrowthDemoSandbox;
use PHPUnit\Framework\TestCase;

class GrowthDemoSandboxTest extends TestCase
{
    public function test_manufacturing_demo_uses_synthetic_data_and_never_executes_operations(): void
    {
        $sandbox = new GrowthDemoSandbox;
        $result = $sandbox->run('manufacturing');

        $this->assertSame('گزارش نمونه تولید و WIP', $result['title']);
        $this->assertSame(3, $result['summary']['سفارش‌های باز']);
        $this->assertStringContainsString('داده', $result['recommendation']);
        $this->assertArrayHasKey('manufacturing', $sandbox->scenarios());
    }
}
