export const FLAME_AVATAR_OPTIONS = [
    {
        id: 'keeper',
        name: 'نگهبان',
        description: 'فرمی آرام با سر کوچک و بدنه‌ای پهن.',
    },
    {
        id: 'visitor',
        name: 'همراه',
        description: 'چهره‌ای نرم و متعادل برای گفت‌وگو.',
    },
    {
        id: 'sprout',
        name: 'جوانه',
        description: 'شخصیتی دوستانه با چهره‌ای برجسته‌تر.',
    },
    {
        id: 'sentinel',
        name: 'دیده‌بان',
        description: 'ساختاری هندسی و استوار.',
    },
    {
        id: 'lantern',
        name: 'فانوس',
        description: 'چهره‌ای جمع‌وجور با فرم ستونی.',
    },
    {
        id: 'flame',
        name: 'شعله',
        description: 'شخصیت آشنای شعله با فرم پویا.',
    },
    {
        id: 'warden',
        name: 'پاسدار',
        description: 'فرمی گنبدی با حضوری محکم.',
    },
] as const;

export type FlameAvatarFigure = (typeof FLAME_AVATAR_OPTIONS)[number]['id'];

export const DEFAULT_FLAME_AVATAR: FlameAvatarFigure = 'flame';

export function normalizeFlameAvatarFigure(value: unknown): FlameAvatarFigure {
    if (
        typeof value === 'string' &&
        FLAME_AVATAR_OPTIONS.some((option) => option.id === value)
    ) {
        return value as FlameAvatarFigure;
    }

    return DEFAULT_FLAME_AVATAR;
}
