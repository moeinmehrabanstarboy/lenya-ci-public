# تحویل QA — Shared Operations Backend & Integration

## فایل‌های اصلی

- Migrationها: `database/migrations/2026_11_30_18xxxx_*operations*.php`
- سرویس دامنه: `app/Services/Operations/SharedOperationsService.php`
- محاسبات اعشاری دقیق: `app/Support/Operations/Decimal.php`
- Controller و Route: `app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php` و `routes/operations.php`
- UI مشترک هفت بخش عملیات: `resources/js/components/workspaces/operations/operations-live-page.tsx`
- Feature tests: `tests/Feature/Operations/SharedOperationsServiceTest.php`
- Unit tests: `tests/Unit/Operations/DecimalTest.php`
- Frontend contract tests: `tests/Frontend/SharedOperations/contract.test.mjs`

## پوشش تست

- Tenant/Workspace isolation و کنترل نقش owner/manager
- جلوگیری از موجودی منفی و rollback اصلاح/انتقال موجودی
- دریافت مرحله‌ای خرید، برگشت بیش از مقدار دریافت‌شده و idempotency
- نهایی‌سازی یک‌باره فروش، برگشت فروش و اثر مالی
- استفاده از Ledger مشترک موجود برای POS، refund فروش و گردش صندوق
- جلوگیری از تکرار گردش صندوق و Ledger Entry
- رد ارجاع به دسته/شعبه/انبار Workspace دیگر
- rollback برگشت خرید هنگام مغایرت مبلغ مالی
- Audit با metadata حداقلی و بدون داده تماس حساس
- محاسبات اعشاری چهاررقمی، مقادیر signed و overflow

## شواهد CI روی commit فعلی

- Commit بررسی‌شده: `cceeb4d79498cce15ed96be4ed114dffc81048a6`
- MySQL 8.4 / InnoDB: موفق؛ migrationها اجرا شدند و 20 تست PHP با 50 assertion پاس شدند.
- Vite production build و تولید Wayfinder types: موفق
- TypeScript: موفق
- Frontend contract tests: موفق، صفر شکست
- Dependency vulnerability audit: موفق
- MySQL workflow (push): run `46443387374`
- MySQL workflow (pull request): run `46443402088`
- Security audit (pull request): run `46443402247`

## وضعیت CI کامل PR

در اجرای کامل تست‌ها روی merge ref فعلی، 145 تست با 785 assertion موفق و یک تست ناموفق بود:
- `PersonalFinanceReportTest::personal report exports csv with private no store headers`
- در `tests/Feature/PersonalFinance/PersonalFinanceReportTest.php:99` خروجی CSV مقدار `5` دارد، درحالی‌که تست `5.0000` انتظار دارد.
- این فایل و دامنه Personal Finance خارج از محدوده این مأموریت است و در این شاخه تغییر نکرده است. بنابراین CI کامل مخلوط هنوز سبز نیست؛ تست‌های Shared Operations و workflow اختصاصی MySQL سبز هستند.

## موارد باقی‌مانده پیش از انتشار

- آزمون چندپردازه‌ای واقعی برای هم‌زمانی برداشت موجودی، دریافت سفارش و افتتاح شیفت؛ قفل‌گذاری تراکنشی در کد وجود دارد، اما این رقابت‌ها هنوز با چند session مستقل اثبات نشده‌اند.
- بازبینی بصری و دسترس‌پذیری فرم‌ها در مرورگر.
- تأیید قراردادهای حسابداری توسط مالک محصول؛ مالیات، ارز پیش‌فرض و قیمت‌گذاری در این PR فرض نشده‌اند.
- هماهنگ‌سازی تاریخچه شاخه با `development`: مقایسه فعلی نشان می‌دهد تاریخچه‌ها واگرا هستند (84 commit جلو و 88 commit عقب). هیچ merge/rebase یا تغییری روی شاخه‌های دیگر انجام نشده است. PR عمداً Draft مانده تا ادغام بدون بررسی هماهنگی انجام نشود.

## فرمان‌های بازاجرایی

```bash
composer ci:check
npm run build
node --test tests/Frontend/SharedOperations/contract.test.mjs
php artisan test tests/Feature/Operations/SharedOperationsServiceTest.php
php artisan test tests/Unit/Operations/DecimalTest.php
```
