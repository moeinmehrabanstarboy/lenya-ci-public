# Test Report

## آخرین تست معتبر منبع قبل از انتقال
Source branch: `feature/lenya-apple-hig-design-system-2026-12-13`  
Source SHA: `ec0ab875e4715debe273510175b2ede66912d49f`

### GitHub Actions
- Quality run: `49373942167` — success.
- Dependency vulnerability audit: `49373941957` — success.
- Full SQLite PHPUnit suite: success.
- Purchase receipt integrity and workflow regression: success.
- SQLite migration rollback/reapply: success.
- npm install and Wayfinder generation: success.
- Static quality checks: success.
- Frontend contract tests: success.
- Frontend build: success.
- AI staging load, live inference, live voice, Assistant 4 browser, format jobs: skipped (not counted as passed).

این نتایج فقط روی SHA منبع اجرا شدند. پس از انتقال کد به development، باید Actions روی SHA جدید همان شاخه بررسی شود؛ نتیجه قبلی جایگزین تست exact-head نیست.

## موارد اجرا نشده/باز
- Browser screenshot/visual regression برای کل صفحات.
- Responsive/RTL و جفت Light/Dark screenshots برای تمام صفحات.
- Accessibility audit با screen reader و کنتراست کامل.
- Route runtime export و ردیابی مجوزها.
- تست دستی WAMP/Windows کاربر.
- Performance profiling روی دستگاه ضعیف و بررسی CLS/CPU.

## ثبت شواهد
برای هر اجرای بعدی SHA، run ID، نام job، conclusion و لینک/log ثبت شود. skipped، cancelled یا test-not-run نباید success گزارش شود.
