<?php

namespace App\Support\Plans;

use App\Models\Plan;

/**
 * Resolve user-facing plan copy without mutating protected plan definitions.
 *
 * The code-keyed catalog mirrors the canonical plan definitions created by
 * the original plans migration. It is only used when persisted display text
 * is missing or contains repeated replacement question marks from a prior encoding failure.
 */
final class PlanPresentation
{
    /**
     * @var array<string, array{name: string, tagline: string, description: string}>
     */
    private const CATALOG = [
        'personal' => [
            'name' => 'شخصی',
            'tagline' => 'شروعی ساده برای نظم مالی',
            'description' => 'برای مدیریت امور مالی شخصی، بدون پیچیدگی ابزارهای کسب‌وکار.',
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
            'tagline' => 'برای راه‌اندازی اولین فضای کسب‌وکار',
            'description' => 'یک فضای کسب‌وکاری از هر خانواده فعالیت، در کنار فضای شخصی رایگان و دائمی.',
        ],
        'growth_3' => [
            'name' => 'رشد',
            'tagline' => 'برای مدیریت چند فعالیت در یک حساب',
            'description' => 'سه فضای کسب‌وکاری با امکان ترکیب فعالیت‌های تجاری، صنعتی و پیمانکاری.',
        ],
        'professional' => [
            'name' => 'حرفه‌ای',
            'tagline' => 'برای مجموعه‌های در حال توسعه',
            'description' => 'ده فضای کسب‌وکاری با سهمیه مشترک میان خانواده‌های فعالیت.',
        ],
        'enterprise' => [
            'name' => 'سازمانی',
            'tagline' => 'ظرفیت متناسب با ساختار مجموعه',
            'description' => 'ظرفیت فضای کسب‌وکاری و شرایط تجاری پس از توافق و پیکربندی مدیریت سیستم تعیین می‌شود.',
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
