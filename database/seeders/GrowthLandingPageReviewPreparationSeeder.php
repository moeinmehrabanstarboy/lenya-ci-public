<?php

namespace Database\Seeders;

use App\Models\Growth\GrowthAuditLog;
use App\Models\Growth\GrowthContentVersion;
use App\Models\Growth\GrowthLandingPage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class GrowthLandingPageReviewPreparationSeeder extends Seeder
{
    private const PAGE_SLUGS = [
        'retail',
        'restaurant',
        'manufacturing',
        'hospitality',
        'gaming',
        'services',
        'enterprise',
        'finance',
        'personal',
        'ai-automation',
    ];

    public function run(): void
    {
        $pages = GrowthLandingPage::query()
            ->whereIn('slug', self::PAGE_SLUGS)
            ->get()
            ->keyBy('slug');

        $missing = array_values(array_diff(self::PAGE_SLUGS, $pages->keys()->all()));

        if ($missing !== []) {
            throw new \RuntimeException(
                'صفحات اولیه برای آماده‌سازی بازبینی پیدا نشدند: '.implode(', ', $missing),
            );
        }

        $prepared = 0;
        $skipped = 0;

        DB::transaction(function () use (&$prepared, &$skipped): void {
            foreach (self::PAGE_SLUGS as $slug) {
                $page = GrowthLandingPage::query()
                    ->where('slug', $slug)
                    ->lockForUpdate()
                    ->firstOrFail();

                // Never create a new review draft over a published page or an existing editorial history.
                if ($page->status !== 'draft' || $page->published_at !== null || $page->versions()->exists()) {
                    $skipped++;

                    continue;
                }

                $this->assertReviewReady($page);

                $versionNumber = ((int) $page->versions()->max('version_number')) + 1;
                $version = $page->versions()->create([
                    'version_number' => $versionNumber,
                    'snapshot' => [
                        'title' => $page->title,
                        'meta_title' => $page->meta_title,
                        'meta_description' => $page->meta_description,
                        'sections' => $page->sections,
                        // This is the requested publication state, not the live page state.
                        // The live page remains a draft until an independent reviewer approves it.
                        'status' => 'published',
                        'published_at' => null,
                    ],
                    // The content originated in the project seeder, not from an authenticated editor.
                    'editor_id' => null,
                    'review_status' => 'draft',
                    'change_note' => 'نسخه اولیه محتوای راهکار؛ آماده ارسال برای بازبینی مستقل. انتشار فقط پس از تأیید مدیر دوم.',
                ]);

                GrowthAuditLog::query()->create([
                    'actor_id' => null,
                    'action' => 'content.initial_review_version_prepared',
                    'subject_type' => GrowthContentVersion::class,
                    'subject_id' => $version->id,
                    'before' => [
                        'page_status' => $page->status,
                        'version_count' => 0,
                    ],
                    'after' => [
                        'version_number' => $versionNumber,
                        'review_status' => 'draft',
                        'intended_status' => 'published',
                        'editor_id' => null,
                    ],
                    'created_at' => now(),
                ]);

                $prepared++;
            }
        });

        $this->command?->info('Growth review drafts prepared: '.$prepared.'; safely skipped: '.$skipped.'.');
    }

    private function assertReviewReady(GrowthLandingPage $page): void
    {
        if (
            ! filled($page->title)
            || mb_strlen($page->title) > 180
            || ! filled($page->meta_title)
            || mb_strlen($page->meta_title) > 180
            || ! filled($page->meta_description)
            || mb_strlen($page->meta_description) > 320
        ) {
            throw new \RuntimeException('اطلاعات عنوان یا SEO صفحه '.$page->slug.' کامل یا معتبر نیست.');
        }

        if (
            ! is_array($page->sections)
            || count($page->sections) !== 6
        ) {
            throw new \RuntimeException('صفحه '.$page->slug.' باید دقیقاً شش بخش محتوایی معتبر داشته باشد.');
        }

        foreach ($page->sections as $sectionIndex => $section) {
            if (
                ! is_array($section)
                || ! filled($section['title'] ?? null)
                || mb_strlen((string) $section['title']) > 240
                || ! filled($section['body'] ?? null)
                || mb_strlen((string) $section['body']) > 5000
            ) {
                throw new \RuntimeException(
                    'بخش '.($sectionIndex + 1).' صفحه '.$page->slug.' عنوان یا متن معتبر ندارد.',
                );
            }

            $items = $section['items'] ?? [];

            if (! is_array($items) || count($items) > 12) {
                throw new \RuntimeException('فهرست آیتم‌های بخش '.($sectionIndex + 1).' صفحه '.$page->slug.' معتبر نیست.');
            }

            foreach ($items as $itemIndex => $item) {
                if (
                    ! is_array($item)
                    || ! filled($item['title'] ?? null)
                    || mb_strlen((string) $item['title']) > 180
                    || ! filled($item['body'] ?? null)
                    || mb_strlen((string) $item['body']) > 1000
                ) {
                    throw new \RuntimeException(
                        'آیتم '.($itemIndex + 1).' از بخش '.($sectionIndex + 1).' صفحه '.$page->slug.' معتبر نیست.',
                    );
                }
            }
        }

        $activeIndustry = DB::table('growth_industries')
            ->where('id', $page->industry_id)
            ->where('status', 'active')
            ->exists();

        if (! $activeIndustry) {
            throw new \RuntimeException('صنعت فعال صفحه '.$page->slug.' پیدا نشد.');
        }
    }
}
