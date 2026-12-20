<?php

namespace Tests\Unit\Ai;

use App\Ai\Flame\FlameExpressionToolProvider;
use App\Models\User;
use Tests\TestCase;

class FlameExpressionToolProviderTest extends TestCase
{
    public function test_it_registers_a_read_only_visual_tool_without_business_approval(): void
    {
        $provider = new FlameExpressionToolProvider;
        $definitions = $provider->definitions(['user' => new User]);

        $this->assertCount(1, $definitions);
        $this->assertSame(
            FlameExpressionToolProvider::TOOL_KEY,
            $definitions[0]['key'],
        );
        $this->assertSame('read', $definitions[0]['operation']);
        $this->assertFalse($definitions[0]['requires_approval']);
        $this->assertSame(
            ['pleasure', 'arousal', 'dominance'],
            $definitions[0]['parameters']['required'],
        );
        $this->assertFalse($definitions[0]['parameters']['additionalProperties']);

        $properties = $definitions[0]['parameters']['properties'];
        foreach (['pleasure', 'arousal', 'dominance'] as $axis) {
            $this->assertSame(-1, $properties[$axis]['minimum']);
            $this->assertSame(1, $properties[$axis]['maximum']);
        }

        $this->assertSame([], $provider->definitions([]));
    }

    public function test_preview_clamps_axes_and_hold_and_accepts_only_known_gestures(): void
    {
        $provider = new FlameExpressionToolProvider;
        $preview = $provider->preview(
            FlameExpressionToolProvider::TOOL_KEY,
            [
                'pleasure' => 1.8,
                'arousal' => -0.5,
                'dominance' => 0.25,
                'hold' => 90,
                'gesture' => 'soft_nod',
                'unexpected' => 'ignored',
            ],
            [],
        );

        $this->assertSame([
            'pleasure' => 1.0,
            'arousal' => -0.5,
            'dominance' => 0.25,
            'hold' => 60.0,
            'gesture' => 'soft-nod',
        ], $preview['expression']);
        $this->assertArrayNotHasKey('unexpected', $preview['expression']);
    }

    public function test_invalid_required_axes_are_a_safe_no_op(): void
    {
        $provider = new FlameExpressionToolProvider;

        $this->assertNull($provider->preview(
            FlameExpressionToolProvider::TOOL_KEY,
            [
                'pleasure' => NAN,
                'arousal' => 0,
                'dominance' => 0,
            ],
            [],
        )['expression']);
    }

    public function test_unknown_gesture_is_dropped_without_rejecting_the_feeling(): void
    {
        $provider = new FlameExpressionToolProvider;
        $preview = $provider->preview(
            FlameExpressionToolProvider::TOOL_KEY,
            [
                'pleasure' => 0.7,
                'arousal' => 0.2,
                'dominance' => 0.1,
                'gesture' => 'delete-workspace',
            ],
            [],
        );

        $this->assertSame(
            ['pleasure' => 0.7, 'arousal' => 0.2, 'dominance' => 0.1],
            $preview['expression'],
        );
    }
}
