# Checkpoint — ادامه مأموریت

## وضعیت مبدأ
- Repo: `moeinmehrabanstarboy/lenya-ci-public`
- Branch: `feature/lenya-apple-hig-design-system-2026-12-13`
- Branch base: `development`
- Starting HEAD: `9a2d5dfe78c617566c88bd812be6adb8f7cadc10`
- main: `07fe48ae9e334db1a9d4c89b1adb380a08eaf424`؛ در این مأموریت نباید تغییر کند.
- توسعه در آغاز: `9a2d5dfe78c617566c88bd812be6adb8f7cadc10`.

## موجودی تأییدشده
- درخت Git: 1,960 ورودی
- صفحات React: 131
- کامپوننت‌ها: 86
- فایل‌های Route: 29
- اعلان مستقیم static در Route: 545
- فایل `routes/settings.php` با 10 اعلان نیز در Inventory ثبت شده است.
- عدد 545 معادل Routeهای نهایی artisan نیست؛ باید با `php artisan route:list` تطبیق داده شود.

## Commitهای قبلی
- `26553004e429f56aa3229013d67396494b5f6263`
- `b3cb957575684bf2a3ab216294ba8a9db87c0963`
- `a2f711ff78c221059bf04bcab8e42d62c1bdbbaa`

## آخرین تغییر منطقی
- توکن‌های `--lenya-*` و کلاس‌های opt-in Motion/Skeleton ساخته شدند.
- workstream در AGENTS.md و branch-governance.md ثبت شد.
- Triggerهای CI برای تست و audit فقط به همین شاخه افزوده شدند.
- Skeleton مشترک variantهای text/avatar/card/row، fallback ایستا و `aria-hidden` دریافت کرد.
- دو مقصد لینک Repository قدیمی در AppSidebar و AppHeader به مخزن رسمی جاری Lenya اصلاح شدند.
- Route Inventory از 535 به 545 اعلان static اصلاح شد و settings.php اضافه شد.
- تست Node با `void test(...)` از نظر no-floating-promises اصلاح شد.
- CI روی SHA `a2f711...`: Lint بدون هشدار در 263 فایل، همه تست‌های Backend، npm ci، Wayfinder و Security audit موفق؛ تنها Oxfmt file formatting تست را رد کرد و Frontend/Build اجرا نشد.
- فایل تست با استایل Oxfmt بازآرایی شده و در Commit جاری ثبت می‌شود؛ CI باید مجدداً اثبات کند.

## اولین اقدام بعدی
1. SHA فعلی شاخه و runهای تازه Actions را بررسی کن.
2. تأیید کن `vp fmt --check`، frontend contract tests و build همگی سبز شوند؛ در صورت شکست log دقیق را بررسی و اصلاح کن.
3. Route runtime export را با `php artisan route:list` در محیط قابل اجرا تولید و با Inventory مقایسه کن.
4. مهاجرت بصری Navigation مشترک را بعد از CI به شاخه ثبت کن؛ منطق میان‌برهای مشروط، Workspace permissions و Branch setup نباید تغییر کند.
5. مرورگر واقعی، RTL، responsive و accessibility را پیش از Completed کردن هر صفحه اجرا کن.

## قواعد بازیابی
پیش از هر ادامه: این فایل، STATUS و TASKS را بخوان؛ SHA شاخه را با development مقایسه کن؛ فقط اولین وظیفه Pending را بردار. هیچ شاخه دیگری را تغییر نده. هیچ PR را بدون تأیید مالک ادغام نکن و main را تغییر نده.
