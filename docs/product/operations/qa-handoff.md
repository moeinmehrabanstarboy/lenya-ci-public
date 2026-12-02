# تحویل QA — Shared Operations و مدیریت کالا/انبار

## محدوده تغییر این شاخه

- Migration جدید: `2026_12_02_120000_extend_operations_catalog_inventory_workflows.php`
- سرویس دامنه: `app/Services/Operations/SharedOperationsService.php`
- Controller و Route: `app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php` و `routes/operations.php`
- UI: `resources/js/components/workspaces/operations/operations-live-page.tsx`
- Feature tests: `tests/Feature/Operations/SharedOperationsServiceTest.php`
- Frontend contract tests: `tests/Frontend/SharedOperations/contract.test.mjs`

## قابلیت‌های اضافه‌شده

- واحد اندازه‌گیری مستقل برای هر Workspace و نگاشت خودکار واحدهای متنی محصولات قدیمی
- بارکد یکتا، توضیحات، ویژگی‌ها، ویرایش revision-based و event history کالا
- ویرایش و غیرفعال‌سازی امن دسته‌بندی، واحد و انبار
- سند انتقال داخلی با دو حرکت دفتر موجودی، کلید idempotency و payload hash
- انبارگردانی با snapshot مقدار سیستمی/شمارش‌شده/اختلاف و اصلاح از مسیر دفتر گردش
- نمایش تاریخچه انتقال، موجودی‌گیری و علت گردش موجودی
- حفظ انتخاب قیمت‌نامه POS متناسب با شعبه و ارز در کنار UI جدید کاتالوگ و موجودی

## کنترل‌های امنیتی و صحت داده

- Tenant/Workspace scoping، عضویت و مجوز شعبه از سرویس اصلی حفظ شده‌اند.
- خروج موجودی از صفر و مقدار رزروشده پایین‌تر نمی‌رود.
- انتقال، snapshot، اختلاف موجودی و سند حسابرسی در تراکنش ثبت می‌شوند.
- کلید idempotency با payload hash برای جلوگیری از اجرای دوباره یا بازاستفاده با محتوای متفاوت اعمال می‌شود.
- گردش‌های موجودی، اسناد انتقال، موجودی‌گیری و snapshotها از UPDATE/DELETE مستقیم محافظت می‌شوند.
- تغییر هویت یا محدودهٔ انبار پس از وجود تاریخچه رد می‌شود.
- migration ستون‌های barcode و attributes را دوباره ایجاد یا در rollback حذف نمی‌کند؛ این ستون‌ها متعلق به migration قبلی‌اند.

## سناریوهای تست افزوده‌شده

- سازگاری retry کالاهای قدیمی با واحد متنی و جلوگیری از ساخت رویداد تکراری
- ساخت واحد و ثبت ویرایش کالا با revision و رویداد idempotent
- نگهداری واحد و دسته‌بندی غیرفعال در رکورد تاریخی محصول، بدون امکان انتخاب آن‌ها برای محصول تازه
- رد انتقال با موجودی آزاد ناکافی و rollback هر دو leg و سند
- انتقال موفق و replay بدون تکرار دو حرکت موجودی
- ثبت snapshot انبارگردانی و اختلاف در دفتر گردش
- جلوگیری از کاهش موجودی شمارش‌شده به زیر مقدار رزروشده
- جلوگیری از تغییر نام/کد یا غیرفعال‌سازی انبار دارای موجودی باز
- ارائه داده‌های scoped برای واحد، کالا، انتقال و موجودی‌گیری در pageData
- قراردادهای Frontend برای routeها، سرویس و انتخاب قیمت‌نامه POS

## وضعیت اجرای تست

تغییرات روی شاخهٔ مستقل `integration/inventory-reconciled-2026-12-02` قرار دارند. فایل Feature test اکنون ۳۴ تست و فایل Frontend contract شامل ۱۳ تست دارد؛ ۱۷ تست Feature و ۲ تست Frontend برای این بازتطبیق اضافه شده‌اند. اجرای موفق PHPUnit، migration روی MySQL 8.4، TypeScript، build و frontend contract tests هنوز تأیید نشده است. اجرای PHPUnit، migration روی MySQL 8.4، TypeScript، build و Frontend contract tests طبق تصمیم توسعه‌دهنده به مرحلهٔ نهایی و اجرای محلی منتقل شده است. GitHub Actions تا اینجا پیش از تخصیص runner متوقف شده (`runner_id=0`، بدون Step و بدون log)، بنابراین هیچ نتیجهٔ موفق یا ناموفق واقعی از تست‌های کد ثبت نشده است.

## فرمان‌های بازاجرایی

```bash
php artisan test tests/Feature/Operations/SharedOperationsServiceTest.php
node --test tests/Frontend/SharedOperations/contract.test.mjs
php artisan migrate:fresh --force
php artisan test
npm run types:check
npm run build
```

برای تأیید نهایی، اجرای workflowهای pull request روی هر دو SQLite/Feature و MySQL 8.4 لازم است. بررسی بصری فرم‌ها و آزمون چندپردازه‌ای واقعی برای هم‌زمانی گردش موجودی نیز خارج از اجرای CI فعلی باقی می‌مانند.
