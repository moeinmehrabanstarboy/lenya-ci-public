<?php

namespace App\Services\Growth;

class GrowthLandingPageSeoAnalyzer
{
    /**
     * @param  array<string, mixed>  $snapshot
     * @param  array<int, string>  $otherEffectiveTitles
     * @param  array<int, string|null>  $mediaAltTexts
     * @return array{score: int, checks: array<int, array{key: string, label: string, status: string, message: string, value: string|int|null}>, notice: string}
     */
    public function analyze(array $snapshot, array $otherEffectiveTitles = [], array $mediaAltTexts = []): array
    {
        $title = trim((string) ($snapshot['title'] ?? ''));
        $metaTitle = trim((string) ($snapshot['meta_title'] ?? ''));
        $effectiveTitle = $metaTitle !== '' ? $metaTitle : $title;
        $description = trim((string) ($snapshot['meta_description'] ?? ''));
        $sections = is_array($snapshot['sections'] ?? null) ? $snapshot['sections'] : [];

        $normalizedTitle = $this->normalize($effectiveTitle);
        $hasDuplicateTitle = $normalizedTitle !== ''
            && collect($otherEffectiveTitles)->contains(
                fn (string $otherTitle): bool => $this->normalize($otherTitle) === $normalizedTitle,
            );

        $hasSectionHeading = collect($sections)->contains(
            fn ($section): bool => is_array($section) && trim((string) ($section['title'] ?? '')) !== '',
        );
        $checks = [
            [
                'key' => 'custom_meta_title',
                'label' => 'عنوان اختصاصی سئو',
                'status' => $metaTitle === '' ? 'warning' : 'good',
                'message' => $metaTitle === ''
                    ? 'عنوان صفحه به‌عنوان جایگزین استفاده می‌شود؛ عنوان اختصاصی متناسب با مخاطب بنویسید.'
                    : 'عنوان اختصاصی برای صفحه ثبت شده است.',
                'value' => $metaTitle === '' ? 'جایگزین عنوان صفحه' : $metaTitle,
            ],
            $this->lengthCheck('meta_title_length', 'طول عنوان سئو', $effectiveTitle, 30, 60, 25, 70),
            $this->descriptionCheck($description),
            [
                'key' => 'meta_title_unique',
                'label' => 'یکتایی عنوان سئو',
                'status' => $hasDuplicateTitle ? 'attention' : 'good',
                'message' => $hasDuplicateTitle
                    ? 'عنوان مؤثر با عنوان یک صفحه دیگر تکراری است؛ عنوانی متمایز انتخاب کنید.'
                    : 'عنوان مؤثر با عنوان صفحات دیگر تکرار نشده است.',
                'value' => $effectiveTitle,
            ],
            [
                'key' => 'section_headings',
                'label' => 'تیترگذاری بخش‌ها',
                'status' => $hasSectionHeading ? 'good' : 'attention',
                'message' => $hasSectionHeading
                    ? 'حداقل یک تیتر برای بخش‌های محتوا ثبت شده است.'
                    : 'برای بخش‌های محتوا تیتر توصیفی ثبت نشده است.',
                'value' => collect($sections)->filter(
                    fn ($section): bool => is_array($section) && trim((string) ($section['title'] ?? '')) !== '',
                )->count(),
            ],
            $this->imageAltCheck($sections, $mediaAltTexts),
        ];

        $scoredChecks = collect($checks)->reject(
            fn (array $check): bool => $check['status'] === 'not_applicable',
        );
        $score = $scoredChecks->isEmpty()
            ? 0
            : (int) round($scoredChecks->sum(fn (array $check): int => match ($check['status']) {
                'good' => 100,
                'warning' => 50,
                default => 0,
            }) / $scoredChecks->count());

        return [
            'score' => $score,
            'checks' => $checks,
            'notice' => 'این امتیاز یک چک‌لیست تحریریه‌ای داخلی است؛ معیار رسمی موتور جست‌وجو یا تضمین رتبه نیست و مانع ذخیره یا انتشار محتوا نمی‌شود.',
        ];
    }

    /**
     * @return array{key: string, label: string, status: string, message: string, value: string|int|null}
     */
    private function lengthCheck(string $key, string $label, string $value, int $idealMin, int $idealMax, int $attentionMin, int $attentionMax): array
    {
        $length = mb_strlen($value, 'UTF-8');
        $status = $length >= $idealMin && $length <= $idealMax
            ? 'good'
            : ($length >= $attentionMin && $length <= $attentionMax ? 'warning' : 'attention');

        return [
            'key' => $key,
            'label' => $label,
            'status' => $status,
            'message' => $status === 'good'
                ? 'طول متن در بازه پیشنهادی این چک‌لیست است.'
                : 'طول متن را بازبینی کنید؛ این بازه فقط یک راهنمای داخلی و غیرالزامی است.',
            'value' => $length.' نویسه',
        ];
    }

    /**
     * @return array{key: string, label: string, status: string, message: string, value: string|int|null}
     */
    private function descriptionCheck(string $description): array
    {
        $length = mb_strlen($description, 'UTF-8');
        $status = $length === 0
            ? 'attention'
            : ($length >= 70 && $length <= 160
                ? 'good'
                : ($length >= 50 && $length <= 200 ? 'warning' : 'attention'));

        return [
            'key' => 'meta_description_length',
            'label' => 'توضیح متا',
            'status' => $status,
            'message' => $length === 0
                ? 'توضیح متا ثبت نشده است.'
                : ($status === 'good'
                    ? 'طول توضیح در بازه پیشنهادی این چک‌لیست است.'
                    : 'توضیح را از نظر اختصار، خوانایی و انتقال پیشنهاد اصلی بازبینی کنید.'),
            'value' => $length === 0 ? 'ثبت نشده' : $length.' نویسه',
        ];
    }

    /**
     * @param  array<int, mixed>  $sections
     * @param  array<int, string|null>  $mediaAltTexts
     * @return array{key: string, label: string, status: string, message: string, value: string|int|null}
     */
    private function imageAltCheck(array $sections, array $mediaAltTexts): array
    {
        $mediaIds = collect($sections)
            ->filter(fn ($section): bool => is_array($section))
            ->pluck('media_asset_id')
            ->filter(fn ($id): bool => is_numeric($id) && (int) $id > 0)
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();

        if ($mediaIds->isEmpty()) {
            return [
                'key' => 'image_alt_text',
                'label' => 'متن جایگزین تصاویر',
                'status' => 'not_applicable',
                'message' => 'تصویری به بخش‌های این نسخه متصل نشده است.',
                'value' => 'بدون تصویر',
            ];
        }

        $withAlt = $mediaIds->filter(
            fn (int $id): bool => trim((string) ($mediaAltTexts[$id] ?? '')) !== '',
        )->count();
        $status = $withAlt === $mediaIds->count()
            ? 'good'
            : ($withAlt > 0 ? 'warning' : 'attention');

        return [
            'key' => 'image_alt_text',
            'label' => 'متن جایگزین تصاویر',
            'status' => $status,
            'message' => $status === 'good'
                ? 'برای همه تصاویر متصل، متن جایگزین ثبت شده است.'
                : 'برای تصاویر بدون متن جایگزین، توضیح کوتاه و معنادار ثبت کنید.',
            'value' => $withAlt.' از '.$mediaIds->count().' تصویر',
        ];
    }

    private function normalize(string $value): string
    {
        $normalized = preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);

        return mb_strtolower($normalized, 'UTF-8');
    }
}
