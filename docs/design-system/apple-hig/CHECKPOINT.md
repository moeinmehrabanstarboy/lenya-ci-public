# Checkpoint — ادامه مأموریت

## وضعیت مبدأ
- Repo: `moeinmehrabanstarboy/lenya-ci-public`
- Branch: `feature/lenya-apple-hig-design-system-2026-12-13`
- Branch base: `development`
- Starting HEAD: `9a2d5dfe78c617566c88bd812be6adb8f7cadc10`
- main: `07fe48ae9e334db1a9d4c89b1adb380a08eaf424`؛ در این مأموریت نباید تغییر کند.
- توسعه: `9a2d5dfe78c617566c88bd812be6adb8f7cadc10` در زمان این Checkpoint.

## موجودی تأییدشده
- درخت Git: 1,960 ورودی
- صفحات React: 131
- کامپوننت‌ها: 86
- فایل‌های Route: 29
- اعلان مستقیم static در Route: 545
- فایل `routes/settings.php` با 10 اعلان نیز در Inventory ثبت شده است.
- عدد 545 معادل Routeهای نهایی artisan نیست؛ باید با `php artisan route:list` تطبیق داده شود.

## Commitهای موجود پیش از این Checkpoint
- `26553004e429f56aa3229013d67396494b5f6263`
- `b3cb957575684bf2a3ab216294ba8a9db87c0963`

## آخرین تغییر منطقی
- توکن‌های `--lenya-*` و کلاس‌های opt-in Motion/Skeleton ساخته شدند.
- workstream در AGENTS.md و branch-governance.md ثبت شد.
- Triggerهای CI برای تست و audit فقط به همین شاخه افزوده شدند.
- Skeleton مشترک variantهای text/avatar/card/row، fallback ایستا و `aria-hidden` دریافت کرد.
- دو مقصد لینک Repository قدیمی در AppSidebar و AppHeader به مخزن رسمی جاری Lenya اصلاح شدند.
- تست Node برای توکن‌ها، Reduced Motion، Skeleton و مقصد لینک‌ها گسترش یافت؛ تمام فراخوانی‌ها اکنون Promise را با `void test(...)` صریح مدیریت می‌کنند.
- Route Inventory از 535 به 545 اعلان static اصلاح شد و settings.php اضافه شد.

## آخرین CI بررسی‌شده
روی SHA `b3cb957575684bf2a3ab216294ba8a9db87c0963`:
- security audit موفق بود.
- تست‌های کامل PHPUnit، پرداخت، گردش‌های SQLite و rollback/reapply موفق بودند.
- Static quality به دلیل پنج هشدار no-floating-promises در تست Node جدید شکست خورد.
- Frontend contract tests و build اجرا نشدند.
- تست Node در Commit جاری با `void test(...)` اصلاح شده است؛ نتیجه هنوز باید در Actions تأیید شود.

## اولین اقدام بعدی
1. SHA فعلی شاخه را از GitHub بخوان و runهای `tests` و `security-audit` را به همان SHA متصل کن.
2. static quality را تأیید کن؛ پس از آن Frontend contract tests و build را بررسی کن.
3. در صورت شکست، log همان Job را بخوان، علت را اصلاح کن و دوباره روی HEAD جدید تست کن.
4. Route runtime export را با `php artisan route:list` در محیط CI یا محیط محلی قابل اجرا تولید و با Inventory مقایسه کن.
5. سپس ممیزی ساختاری و بصری AppTopNavigation، Sidebar، Breadcrumb و primitiveهای مشترک را ادامه بده.

## قواعد بازیابی
پیش از هر ادامه: این فایل، STATUS و TASKS را بخوان؛ SHA شاخه را با development مقایسه کن؛ فقط اولین وظیفه Pending را بردار. هیچ شاخه دیگری را تغییر نده. هیچ PR را بدون تأیید مالک ادغام نکن و main را تغییر نده.
