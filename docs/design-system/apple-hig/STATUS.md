# وضعیت مأموریت Apple HIG

**آخرین به‌روزرسانی:** 2026-12-13  
**شاخه:** `feature/lenya-apple-hig-design-system-2026-12-13`  
**مبنای شروع:** `9a2d5dfe78c617566c88bd812be6adb8f7cadc10`  
**وضعیت:** در حال اجرا  
**پیشرفت کل برآوردی:** 7% — ممیزی اولیه، پایه Design System، اصلاح دو مقصد ناوبری و مهاجرت اولیه Skeleton انجام شده است؛ هنوز هیچ صفحه محصولی بازطراحی کامل نشده است.

## تکمیل‌شده
- [x] تأیید مخزن، شاخه هدف، HEAD توسعه و عدم تغییر main
- [x] ساخت شاخه اختصاصی از HEAD توسعه
- [x] خواندن AGENTS.md و سند حاکمیت شاخه‌ها و ثبت رسمی مأموریت
- [x] استخراج موجودی درخت مخزن، صفحات، کامپوننت‌ها و فایل‌های Route
- [x] بررسی استک، وابستگی‌ها، CSS اصلی، Theme و فونت
- [x] ایجاد دوازده سند مأموریت و Checkpoint
- [x] ایجاد توکن‌های افزایشی و opt-in، Motion و Skeleton foundation
- [x] افزودن تست قرارداد به frontend contracts
- [x] افزودن Trigger دقیق push CI برای شاخه مأموریت در tests و security-audit
- [x] مهاجرت اولیه Skeleton مشترک به shape variants و Reduced Motion
- [x] اصلاح مقصد مخزن در دو کامپوننت Navigation قدیمی
- [x] تکمیل Route Inventory با routes/settings.php

## موجودی پایه
| دارایی | تعداد |
|---|---:|
| ورودی‌های درخت Git (فایل و دایرکتوری) | 1,960 |
| صفحات React/TypeScript | 131 |
| فایل‌های کامپوننت | 86 |
| فایل‌های Route | 29 |
| اعلان‌های مستقیم Route در اسکن static | 545 |

عدد 545 تعداد اعلان‌های مستقیم تشخیص‌داده‌شده در سورس است؛ تعداد نهایی Routeهای resolve‌شده Laravel نیست. Routeهای گروهی، prefixها و middlewareهای ارث‌رسیده باید با `php artisan route:list` در محیط واقعی تأیید شوند.

## وضعیت مهاجرت
- صفحات تکمیل‌شده: 0 از 131
- کامپوننت‌های کاملاً مهاجرت‌یافته و تأییدشده: 0 از 86
- Skeleton به‌عنوان اولین primitive پایه پیاده‌سازی شده؛ تست CI و بازبینی بصری آن هنوز باید موفق شود.
- هیچ صفحه‌ای Completed محسوب نمی‌شود.

## CI — آخرین اجرای بررسی‌شده
Commit `b3cb957575684bf2a3ab216294ba8a9db87c0963`:
- `security-audit`: success
- Full PHPUnit، purchase receipt integrity، SQLite workflow regression و migration rollback/reapply: success
- `composer ci:check:static`: failure به علت پنج هشدار `no-floating-promises` در تست Node تازه‌اضافه‌شده.
- تست‌ها با `void test(...)` اصلاح شده‌اند؛ باید روی Commit بعدی مجدداً از CI تأیید شوند.
- Frontend contract tests و build به علت توقف پیش از آن مرحله روی SHA قبلی اجرا نشدند.

## خارج از معیار تکمیل فعلی
- هیچ صفحه‌ای به‌طور کامل مهاجرت نکرده است.
- مرورگر واقعی و Visual Regression برای این شاخه اجرا نشده است.
- ممیزی نهایی کنترل دسترسی و Tenant/Workspace/Branch Isolation انجام نشده است.
- Route runtime export هنوز ثبت نشده است.
- CI نهایی روی HEAD جاری هنوز سبز نشده است.

## Commitهای ثبت‌شده
- `26553004e429f56aa3229013d67396494b5f6263` — `feat(design): establish Apple HIG design foundations and inventories`
- `b3cb957575684bf2a3ab216294ba8a9db87c0963` — `ci(design): validate Apple HIG branch on push`
- برش Skeleton/Navigation و رفع هشدارهای تست در Commit جاری این فایل ثبت شده است؛ SHA نهایی باید از GitHub branch head خوانده شود.
