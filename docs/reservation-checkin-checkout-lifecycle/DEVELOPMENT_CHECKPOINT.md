# Checkpoint — David / Guest Reservation to Checkout Lifecycle

**به‌روزرسانی:** 2026-12-16 23:10 UTC (نتایج CI نهایی هنوز در انتظارند)  
**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Work branch:** `feature/reservation-checkin-checkout-lifecycle`  
**Base branch:** `development`  
**Branch HEAD:** `4bf2d95b2f7df4ae252191ab0b907d7a3a841776`  
**Base / merge-base SHA:** `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`  
**Current development HEAD:** `e83adac55c9f29788949b6dc11d39f3e59a690e9`  
**Current main HEAD:** `6f878f5185a94fc7e0757593202f8948fccdd7bd`

## Governance
- تمام تغییرات این مأموریت فقط روی شاخه اختصاصی فوق انجام می‌شوند.
- `main` و `development` مستقیماً تغییر نکرده‌اند؛ PR یا merge مجاز نشده است.
- force-push، reset، rebase و حذف شاخه ممنوع است.
- سوابق مهمان، رزرو، اقامت، فاکتور، پرداخت، refund، audit و ledger حفظ می‌شوند.

## معماری و فایل‌های اصلی
- Backend: `app/Services/Hospitality/HospitalityService.php`
- Controller: `app/Http/Controllers/Workspaces/HospitalityController.php`
- Routes: `routes/hospitality.php` و `routes/console.php`
- UI: `resources/js/pages/verticals/hospitality/live/index.tsx`
- Migration: `database/migrations/2026_12_16_230000_add_hospitality_lifecycle_audit_and_time.php`
- Notification: `app/Notifications/HospitalityCheckoutDueNotification.php`
- Tests: `tests/Feature/Hospitality/HospitalityBillingWorkflowTest.php`، `tests/Feature/Hospitality/HospitalityReservationWorkflowTest.php` و `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs`

## تکمیل‌شده در کد
1. پذیرش با کنترل تاریخ/زمان محلی سازمان، وضعیت رزرو و ظرفیت و ثبت عامل پذیرش.
2. پرداخت فاکتور حین اقامت، محاسبه سمت سرور پیش‌پرداخت و مانده، جلوگیری از پرداخت تکراری و حفظ تاریخچه دفترکل.
3. تسویه کامل به‌عنوان پیش‌شرط خروج نهایی؛ رد خروج بدون تسویه بدون تغییر وضعیت اقامت/رزرو/اتاق.
4. تمدید با کنترل تداخل و snapshot تعرفه؛ ثبت قبل/بعد، علت و عامل؛ شناسایی افزایشی هزینه تمدید در دفترکل پس از پرداخت‌های قبلی.
5. افزودن خدمت بعد از پرداخت با سند افزایشی و حفظ پرداخت‌های قبلی.
6. زمان‌بند هر دقیقه: انقضای رزرو پذیرش‌نشده و تبدیل اقامت سررسیدشده به `checkout_due` یا `awaiting_settlement`. زمان‌بند هیچ‌وقت خروج واقعی یا آزادسازی اتاق را خودکار ثبت نمی‌کند.
7. اعلان دیتابیسی زمان خروج برای کارکنان مجاز همان شعبه و مدیران فضای کاری؛ جلوگیری از اعلان تکراری با ثبت رخداد گذار وضعیت.
8. بازپرداخت تمام مانده قابل‌استرداد برای رزرو cancelled/expired با مبلغ محاسبه‌شده از سرور؛ فرم بدون ورودی مبلغ؛ idempotency.
9. وضعیت‌ها، شمارنده باقی‌مانده، عامل‌ها، سابقه تمدید، بنر زمان خروج و refresh محدود صفحه هر ۶۰ ثانیه.
10. محدودسازی نرخ مستقل برای هر عملیات Hospitality.
11. تست رگرسیون برای سپرده/مانده فاکتور، پرداخت جزئی و کامل، خدمات بعد از پرداخت، تمدید بعد از پرداخت، جلوگیری از خروج زودهنگام، رزرو منقضی و اعلان تکرارنشدنی.

## فایل‌های تغییرکرده
- `AGENTS.md`
- `app/Http/Controllers/Workspaces/HospitalityController.php`
- `app/Notifications/HospitalityCheckoutDueNotification.php` (جدید)
- `app/Providers/AppServiceProvider.php`
- `app/Services/Hospitality/HospitalityService.php`
- `database/migrations/2026_12_16_230000_add_hospitality_lifecycle_audit_and_time.php` (جدید)
- `docs/DEVELOPMENT_CHECKPOINT.md`
- `docs/coordination/branch-governance.md`
- این فایل
- `resources/js/pages/verticals/hospitality/live/index.tsx`
- `routes/console.php`
- `routes/hospitality.php`
- `tests/Feature/Hospitality/HospitalityBillingWorkflowTest.php`
- `tests/Feature/Hospitality/HospitalityReservationWorkflowTest.php`
- `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs`

## Migration
Migration جدید additive است و فیلدهای زمان رزرو، actor ورود/خروج، تاریخچه رویداد/تمدید و شاخص صف خروج را اضافه می‌کند. Rollback عمداً وقتی داده audit/history/time ثبت شده باشد متوقف می‌شود تا اطلاعات تاریخی حذف نشوند. Migration در اجرای SQLite و MySQL 8.4 روی runهای قبلی موفق بوده؛ run جدید MySQL برای HEAD فعلی در انتظار است.

## وضعیت CI دقیق HEAD فعلی
- HEAD کد: `4bf2d95b2f7df4ae252191ab0b907d7a3a841776`
- Tests run `49928196908`: in progress؛ هنوز نتیجه نهایی ثبت نشده.
- MySQL operations run `49928196808`: in progress؛ هنوز نتیجه نهایی ثبت نشده.
- Security run `49928196813`: success.
- Oxfmt workflow run `49927918999`: success؛ فایل React و قرارداد تست قالب‌بندی شد.
- MySQL full suite و migration rollback/reapply در run `49925892578` روی commit بک‌اند `0f69f514ff8828b075557b1a5a88ee088ff27107`: success؛ این run مربوط به commit قبلی است و نتیجه run تازه همچنان باید ثبت شود.
- SQLite full tests / workflow regression / SQLite migration rollback-reapply روی `e9caec9dd580a1b29a5cec4a347d46154dc8473f` موفق بودند، اما static به‌دلیل فرمت فایل UI شکست داشت. Oxfmt رسمی پس از آن اجرا و اصلاح را commit کرده است؛ run جدید `4bf2...` در حال اجرای مجدد همه مراحل است.
- تا سبز شدن runهای فعلی، شاخه تحویل نهایی سبز اعلام نمی‌شود.

## محدودیت‌های باقیمانده
- تعرفه ساعتی دیرکرد/خروج در مدل فعلی وجود ندارد؛ تمدید کمتر از یک شب کامل قابل قیمت‌گذاری نیست و عمداً رد می‌شود تا هزینه ساختگی دریافت نشود.
- سیاست ساعت پیش‌فرض ورود/خروج در تنظیمات سازمان وجود ندارد؛ ساعت فرضی هتل اضافه نشده است.
- اعلان‌ها در سیستم database notification و بنر Hospitality ثبت/نمایش داده می‌شوند؛ مرکز اعلان عمومی سراسری این مأموریت نیست.
- تست CI جایگزین بازبینی واقعی مرورگر روی موبایل و دسکتاپ نیست.

## اقدام دقیق بعدی
1. run `49928196908` را تا پایان دنبال کن؛ اگر شکست خورد، job log را بخوان و اولین خطای واقعی را روی همین شاخه اصلاح کن.
2. run `49928196808` را تا پایان دنبال کن؛ Migrationها و Laravel suite MySQL 8.4 باید هر دو سبز باشند.
3. Build فرانت‌اند، TypeScript، Oxfmt، قراردادهای frontend و security را فقط از نتیجه دقیق همان commit گزارش کن.
4. پس از اتمام، این Checkpoint و root checkpoint را با SHA نهایی و نتایج واقعی به‌روزرسانی کن.
5. سپس دستور دریافت شاخه در سیستم محلی را اجرا کن؛ قبل از Migration از دیتابیس backup بگیر و برای تست از کپی دیتابیس جداگانه استفاده کن.

## Local WAMP handoff
مسیر محلی شناخته‌شده: `C:\\wamp64\\www\\lenya`. پیش از switch باید `git status --porcelain` خالی باشد. سپس `git fetch origin`، checkout شاخه اختصاصی و `git pull --ff-only origin feature/reservation-checkin-checkout-lifecycle` انجام شود. از دیتابیس فعلی dump تهیه و یک دیتابیس آزمایشی جدا ساخته شود؛ فایل `.env` آزمایشی باید به دیتابیس کپی‌شده اشاره کند. اجرای `php artisan migrate:fresh` ممنوع است. بعد از backup و انتخاب DB آزمایشی: `composer install --no-interaction`، `npm ci`، `php artisan migrate`، `npm run build`. برای Scheduler محلی: `php artisan schedule:work`. برای وب: `php artisan serve --host=127.0.0.1 --port=8000`.

**نقطه توقف دقیق:** پیاده‌سازی، migration، formatter رسمی و تست contract polling انجام شده است. اکنون CI برای HEAD `4bf2d95b2f7df4ae252191ab0b907d7a3a841776` در جریان است. ادامه باید از نتیجه همین دو run شروع شود؛ کار تکمیل‌شده از ابتدا تکرار نشود.
