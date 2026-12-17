# شروع و Resume — دستیار اول SPA/PWA

## شاخه
`feature/lenya-spa-pwa-platform`

## ترتیب اجباری شروع مجدد
1. refs فعلی GitHub برای `development`، `main` و شاخه اختصاصی را بخوان.
2. آخرین commit، والدها، workflowها و وضعیت diff بین مبنا و شاخه اختصاصی را ثبت کن.
3. `CHECKPOINT.md` و `STATUS.md` و آخرین رکورد `CHANGELOG.md` را بخوان.
4. آخرین commitهای پس از checkpoint را بررسی کن؛ در صورت اختلاف، GitHub مرجع نهایی است.
5. Inventory واقعی فایل‌های `resources/js/pages`، `resources/js/components`، `routes` و API را تطبیق بده.
6. فقط اولین Task باز در `TASKS.md` را ادامه بده. کار تست‌شده را بدون دلیل تکرار نکن.

## وضعیت در شروع
- Base و HEAD اولیه شاخه: `dde626971bcd499065f0e8e3212116a949aecd3e`.
- SHA مبنای Tree: `83d8caafd91dbc5f7cb933dae43349b7b8c15552`.
- در زمان بررسی: `development` ده commit جلوتر از `main` و صفر commit عقب‌تر بود.
- `main` روی `1e5ca76d96fc9560a16201c2b561f6b1aaee6737` بود.
- Checkpoint اختصاصی این مأموریت قبل از ایجاد شاخه وجود نداشت.
- معماری موجود: Laravel 13، Inertia Laravel/React 3، React 19، Vite Plus 1.5.1؛ SSR فعال است.
- `public/` در baseline فقط favicon، apple-touch-icon و فایل‌های عادی داشت؛ manifest، service worker و offline app shell شناسایی نشد.
- هیچ تغییری در `development` یا `main` انجام نشد.

## Inventory اولیه
- Inventory قبلی مستندات: 131 صفحه و 86 کامپوننت.
- شمارش واقعی فایل‌های TypeScript/JavaScript در Tree مبنا: **132 صفحه و 92 کامپوننت**؛ بنابراین اسناد inventory قدیمی هستند و باید در همین شاخه اصلاح شوند.
- Inventory مسیرها: 29 فایل PHP زیر `routes/`؛ سند فعلی 545 اعلان مستقیم Route را به‌عنوان شمارش static ذکر می‌کند، نه آمار قطعی runtime.
- منابع جزئی: `docs/UI_PAGE_INVENTORY.md`، `docs/design-system/apple-hig/ROUTE-INVENTORY.md` و `docs/design-system/apple-hig/COMPONENT-INVENTORY.md`.

## دستور اولین اقدام پس از Resume
ابتدا آخرین commit شاخه و وضعیت workflowهای همان SHA را بررسی کن؛ سپس Task نخست باز در `TASKS.md` را ادامه بده. هر نتیجه تست را با SHA دقیق commit ثبت کن.
