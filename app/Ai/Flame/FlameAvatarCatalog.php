<?php

namespace App\Ai\Flame;

final class FlameAvatarCatalog
{
    /**
     * @var array<string, array{name: string, description: string}>
     */
    private const FIGURES = [
        'keeper' => [
            'name' => 'نگهبان',
            'description' => 'فرمی آرام با سر کوچک و بدنه‌ای پهن.',
        ],
        'visitor' => [
            'name' => 'همراه',
            'description' => 'چهره‌ای نرم و متعادل برای گفت‌وگو.',
        ],
        'sprout' => [
            'name' => 'جوانه',
            'description' => 'شخصیتی دوستانه با چهره‌ای برجسته‌تر.',
        ],
        'sentinel' => [
            'name' => 'دیده‌بان',
            'description' => 'ساختاری هندسی و استوار.',
        ],
        'lantern' => [
            'name' => 'فانوس',
            'description' => 'چهره‌ای جمع‌وجور با فرم ستونی.',
        ],
        'flame' => [
            'name' => 'شعله',
            'description' => 'شخصیت آشنای شعله با فرم پویا.',
        ],
        'warden' => [
            'name' => 'پاسدار',
            'description' => 'فرمی گنبدی با حضوری محکم.',
        ],
    ];

    /**
     * XP required to unlock each existing Visi figure.
     *
     * @var array<string, int>
     */
    private const LEVEL_REQUIREMENTS = [
        'keeper' => 'builder',
        'visitor' => 'builder',
        'sprout' => 'explorer',
        'sentinel' => 'entrepreneur',
        'lantern' => 'entrepreneur',
        'warden' => 'lenya_master',
    ];

    /**
     * Fallbacks keep unlocks predictable if an administrator temporarily
     * disables or renames a seeded level.
     *
     * @var array<string, int>
     */
    private const REQUIRED_XP_FALLBACKS = [
        'keeper' => 300,
        'visitor' => 300,
        'sprout' => 100,
        'sentinel' => 700,
        'lantern' => 700,
        'flame' => 0,
        'warden' => 1400,
    ];

    /**
     * @return list<array{key: string, name: string, description: string, requiredXp: int}>
     */
    public static function options(array $levels = []): array
    {
        $options = [];

        foreach (self::FIGURES as $key => $figure) {
            $options[] = [
                'key' => $key,
                'name' => $figure['name'],
                'description' => $figure['description'],
                'requiredXp' => self::requiredXp($key, $levels),
            ];
        }

        return $options;
    }

    /**
     * @param  list<array{key: string, minXp: int}>  $levels
     */
    public static function requiredXp(string $figure, array $levels = []): int
    {
        $levelKey = self::LEVEL_REQUIREMENTS[$figure] ?? null;

        if ($levelKey === null) {
            return $figure === 'flame' ? 0 : PHP_INT_MAX;
        }

        foreach ($levels as $level) {
            if (($level['key'] ?? null) === $levelKey) {
                return max(0, (int) $level['minXp']);
            }
        }

        return self::REQUIRED_XP_FALLBACKS[$figure] ?? PHP_INT_MAX;
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::FIGURES);
    }
}
