# Core Workspace UX — QA Handoff

## دامنه
- `resources/js/pages/dashboard.tsx`
- `resources/js/pages/workspaces/create.tsx`
- `resources/js/pages/workspaces/organization/edit.tsx`
- `resources/js/pages/workspaces/branches/index.tsx`
- `resources/js/components/workspaces/core/**`
- `docs/product/core-workspace-ux/**`
- `tests/Frontend/CoreWorkspace/**`

## اجرای بررسی‌ها
در ریشه پروژه:
```bash
npm run types:check
npm run check
npm run build
node --test tests/Frontend/CoreWorkspace/*.test.mjs
```

CI اصلی GitHub در `.github/workflows/tests.yml` روی push شاخه‌های اصلی و pull request اجرا می‌شود و دستور `composer ci:check` را اجرا می‌کند. این CI جایگزین سه فرمان فرانت‌اند بالا نیست.

## سناریوهای دستی پیشنهادی
- Dashboard با اشتراک دارای سهمیه، بدون سهمیه و بدون اطلاعات اشتراک.
- Dashboard با هیچ Workspace و با هر دو نوع Workspace.
- راه‌اندازی کسب‌وکار با جابه‌جایی بین شش مرحله و حفظ ورودی‌ها.
- خطاهای Validation هر گروه و بازگشت به مرحله درست.
- جلوگیری از submit چندباره.
- ویرایش سازمان با مقادیر null در timezone و currency.
- ایجاد، جست‌وجو، فیلتر، ویرایش و حذف شعبه غیر اصلی.
- غیرفعال بودن حذف شعبه اصلی.
- بررسی صفحه‌کلید، focus-visible، RTL و عرض‌های موبایل.

## مرزهای تغییر
Backend، routeها، types مشترک، layoutهای اصلی، CSS سراسری، package manifest و صفحات/کامپوننت‌های Workstream عملیات نباید در این شاخه تغییر کنند.

## وضعیت اجرای QA
تست Node مستقل در CI یا محیط clone قابل اجراست. اجرای فرمان‌های npm و تست مرورگر به checkout محلی با dependencies نصب‌شده نیاز دارد؛ نتیجه‌ای که واقعاً اجرا نشده باشد در گزارش نهایی «موفق» اعلام نمی‌شود.
