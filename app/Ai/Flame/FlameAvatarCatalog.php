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
     * @return list<array{key: string, name: string, description: string}>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::FIGURES as $key => $figure) {
            $options[] = [
                'key' => $key,
                'name' => $figure['name'],
                'description' => $figure['description'],
            ];
        }

        return $options;
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::FIGURES);
    }
}
