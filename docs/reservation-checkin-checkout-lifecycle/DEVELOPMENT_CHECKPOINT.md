# Checkpoint — David / Guest Reservation to Checkout Lifecycle

**آخرین به‌روزرسانی:** 2026-12-17  
**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Work branch:** `feature/reservation-checkin-checkout-lifecycle`  
**Base branch:** `development`  
**Checkpoint parent HEAD:** `ec937f34b77dc608534de9186883441ac51812eb`
**Preserved feature branch HEAD at integration:** `9f1f5f5e054eb4d7d49c2ff343df5a689a671028`. The workstream branch remains available for audit/recovery.
**Latest fully validated application-code HEAD:** `f38aa2e35b46508680c2b7d0607a30395669c05f` (all required CI checks successful).  
**Previous fully green application-code HEAD:** `b59c6183a3207d301f1d52a52695c847732c4d84`  
**Base SHA at branch creation:** `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`  
**Integration merge commit on development:** `3f6ae81d42145e1f4b211dde3770d4eb9fe556bd` (two subsequent documentation-only commits were added to development).  
**Current main HEAD (verified):** `6f878f5185a94fc7e0757593202f8948fccdd7bd`

## حاکمیت Git

- تمام تغییرات این مأموریت فقط روی `feature/reservation-checkin-checkout-lifecycle` انجام شده‌اند.
- شاخهٔ `feature/reservation-checkin-checkout-lifecycle` با merge commit واقعی `3f6ae81d42145e1f4b211dde3770d4eb9fe556bd` در `development` ادغام شد؛ commit دارای دو والد و تاریخچهٔ هر دو شاخه حفظ شده است.
- هیچ PR لازم نبود؛ ادغام مستقیم با اجازهٔ صریح مالک انجام شد.
- شاخهٔ feature با HEAD `9f1f5f5e054eb4d7d49c2ff343df5a689a671028` برای audit/recovery حفظ شده است.
- `main` در SHA `6f878f5185a94fc7e0757593202f8948fccdd7bd` باقی ماند و تغییر نکرد.
- هیچ force-push، reset، rebase یا حذف شاخه‌ای انجام نشده است.
- شاخه `development` پس از ایجاد این مأموریت به‌صورت مستقل جلو رفته و مستندات خود را تغییر داده است؛ برای حفظ جدایی شاخه مأموریت، هیچ sync یا ادغامی با آن انجام نشده است.
- سوابق مهمان، رزرو، اقامت، فاکتور، پرداخت، refund، audit و ledger حفظ می‌شوند.

## معماری و فایل‌های کلیدی

- Backend: `app/Services/Hospitality/HospitalityService.php`
- Controller: `app/Http/Controllers/Workspaces/HospitalityController.php`
- Routes و scheduler: `routes/hospitality.php` و `routes/console.php`
- UI: `resources/js/pages/verticals/hospitality/live/index.tsx`
- Notification: `app/Notifications/HospitalityCheckoutDueNotification.php`
- Migration: `database/migrations/2026_12_16_230000_add_hospitality_lifecycle_audit_and_time.php`
- Tests: تست‌های Hospitality در `tests/Feature/Hospitality/` و قرارداد رابط در `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs`

## کارهای تکمیل‌شده

1. **پذیرش:** بررسی وضعیت و مجاز بودن تاریخ/زمان ورود براساس timezone سازمان، کنترل ظرفیت و وضعیت اتاق، قفل تراکنشی و ثبت کاربر پذیرش‌کننده.
2. **چرخه اقامت:** ثبت زمان ورود/خروج، عامل پذیرش/خروج و تاریخچهٔ رویدادهای اقامت.
3. **صورتحساب و پرداخت:** ثبت پرداخت در طول اقامت؛ محاسبه سمت سرور مبلغ کل، پیش‌پرداخت اعمال‌شده و مانده؛ جلوگیری از دریافت بیش از مانده و درخواست تکراری.
4. **تسویه پیش از خروج:** خروج نهایی فقط پس از شناسایی مالی فاکتور و صفر شدن مانده انجام می‌شود. رد خروج بدون تسویه، وضعیت رزرو/اقامت/اتاق را تغییر نمی‌دهد.
5. **تمدید:** بررسی هم‌پوشانی، تعرفه فعال و snapshot قیمت؛ نگهداری زمان قبلی/جدید، علت و کاربر ثبت‌کننده؛ ثبت سند افزایشی در دفترکل برای تمدید پس از پرداخت‌های قبلی، بدون بازنویسی سوابق پرداخت.
6. **خدمات اضافه:** افزودن خدمت پس از پرداخت جزئی یا کاملِ قبلی از طریق سند افزایشی و idempotency؛ حفظ سوابق و دفترکل قبلی.
7. **زمان‌بند:** اجرای `hospitality:advance-stay-statuses` هر دقیقه؛ رزرو پذیرش‌نشده پس از پایان بازه منقضی می‌شود و اقامت سررسیدشده به `checkout_due` یا `awaiting_settlement` می‌رود. زمان‌بند هرگز خروج واقعی، آزادسازی اتاق یا تسویه خودکار ثبت نمی‌کند.
8. **اعلان:** اعلان دیتابیسی زمان خروج برای کارکنان مجاز همان شعبه و مدیران مجاز فضای کاری، با جلوگیری از اعلان تکراری.
9. **بازپرداخت:** برای رزرو `cancelled` یا `expired` کل ماندهٔ قابل‌استرداد از دادهٔ معتبر سرور محاسبه می‌شود؛ UI ورودی مبلغ ندارد و کاربر فقط حساب مالی را انتخاب می‌کند. idempotency مانع بازپرداخت دوباره است.
10. **رابط کاربری:** فیلدهای زمان اختیاری، نمایش وضعیت‌های چرخه، تایمر و زمان باقی‌مانده، عامل پذیرش/خروج، سابقه تمدید، پرداخت در طول اقامت و تازه‌سازی دوره‌ای صفحه.
11. **امنیت/عملیات:** محدودیت نرخ جداگانه برای عملیات Hospitality، tenant/workspace/branch scoping، تراکنش و ترتیب قفل‌ها، permission سمت سرور و ممیزی دفترکل.
12. **رزرو آینده اتاق اشغال:** اتاق دارای وضعیت عملیاتی `occupied` برای بازه‌ای که بعد از رزرو فعلی شروع شود و با رزرو دیگری هم‌پوشانی نداشته باشد قابل رزرو است؛ شرط پذیرش مهمان تغییر نکرده و اتاق باید هنگام check-in واقعاً `ready` باشد. تمدید رزرو قبلی نیز با رزرو آینده تعارض را تشخیص می‌دهد.

## فایل‌های تغییرکرده

- `AGENTS.md`
- `app/Http/Controllers/Workspaces/HospitalityController.php`
- `app/Notifications/HospitalityCheckoutDueNotification.php` (جدید)
- `app/Providers/AppServiceProvider.php`
- `app/Services/Hospitality/HospitalityService.php`
- `database/migrations/2026_12_16_230000_add_hospitality_lifecycle_audit_and_time.php` (جدید، additive)
- `docs/DEVELOPMENT_CHECKPOINT.md`
- `docs/coordination/branch-governance.md`
- این فایل
- `resources/js/pages/verticals/hospitality/live/index.tsx`
- `routes/console.php`
- `routes/hospitality.php`
- `tests/Feature/Hospitality/HospitalityBillingWorkflowTest.php`
- `tests/Feature/Hospitality/HospitalityReservationWorkflowTest.php`
- `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs`

## Migration و نتیجه تست

Migration جدید افزایشی است و فیلدهای ساعت رزرو، actor ورود/خروج، رخدادهای اقامت، سابقه تمدید و شاخص صف خروج را اضافه می‌کند. Rollback عمداً وقتی دادهٔ تاریخی/actor/time ثبت شده باشد متوقف می‌شود تا تاریخچه حذف نشود.

**CI روی دقیقاً همین HEAD `b59c6183a3207d301f1d52a52695c847732c4d84`:**

- Tests run `49937932462`: **success**
  - PHPUnit کامل SQLite: موفق
  - تست یکپارچگی رسیدهای خرید: موفق
  - تست‌های گردش‌کار SQLite: موفق
  - rollback و اجرای دوبارهٔ Migrationهای SQLite: موفق
  - static quality checks و تولید Wayfinder: موفق
  - lint قرارداد OpenAPI: موفق
  - frontend contract tests: موفق
  - frontend build: موفق
  - SQLite loyalty regression: موفق
- Operations MySQL run `49937932335`: **success**
  - Migration روی MySQL 8.4: موفق
  - مجموعهٔ کامل Laravel روی MySQL 8.4: موفق
  - rollback و اجرای مجدد Migrationها: موفق
- Security audit run `49937932440`: **success**

هیچ تست ناموفقِ حل‌نشده‌ای برای این HEAD گزارش نشده است. اجراهای شکست‌خوردهٔ قدیمی مربوط به commitهای قبل از اصلاح فرمت تست بوده‌اند و نتیجهٔ نهایی این HEAD را تغییر نمی‌دهند.

## بازبینی تکمیلی و وضعیت آماده‌سازی ادغام (2026-12-17)

- اصلاح `0b75be666a5e291870327559a71bd6db0b59508c`: availability و ایجاد رزرو، اتاق‌های `ready` و `occupied` را می‌پذیرند؛ وضعیت‌های نظافت/تعمیر/بازرسی همچنان رزرو نمی‌شوند.
- آزمون رگرسیون `352c3a510e1c3be972c535e91482b2680d606e6c` سناریوی رزرو مجاور روی اتاق اشغال، جلوگیری از تمدید متداخل و رد check-in تا آماده‌شدن اتاق را پوشش می‌دهد.
- CI روی SHA دقیق `f38aa2e35b46508680c2b7d0607a30395669c05f` کاملاً **success** است: Tests run `49942015986` (کل SQLite PHPUnit، purchase integrity، Hospitality workflow regression، SQLite rollback/reapply، static quality/Pint، Wayfinder، OpenAPI lint، frontend contracts، Vite build و SQLite loyalty regression)؛ Operations MySQL run `49942016042` (migration، کل Laravel suite روی MySQL 8.4 و rollback/reapply)؛ Security audit run `49942016000`. هر سه run روی همین SHA اجرا و با موفقیت تمام شده‌اند.
- Compare با `development` در HEAD کد `f38aa2e35b46508680c2b7d0607a30395669c05f`: شاخه 64 commit جلو و 3 commit عقب است؛ merge-base برابر `f09302e96c3c4c9c4998e4ff9d6117b58664fc75` است. سه commit جدید development فقط مستندات baseline عملکرد و checkpoint شعله هستند؛ هیچ کد اجرایی جدیدی از development وارد شاخه نشده است. commitهای بعدی Checkpoint فقط مستنداتی‌اند.
- دو نسخهٔ `docs/DEVELOPMENT_CHECKPOINT.md` در دو شاخه محتوای پایانی مستقل دارند: feature شامل گزارش David است و development شامل Performance Baseline. هنگام ادغام باید این دو بخش مستنداتی حفظ و به‌صورت دستی کنار هم قرار گیرند؛ برای حفظ انزوای شاخه، sync/rebase/merge انجام نشده است.
- مرورگر واقعی دسکتاپ/موبایل روی WAMP هنوز انجام نشده و به clone آزمایشی مستقل کاربر نیاز دارد. CI به‌تنهایی این پذیرش بصری را جایگزین نمی‌کند.
- `development` در SHA `bb76ade874a4b9d08e62ba0cee5b72af07856ae3` و `main` در SHA `6f878f5185a94fc7e0757593202f8948fccdd7bd` باقی مانده‌اند؛ PR یا Merge ایجاد نشده است.
## محدودیت‌های شناخته‌شده و شفاف

- در مدل تعرفه فعلی، نرخ ساعتی خروج دیرهنگام وجود ندارد؛ تمدید چندساعته یا کمتر از یک شب کامل قابل قیمت‌گذاری نیست و عمداً رد می‌شود تا هزینهٔ ساختگی محاسبه نشود.
- سیاست ساعت پیش‌فرض ورود/خروج در تنظیمات سازمان وجود ندارد؛ ساعت‌های رزرو اختیاری هستند و ساعت قراردادی فرضی اضافه نشده است.
- اعلان‌ها در سیستم database notification و بنر/صفحه Hospitality ثبت و نمایش داده می‌شوند؛ مرکز اعلان عمومی سراسری با زنگ اعلان جدید در این مأموریت ساخته نشده است.
- همهٔ بررسی‌های CI شامل PHPUnit، SQLite/MySQL migration، Static Quality، امنیت، OpenAPI، قرارداد فرانت‌اند و build موفق‌اند. تنها پذیرش بصری/عملیاتی در مرورگر دسکتاپ و موبایل روی WAMP محلی هنوز انجام نشده است.

## تحویل محلی — Windows / WAMP

**روش نصب:** clone جداگانه؛ پوشهٔ فعلی، شاخه‌ها و worktreeهای موجود در `C:\\wamp64\\www\\lenya` تغییر نکنند.

**۱. Clone شاخهٔ آزمایشی**

ابتدا مطمئن شو مقصد وجود ندارد؛ پوشهٔ موجود را overwrite نکن:

```powershell
$repo = "https://github.com/moeinmehrabanstarboy/lenya-ci-public.git"
$branch = "feature/reservation-checkin-checkout-lifecycle"
$target = "C:\\wamp64\\www\\lenya-hospitality-test"
$source = "C:\\wamp64\\www\\lenya"

if (Test-Path $target) {
    throw "Destination already exists. Do not overwrite it."
}

git clone --single-branch --branch $branch $repo $target
if ($LASTEXITCODE -ne 0) {
    throw "Git clone failed."
}

if (!(Test-Path "$source\\.env")) {
    throw "Source .env not found. Configure a local .env for the test clone before continuing."
}

Copy-Item "$source\\.env" "$target\\.env"
Set-Location $target
```

**۲. پایگاه دادهٔ آزمایشی مستقل**

- از دیتابیس فعلی با phpMyAdmin یا ابزار MySQL یک SQL backup بگیر.
- دیتابیس مستقلی با نام `lenya_hospitality_test` بساز و backup را در همان دیتابیس import کن.
- فایل `.env` داخل clone آزمایشی را باز کن؛ فقط همان فایل را تغییر بده:
  - `DB_DATABASE=lenya_hospitality_test`
  - `APP_URL=http://127.0.0.1:8001`
  - `DB_CONNECTION`، `DB_HOST`، `DB_PORT` و اعتبارنامه‌ها را با تنظیم درست WAMP هماهنگ کن.
- قبل از migration، در PowerShell نام دیتابیس فعال را بررسی کن:

```powershell
php artisan config:clear
php artisan tinker --execute="dump(DB::connection()->getDatabaseName());"
```

خروجی باید دقیقاً `lenya_hospitality_test` باشد. اگر نام دیگری بود، migration را اجرا نکن.

**۳. نصب و build**

```powershell
composer install --no-interaction
npm ci
php artisan migrate
npm run build
```

اجرای `php artisan migrate:fresh` روی این پروژه یا دیتابیس کاربر ممنوع است.

**۴. اجرا**

در ترمینال اول:

```powershell
php artisan schedule:work
```

در ترمینال دوم:

```powershell
php artisan serve --host=127.0.0.1 --port=8001
```

نسخهٔ آزمایشی در `http://127.0.0.1:8001` باز می‌شود؛ برنامهٔ قبلی روی پورت ۸۰۰۰ دست‌نخورده می‌ماند.

## اقدام بعدی

- برای تست روی سیستم کاربر، شاخهٔ `development` را با آخرین HEAD دریافت کن؛ اجرای تست بصری دسکتاپ/موبایل روی clone مستقل و دیتابیس آزمایشی `lenya_hospitality_test` انجام شود.
- آزمایش سناریوهای پذیرش، تمدید، پرداخت جزئی/کامل، بازپرداخت رزرو لغوشده/منقضی و خروج روی مرورگر دسکتاپ و موبایل.
- خطاهای محلی را بدون ارسال اطلاعات محرمانه روی همین شاخه اصلاح کن.

**وضعیت تحویل:** کد و تمام CIهای لازم روی SHA `f38aa2e35b46508680c2b7d0607a30395669c05f` موفق‌اند. ادغام در `development` با commit `3f6ae81d42145e1f4b211dde3770d4eb9fe556bd` انجام شد؛ بخش David و Performance Baseline در root Checkpoint هر دو حفظ شده‌اند. بازبینی مرورگر محلی روی WAMP باقی مانده است. `main` تغییر نکرده است.
