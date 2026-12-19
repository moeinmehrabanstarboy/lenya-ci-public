<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Refresh only the known built-in marketing copy.
     *
     * Administrator-authored copy is preserved: each field is changed only
     * when it still equals the legacy default from the original catalog.
     * Billing terms, entitlements and active subscriptions are not modified.
     */
    public function up(): void
    {
        $copy = [
            'personal' => [
                'tagline' => [
                    'before' => 'شروعی ساده برای نظم مالی',
                    'after' => 'فضای شخصی رایگان، همیشه در دسترس',
                ],
                'description' => [
                    'before' => 'برای مدیریت امور مالی شخصی، بدون پیچیدگی ابزارهای کسب‌وکار.',
                    'after' => 'فضای شخصی به‌صورت پیش‌فرض پس از ثبت‌نام فعال می‌شود؛ ثبت تراکنش و گردش مالی بدون سقف پلنی و همراه با ۳۰ درخواست اولیه Flame برای حساب، بدون بازنشانی دوره‌ای.',
                ],
            ],
            'start' => [
                'tagline' => [
                    'before' => 'برای راه‌اندازی اولین فضای کسب‌وکار',
                    'after' => 'یک فضای کاری کامل برای شروع حرفه‌ای',
                ],
                'description' => [
                    'before' => 'یک فضای کسب‌وکاری از هر خانواده فعالیت، در کنار فضای شخصی رایگان و دائمی.',
                    'after' => 'یک فضای کسب‌وکاری، تا ۳ عضو و ۳ شعبه؛ همراه با همه نقش‌ها، گزارش‌های پیشرفته، اسناد و تراکنش‌های بدون سقف پلنی و Flame بدون محدودیت پلنی.',
                ],
            ],
            'growth_3' => [
                'tagline' => [
                    'before' => 'برای مدیریت چند فعالیت در یک حساب',
                    'after' => 'سه فضای کاری برای رشد هم‌زمان چند فعالیت',
                ],
                'description' => [
                    'before' => 'سه فضای کسب‌وکاری با امکان ترکیب فعالیت‌های تجاری، صنعتی و پیمانکاری.',
                    'after' => 'سه فضای کسب‌وکاری مستقل، تا ۱۰ عضو و ۵ شعبه در هر فضا؛ با همه ماژول‌های پایه، نقش‌ها و گزارش‌های پیشرفته، بدون سقف پلنی برای اسناد، تراکنش‌ها و Flame.',
                ],
            ],
            'professional' => [
                'tagline' => [
                    'before' => 'برای مجموعه‌های در حال توسعه',
                    'after' => 'مدیریت حرفه‌ای پنج فضای کاری در یک حساب',
                ],
                'description' => [
                    'before' => 'ده فضای کسب‌وکاری با سهمیه مشترک میان خانواده‌های فعالیت.',
                    'after' => 'پنج فضای کسب‌وکاری، تا ۳۰ عضو و ۵ شعبه در هر فضا؛ همه ماژول‌های پایه، گزارش‌های پیشرفته و استفاده بدون سقف پلنی از اسناد، تراکنش‌ها و Flame.',
                ],
            ],
            'enterprise' => [
                'tagline' => [
                    'before' => 'ظرفیت متناسب با ساختار مجموعه',
                    'after' => 'راهکار اختصاصی متناسب با ساختار سازمان',
                ],
                'description' => [
                    'before' => 'ظرفیت فضای کسب‌وکاری و شرایط تجاری پس از توافق و پیکربندی مدیریت سیستم تعیین می‌شود.',
                    'after' => 'راهکار اختصاصی برای سازمان‌ها و گروه‌های حسابداری؛ ظرفیت فضاهای کاری، اعضا، شعب، ماژول‌ها و خدمات بر اساس نیاز و توافق تنظیم می‌شود.',
                ],
            ],
        ];

        $now = now();

        foreach ($copy as $code => $fields) {
            foreach ($fields as $field => $values) {
                DB::table('plans')
                    ->where('code', $code)
                    ->where($field, $values['before'])
                    ->update([
                        $field => $values['after'],
                        'updated_at' => $now,
                    ]);
            }
        }
    }

    /**
     * Do not revert marketing copy: an administrator may have customized it
     * after this migration was applied.
     */
    public function down(): void
    {
        // Intentionally no-op to preserve subsequent administrator edits.
    }
};
