# تحویل QA — Shared Operations Backend & Integration

## فایل‌های اصلی

- Migrationها: database/migrations/2026_11_30_18xxxx_*operations*.php
- سرویس دامنه: app/Services/Operations/SharedOperationsService.php
- محاسبات اعشاری دقیق: app/Support/Operations/Decimal.php
- Controller: app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php
- Route مستقل: routes/operations.php
- UI مشترک: resources/js/components/workspaces/operations/operations-live-page.tsx
- قرارداد Frontend: tests/Frontend/SharedOperations/contract.test.mjs
- Feature tests: tests/Feature/Operations/SharedOperationsServiceTest.php
- Unit tests: tests/Unit/Operations/DecimalTest.php

## پوشش تست اضافه‌شده

- Tenant/Workspace isolation و عضویت بدون مجوز مدیریت
- موجودی منفی و rollback اصلاح موجودی
- rollback کامل انتقال در صورت مقصد نامعتبر
- دریافت مرحله‌ای، کلید idempotency و برگشت بیش از مقدار دریافت‌شده
- نهایی‌سازی فروش تکراری و برگشت فروش
- Audit با metadata حداقلی
- محاسبات اعشاری چهاررقمی و overflow

## دستورات QA

```bash
composer ci:check
npm run build
node --test tests/Frontend/SharedOperations/contract.test.mjs
php artisan test tests/Feature/Operations/SharedOperationsServiceTest.php
php artisan test tests/Unit/Operations/DecimalTest.php
```

این گزارش فقط محدوده تست‌های نوشته‌شده را توصیف می‌کند. تا وقتی GitHub Actions نتیجه موفق برای commit نهایی ندهد، تست‌ها را موفق اعلام نکنید.

## بررسی‌های باقیمانده پیش از انتشار

- اجرای مهاجرت‌ها و تست‌ها روی MySQL 8/InnoDB واقعی، نه فقط SQLite.
- آزمون هم‌زمانی واقعی برای دو خروجی موجودی، دریافت تکراری و افتتاح دو شیفت.
- افزودن تست اختصاصی refund در خرید/فروش و POS با حساب/دسته مالی واقعی.
- بررسی همه سناریوهای rollback و foreign-key در MySQL.
- بازبینی بصری و دسترس‌پذیری فرم‌ها در مرورگر.
- تأیید قراردادهای حسابداری توسط مالک محصول؛ مالیات، ارز پیش‌فرض و قیمت‌گذاری در این PR فرض نشده‌اند.
