# Checkpoint توسعه Lenya — Apple HIG Redesign

**به‌روزرسانی:** 2026-12-14  
**مخزن:** `moeinmehrabanstarboy/lenya-ci-public`  
**شاخه مجاز این مأموریت:** `development`  
**Commit مبنای آغاز این برش:** `9a2d5dfe78c617566c88bd812be6adb8f7cadc10`  
**Commit منبع کد طراحیِ بازبینی‌شده:** `ec0ab875e4715debe273510175b2ede66912d49f` در شاخه منبع حفظ‌شده `feature/lenya-apple-hig-design-system-2026-12-13`. این شاخه Merge یا بازنویسی نشده است.

## وضعیت Git

- HEAD شاخه `development` پیش از این برش: `9a2d5dfe78c617566c88bd812be6adb8f7cadc10`.
- HEAD شاخه `main` هنگام شروع: `07fe48ae9e334db1a9d4c89b1adb380a08eaf424`.
- آخرین مقایسه: فقط `development` و شاخه منبع طراحی مورد بررسی بودند؛ شاخه منبع 22 Commit جلوتر و 0 Commit عقب‌تر از development بود.
- هیچ تغییری روی `main`، هیچ Merge و هیچ تغییر تاریخچه‌ای انجام نشده است.
- این Checkpoint باید همراه کد در Commit جاری قرار گیرد؛ SHA نهایی را از ref واقعی `development` پس از ثبت Commit بخوان.

## دامنه بررسی‌شده

- درخت Git: 1,960 ورودی.
- صفحات React/TypeScript: 131.
- فایل‌های کامپوننت: 86.
- فایل‌های Route: 29.
- اعلان‌های مستقیم Route در اسکن static: 545؛ runtime هنوز با `php artisan route:list` تطبیق نشده است.
- پشته موجود: Laravel 13، Inertia 3، React 19، TypeScript، Tailwind CSS 4، Radix UI/shadcn، Lucide و Vite Plus.
- فونت فارسی موجود Yekan حفظ می‌شود.

## پیاده‌سازی این برش

- توکن‌های معنایی افزایشی برای رنگ، Light/Dark، تایپوگرافی، فاصله، Radius، Elevation، Blur، آیکون، Breakpoint و Motion.
- استایل‌های مشترک semantic برای سطح‌ها و کنترل‌ها، با Focus/Disabled/Reduced Motion.
- بازآرایی CSS ناوبری به سطح‌های آرام‌تر و وضعیت active/focus روشن؛ رفتار جست‌وجو، میان‌برهای دسترسی‌محور، Tenant/Workspace switch و Branch setup باید حفظ شود.
- برش اولیه داشبورد؛ صفحه هنوز پذیرفته‌شده نیست.
- Breadcrumb با جهت RTL و اعلان صفحه جاری برای دسترس‌پذیری.
- Skeleton شکل‌محور برای text/avatar/card/row و fallback بدون حرکت.
- تست‌های قراردادی Design System و Core Workspace.
- دو مقصد لینک مخزن در Header/Sidebar به مخزن عمومی فعلی اصلاح شده‌اند.

## وضعیت معیارهای پذیرش

| فاز | وضعیت |
|---|---|
| 1 — Inventory | موجودی 131 صفحه/86 کامپوننت/29 Route فایل ثبت شده؛ نگاشت runtime و Policyها باز است |
| 2 — HIG Matrix | ماتریس اجرایی ثبت شده؛ تست کامل معیارها باز است |
| 3 — Design System | توکن‌ها در کد پیاده‌سازی شده؛ کنتراست/Light-Dark بصری نهایی باز است |
| 4 — Shared Components | Breadcrumb و Skeleton برش اولیه؛ بقیه کامپوننت‌ها باز |
| 5 — Pages | Dashboard برش مقدماتی؛ 0 صفحه پذیرش کامل |
| 6 — Motion | Reduced Motion و Motion opt-in اضافه شده؛ مرور مرورگر باز |
| 7 — Copy | بازبینی سراسری متن‌ها انجام نشده |
| 8 — Behavior | تست‌های قراردادی موجود؛ QA کامل نقش/داده/Route باز |
| 9 — QA | CI منبع قبلی موفق؛ اجرای CI روی HEAD جدید development پس از ثبت لازم است |
| 10 — Handoff | آماده نیست |

## تست‌ها و شواهد قبلی

روی Commit منبع طراحی `ec0ab875e4715debe273510175b2ede66912d49f`:
- GitHub Actions Quality run `49373942167`: موفق؛ Full SQLite PHPUnit، تست‌های integrity و workflow، rollback/reapply migrations، npm install، Wayfinder، static quality، frontend contract tests و frontend build همگی success.
- Dependency vulnerability audit run `49373941957`: موفق.
- Jobهای AI staging، live voice، assistant4-browser و format-commit/format در آن run به‌صورت skipped ثبت شده‌اند؛ موفق تلقی نمی‌شوند.
- این نتایج مربوط به Commit منبع هستند؛ تأیید نهایی پس از انتقال روی HEAD جدید development باید جداگانه بررسی شود.

## فایل‌های این برش

- `resources/css/lenya-design-system.css`
- `resources/css/app.css`
- `resources/css/app-ui-system.css`
- `resources/css/app-navigation.css`
- `resources/css/dashboard-experience.css`
- `resources/js/components/app-header.tsx`
- `resources/js/components/app-sidebar.tsx`
- `resources/js/components/breadcrumbs.tsx`
- `resources/js/components/ui/breadcrumb.tsx`
- `resources/js/components/ui/skeleton.tsx`
- `resources/js/pages/dashboard.tsx`
- `tests/Frontend/CoreWorkspace/core-workspace.test.mjs`
- `tests/Frontend/DesignSystem/lenya-design-system.test.mjs`
- `package.json` (ثبت Design System test در frontend contracts)
- مستندات Design System، Inventory، HIG Matrix و Checkpoint.

## مشکلات و محدودیت‌ها

- این محیط امکان اجرای محلی Windows/WAMP کاربر را ندارد؛ تست معتبر باید از Actions روی Commit دقیق development تأیید شود.
- Route runtime export، تست مرورگر/Visual Regression، screenshot در عرض‌های مختلف، contrast audit، آزمون screen reader و تست cross-tenant/workspace/branch کامل نشده‌اند.
- هیچ صفحه‌ای را پیش از شواهد بالا Completed اعلام نکن.

## اقدام دقیق بعدی

1. ref شاخه development را بخوان و SHA جدید را ثبت کن.
2. Actions مربوط به همان SHA را بررسی کن؛ شکست‌ها را از log واقعی رفع کن.
3. Route runtime export با `php artisan route:list` در محیطی که PHP/Composer dependencies دارد تولید و با Inventory مقایسه شود.
4. پوسته ناوبری/Breadcrumb/Skeleton/Dashboard را در مرورگر، RTL، Light/Dark و responsive بررسی کن.
5. سپس اولین دسته صفحه Auth/Settings را با تست و Checkpoint مستقل شروع کن.
6. در پایان هر برش، این فایل، STATUS، TASKS، TEST-REPORT و CHANGELOG را به‌روز کن.

**قواعد غیرقابل‌تغییر:** فقط `development`؛ `main` دست‌نخورده؛ هیچ Merge یا Pull Request بدون اجازه؛ حفظ همه شاخه‌های تاریخی؛ عدم Force Push/Reset مخرب.
