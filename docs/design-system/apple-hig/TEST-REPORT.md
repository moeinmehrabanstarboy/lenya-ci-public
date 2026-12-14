# Test Report

## Baseline — development
Commit: `9a2d5dfe78c617566c88bd812be6adb8f7cadc10`

آخرین وضعیت Actions مشاهده‌شده در مبنا:
- `tests`: success
- `security-audit`: success
- `ai-browser-validation`: success
- `operations-mysql`: success

این نتایج فقط وضعیت مبنای development هستند؛ تست تغییرات شاخه Apple HIG نیستند.

## Branch CI — SHA `b3cb957575684bf2a3ab216294ba8a9db87c0963`
Run IDs:
- tests: `49213512365`
- security-audit: `49213512343`

نتایج:
- Dependency vulnerability audit: success
- Full SQLite PHPUnit suite: success
- SQLite purchase receipt integrity tests: success
- SQLite workflow regression tests: success
- SQLite migration rollback and reapply: success
- npm ci و Wayfinder generation: success
- Static quality (`composer ci:check:static`): failure

علت شکست static quality:
- پنج هشدار `typescript(no-floating-promises)` روی پنج فراخوانی `node:test` در فایل تست جدید.
- گزارش Linter: 0 errors و 5 warnings؛ اسکریپت با exit code 1 متوقف شد.
- Frontend contract tests، OpenAPI lint و build به دلیل توقف پیشین skipped شدند.
- اصلاح: همه callbackهای تست با `void test(...)` ثبت شده‌اند تا Promiseهای برگشتی به‌صورت صریح مدیریت شوند. این اصلاح هنوز نیازمند تأیید روی SHA بعدی است.

## Branch implementation
- Design token foundations و import به app.css ثبت شده‌اند.
- Skeleton دارای variantهای text/avatar/card/row و Reduced Motion support است.
- دو URL قدیمی مخزن در AppSidebar و AppHeader اصلاح شده‌اند.
- Route inventory شامل هر 29 فایل و 545 اعلان static است.

## محدودیت اجرایی
از این محیط clone مستقیم از GitHub به دلیل عدم دسترسی DNS به github.com ممکن نشد و Composer نیز در Container نصب نیست. اجرای محلی WAMP/Windows کاربر نیز از این محیط قابل اجرا نیست. بنابراین تست معتبر پروژه از GitHub Actions روی SHA دقیق شاخه ثبت می‌شود؛ هیچ ادعایی درباره اجرای Laravel/MySQL/Browser روی دستگاه کاربر نشده است.

## Acceptance record
برای هر تست، SHA دقیق، workflow/run ID، نتیجه و لاگ مرتبط ثبت شود. تست ناموفق خارج از دامنه نیز باید مستند و از خطاهای ناشی از همین مأموریت تفکیک شود.
