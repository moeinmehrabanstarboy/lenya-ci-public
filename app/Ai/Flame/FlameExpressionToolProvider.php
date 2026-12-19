<?php

namespace App\Ai\Flame;

use App\Ai\Contracts\AiToolProvider;
use App\Models\User;

final class FlameExpressionToolProvider implements AiToolProvider
{
    public const TOOL_KEY = 'flame.express';

    /** @var array<int, string> */
    private const GESTURES = [
        'up-nod',
        'hard-nod',
        'soft-nod',
        'small-beat',
        'eye-lead',
        'body-lift',
        'reverse',
        'gap',
        'hold',
        'take',
        'shake',
        'tilt',
        'look-away',
        'glance',
        'lean-in',
    ];

    /** @param array<string, mixed> $trustedContext
     * @return array<int, array<string, mixed>>
     */
    public function definitions(array $trustedContext): array
    {
        $user = $trustedContext['user'] ?? null;

        if (! ($user instanceof User)) {
            return [];
        }

        return [[
            'key' => self::TOOL_KEY,
            'description' => 'Change only the transient on-screen Flame avatar expression. Use it when the assistant\'s visible feeling changes. It never performs or confirms a business operation, and it must not be used to claim that a task succeeded or failed.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'pleasure' => [
                        'type' => 'number',
                        'minimum' => -1,
                        'maximum' => 1,
                        'description' => 'Pleasure: -1 unhappy, 0 neutral, 1 happy.',
                    ],
                    'arousal' => [
                        'type' => 'number',
                        'minimum' => -1,
                        'maximum' => 1,
                        'description' => 'Arousal: -1 still, 0 settled, 1 excited.',
                    ],
                    'dominance' => [
                        'type' => 'number',
                        'minimum' => -1,
                        'maximum' => 1,
                        'description' => 'Dominance: -1 yielding, 0 balanced, 1 confident.',
                    ],
                    'hold' => [
                        'type' => 'number',
                        'minimum' => 0.3,
                        'maximum' => 60,
                        'description' => 'Optional duration in seconds. Omit it to keep the expression until the next expression.',
                    ],
                    'gesture' => [
                        'type' => 'string',
                        'enum' => self::GESTURES,
                        'description' => 'Optional small avatar gesture. Visi applies only gestures supported by the current activity.',
                    ],
                ],
                'required' => ['pleasure', 'arousal', 'dominance'],
                'additionalProperties' => false,
            ],
            'requires_approval' => false,
            'operation' => 'read',
        ]];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function preview(
        string $toolKey,
        array $arguments,
        array $trustedContext,
    ): array {
        if ($toolKey !== self::TOOL_KEY) {
            return ['expression' => null];
        }

        $expression = [];
        foreach (['pleasure', 'arousal', 'dominance'] as $axis) {
            $number = $this->finiteNumber($arguments[$axis] ?? null);

            if ($number === null) {
                return ['expression' => null];
            }

            $expression[$axis] = (float) max(-1, min(1, $number));
        }

        $hold = $this->finiteNumber($arguments['hold'] ?? null);
        if ($hold !== null) {
            $expression['hold'] = (float) max(0.3, min(60, $hold));
        }

        $gesture = $arguments['gesture'] ?? null;
        if (is_string($gesture)) {
            $gesture = strtolower(trim($gesture));
            $gesture = preg_replace('/[\s_]+/', '-', $gesture) ?? '';

            if (in_array($gesture, self::GESTURES, true)) {
                $expression['gesture'] = $gesture;
            }
        }

        return ['expression' => $expression];
    }

    private function finiteNumber(mixed $value): ?float
    {
        if (! is_int($value) && ! is_float($value) && ! (is_string($value) && is_numeric($value))) {
            return null;
        }

        $number = (float) $value;

        return is_finite($number) ? $number : null;
    }
}
