<?php

namespace App\\Ai\\Flame;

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
    private const REQUIRED_XP = [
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
    public static function options(): array
    {
        $options = [];

        foreach (self::FIGURES as $key => $figure) {
            $options[] = [
                'key' => $key,
                'name' => $figure['name'],
                'description' => $figure['description'],
                'requiredXp' => self::requiredXp($key),
            ];
        }

        return $options;
    }

    public static function requiredXp(string $figure): int
    {
        return self::REQUIRED_XP[$figure] ?? PHP_INT_MAX;
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::FIGURES);
    }
}
