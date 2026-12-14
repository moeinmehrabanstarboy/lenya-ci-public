# Test Report

## Baseline — development
Commit: `9a2d5dfe78c617566c88bd812be6adb8f7cadc10`

آخرین وضعیت Actions مشاهده‌شده در مبنا:
- `tests`: success
- `security-audit`: success
- `ai-browser-validation`: success
- `operations-mysql`: success

این نتایج فقط وضعیت مبنای development هستند؛ تست تغییرات شاخه Apple HIG نیستند.

## Branch CI — SHA `a2f711ff78c221059bf04bcab8e42d62c1bdbbaa`
Run IDs:
- tests: `49214202090`
- security-audit: `49214202095`

نتایج:
- Dependency vulnerability audit: success
- Full SQLite PHPUnit suite: success
- SQLite purchase receipt integrity tests: success
- SQLite workflow regression tests: success
- SQLite migration rollback and reapply: success
- npm ci: success؛ 0 آسیب‌پذیری گزارش‌شده در audit نصب npm
- Wayfinder TypeScript/action generation: success
- `vp check --no-fmt`: success — بدون warning یا lint error در 263 فایل

نتیجه فرمت:
- `vp fmt --check` به علت یک فایل جدید `tests/Frontend/DesignSystem/lenya-design-system.test.mjs` شکست خورد.
- لاگ: فقط همان فایل گزارش Format issues داد؛ تنظیمات Oxfmt در `vite.config.ts` با printWidth=80، tabWidth=4، singleQuote و semi حفظ شده‌اند.
- فایل تست در Commit بعدی با الگوی فرمت تست‌های فعلی مخزن بازآرایی شد. این اصلاح هنوز نیازمند تأیید CI است.
- Frontend contract tests و build به علت توقف در فرمت روی SHA قبلی اجرا نشدند؛ نباید سبز گزارش شوند.

## Branch implementation
- Design token foundations و import به app.css ثبت شده‌اند.
- Skeleton دارای variantهای text/avatar/card/row و Reduced Motion support است.
- دو URL قدیمی مخزن در AppSidebar و AppHeader اصلاح شده‌اند.
- Route inventory شامل هر 29 فایل و 545 اعلان static است.

## محدودیت اجرایی
از این محیط clone مستقیم از GitHub به دلیل عدم دسترسی DNS به github.com ممکن نشد و Composer نیز در Container نصب نیست. اجرای محلی WAMP/Windows کاربر نیز از این محیط قابل اجرا نیست. بنابراین تست معتبر پروژه از GitHub Actions روی SHA دقیق شاخه ثبت می‌شود؛ هیچ ادعایی درباره اجرای Laravel/MySQL/Browser روی دستگاه کاربر نشده است.

## Acceptance record
برای هر تست، SHA دقیق، workflow/run ID، نتیجه و لاگ مرتبط ثبت شود. تست ناموفق خارج از دامنه نیز باید مستند و از خطاهای ناشی از همین مأموریت تفکیک شود.
