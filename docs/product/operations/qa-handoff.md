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

---

## تحویل توسعه کاتالوگ و موجودی — ai-inventory-management

این بخش به نسخه پایه Shared Operations افزوده شده است. هیچ‌یک از تست‌ها، Buildها، Workflowها یا Migrationهای این شاخه توسط دستیار اجرا نشده‌اند؛ اجرای همه آن‌ها، ممیزی و Merge بر عهده مالک پروژه است.

### چک‌لیست تست و ممیزی مالک

- Migration را ابتدا روی دیتابیس آزمایشی MySQL 8.4 اجرا کنید؛ backfill واحدهای قدیمی، اتصال همه کالاهای قبلی به واحد کاتالوگ و حفظ مقدار متنی operations_products.unit را بررسی کنید. طول ستون قدیمی unit به ۸۰ افزایش یافته و عمداً در down کوچک نمی‌شود تا نام واحدهای جدید truncate نشوند.
- rollback/re-apply را روی دیتابیس آزمایشی بررسی کنید. توجه کنید down داده‌های افزوده‌شده در بارکد، توضیحات، ویژگی‌ها، اسناد انتقال داخلی و موجودی‌گیری را حذف می‌کند؛ پیش از rollback از داده‌ها نسخه پشتیبان تهیه کنید.
- واحد اندازه‌گیری: ایجاد، ویرایش و غیرفعال‌سازی؛ جلوگیری از کد تکراری؛ جلوگیری از تغییر نام/کد پس از اتصال به محصول؛ رد استفاده از واحد غیرفعال یا واحد Workspace دیگر.
- کاتالوگ: ایجاد/ویرایش کالا و خدمت؛ SKU و بارکد یکتا؛ ذخیره/نمایش توضیحات و ویژگی‌ها؛ رد دسته‌بندی غیرفعال یا متعلق به Workspace دیگر؛ خدمت بدون گردش موجودی.
- سازگاری: اجرای مسیرهای قدیمی سرویس با unit متنی؛ کنترل حفظ مقدار قابل‌خواندن ستون operations_products.unit و اتصال unit_id.
- تاریخچه محصول: پس از ایجاد گردش، موجودی‌گیری یا سند خرید/فروش، تغییر SKU، نام، نوع، واحد و کنترل موجودی باید رد شود؛ ویرایش اطلاعات توصیفی و دسته‌بندی باید بدون تغییر سوابق قبلی انجام شود.
- انبار: ایجاد/ویرایش، اتصال به شعبه فعال، رد شعبه متعلق به Workspace دیگر، و رد تغییر محل/نام/کد پس از ایجاد سابقه.
- وضعیت انبار: غیرفعال‌سازی با موجودی مثبت، سفارش خرید/فروش باز یا انتقال بین‌شعب در وضعیت draft/requested/approved/in_transit/received باید رد شود؛ پس از تعیین تکلیف، غیرفعال‌سازی مجاز باشد.
- تعدیل: ورود، خروج، دلیل اجباری در HTTP، ثبت مرجع و دلیل در گردش، idempotency و رد موجودی منفی.
- انتقال داخلی: سند مستقل با دو گردش مرتبط؛ اطمینان از اتمیک بودن، دلیل/شناسه مرجع یکسان، رد مبدأ و مقصد یکسان، انتقال بین شعب از مسیر اشتباه و مقصد نامعتبر.
- موجودی‌گیری: اختلاف مثبت، منفی و صفر؛ تعداد صفر؛ چند کالا در یک سند؛ رد کالای تکراری، خدمت، کالای غیرفعال، انبار غیرفعال و ورودی نامعتبر؛ rollback کامل در صورت نامعتبر بودن یکی از اقلام؛ idempotency.
- تغییرناپذیری دیتابیس: تلاش مستقیم برای UPDATE/DELETE روی operations_inventory_movements, operations_inventory_transfers, operations_stocktakes و operations_stocktake_items باید با trigger رد شود.
- مرزبندی Tenant/Workspace/Branch: تلاش برای ارجاع به کالا، واحد، دسته‌بندی، انبار یا شعبه خارج از محدوده؛ پوشش دسترسی مدیر Workspace و مدیر شعبه.
- هم‌زمانی: تعدیل هم‌زمان یک کالا/انبار؛ موجودی‌گیری هم‌زمان با خروج/ورود؛ دو انتقال هم‌زمان از یک مانده؛ بررسی عدم موجودی منفی، deadlock کنترل‌نشده یا حرکت تکراری.
- رابط کاربری: بررسی RTL و موبایل؛ فرم ویرایش کالا/دسته/واحد/انبار؛ جست‌وجوی کاتالوگ برای انتخاب اقلام موجودی‌گیری؛ نمایش تاریخچه انتقال، موجودی‌گیری و دلیل گردش.

### فایل‌های افزوده یا اصلاح‌شده در این توسعه

- Migration: database/migrations/2026_12_01_190000_expand_catalog_inventory_management.php
- سرویس دامنه: app/Services/Operations/SharedOperationsService.php
- Controller و Route: app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php و routes/operations.php
- رابط مشترک: resources/js/components/workspaces/operations/operations-live-page.tsx
- قراردادهای دامنه: docs/product/operations/parties-catalog.md و docs/product/operations/inventory-purchasing.md
