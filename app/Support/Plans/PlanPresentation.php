<?php

namespace App\Support\Plans;

use App\Models\Plan;

/**
 * Resolve canonical customer-facing copy by stable plan code.
 *
 * Marketing copy is kept separate from billing terms and quota definitions,
 * so it can be updated without rewriting an active customer's contract.
 */
final class PlanPresentation
{
    /**
     * @var array<string, array{name: string, tagline: string, description: string}>
     */
    private const CATALOG = [
        'personal' => [
            'name' => 'شخصی',
            'tagline' => 'فضای شخصی رایگان، همیشه در دسترس',
            'description' => 'فضای شخصی به‌صورت پیش‌فرض پس از ثبت‌نام فعال می‌شود؛ ثبت تراکنش و گردش مالی بدون سقف پلنی و همراه با ۳۰ درخواست اولیه Flame برای حساب، بدون بازنشانی دوره‌ای.',
        ],
        'business' => [
            'name' => 'کسب‌وکار',
            'tagline' => 'امور شخصی و یک کسب‌وکار، کنار هم',
            'description' => 'برای کسانی که علاوه بر امور شخصی، یک کسب‌وکار را هم مدیریت می‌کنند.',
        ],
        'growth' => [
            'name' => 'توسعه',
            'tagline' => 'برای مدیریت چند کسب‌وکار و رشد فعالیت‌ها',
            'description' => 'برای مدیریت چند کسب‌وکار در یک فضای حساب و توسعه مرحله‌به‌مرحله فعالیت‌ها.',
        ],
        'start' => [
            'name' => 'شروع',
            'tagline' => 'یک فضای کاری کامل برای شروع حرفه‌ای',
            'description' => 'یک فضای کسب‌وکاری، تا ۳ عضو و ۳ شعبه؛ همراه با همه نقش‌ها، گزارش‌های پیشرفته، اسناد و تراکنش‌های بدون سقف پلنی و Flame بدون محدودیت پلنی.',
        ],
        'growth_3' => [
            'name' => 'رشد',
            'tagline' => 'سه فضای کاری برای رشد هم‌زمان چند فعالیت',
            'description' => 'سه فضای کسب‌وکاری مستقل، تا ۱۰ عضو و ۵ شعبه در هر فضا؛ با همه ماژول‌های پایه، نقش‌ها و گزارش‌های پیشرفته، بدون سقف پلنی برای اسناد، تراکنش‌ها و Flame.',
        ],
        'professional' => [
            'name' => 'حرفه‌ای',
            'tagline' => 'مدیریت حرفه‌ای پنج فضای کاری در یک حساب',
            'description' => 'پنج فضای کسب‌وکاری، تا ۳۰ عضو و ۵ شعبه در هر فضا؛ همه ماژول‌های پایه، گزارش‌های پیشرفته و استفاده بدون سقف پلنی از اسناد، تراکنش‌ها و Flame.',
        ],
        'enterprise' => [
            'name' => 'سازمانی',
            'tagline' => 'راهکار اختصاصی متناسب با ساختار سازمان',
            'description' => 'راهکار اختصاصی برای سازمان‌ها و گروه‌های حسابداری؛ ظرفیت فضاهای کاری، اعضا، شعب، ماژول‌ها و خدمات بر اساس نیاز و توافق تنظیم می‌شود.',
        ],
    ];

    /**
     * @return array{name: string, tagline: string, description: string|null}
     */
    public static function resolve(Plan $plan): array
    {
        $fallback = self::CATALOG[$plan->code] ?? [];

        return [
            'name' => self::resolveField($plan->name, $fallback['name'] ?? null) ?? $plan->name,
            'tagline' => self::resolveField($plan->tagline, $fallback['tagline'] ?? null) ?? $plan->tagline,
            'description' => self::resolveField($plan->description, $fallback['description'] ?? null),
        ];
    }

    private static function resolveField(?string $value, ?string $fallback): ?string
    {
        if ($value !== null && $value !== '' && preg_match('/\\?{2,}/u', $value) !== 1) {
            return $value;
        }

        return $fallback ?? $value;
    }
}
