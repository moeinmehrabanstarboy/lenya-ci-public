# Checkpoint — Lenya SPA + PWA

## Snapshot آغاز مأموریت
- تاریخ: 2026-12-17
- Branch: `feature/lenya-spa-pwa-platform`
- Base branch: `development`
- Base SHA / initial branch HEAD: `dde626971bcd499065f0e8e3212116a949aecd3e`
- Base tree SHA: `83d8caafd91dbc5f7cb933dae43349b7b8c15552`
- `development` در زمان آغاز: `dde626971bcd499065f0e8e3212116a949aecd3e`
- `main` در زمان آغاز: `1e5ca76d96fc9560a16201c2b561f6b1aaee6737`
- در بررسی Resume بعدی: `development` به `4e4d2d7674c03cbb9bd32792a6ec425c8022ae6d` جلو رفته است؛ `main` همچنان `1e5ca76d96fc9560a16201c2b561f6b1aaee6737` است.
- Compare زمان آغاز `main...development`: 10 commits ahead، 0 behind. شاخه اختصاصی عمداً از snapshot آغازین ایجاد شده و هنوز با تغییرات بعدی development ادغام/rebase نشده است.
- شاخه پیش از ایجاد وجود نداشت؛ با SHA دقیق development ساخته شد.
- هیچ commit یا تغییر ref روی `development` یا `main` انجام نشد.

## یافته‌های تأییدشده
- Laravel `^13.46`، PHP `^8.3`، Inertia Laravel/React `^3.0`، React `^19.2.0`، TypeScript `^5.7.2` و Vite Plus `1.5.1`.
- Inertia entrypoint در `resources/js/app.tsx` از `createInertiaApp` و layouts فعلی استفاده می‌کند؛ SSR فعال است.
- `HandleInertiaRequests` داده‌های auth، tenant و workspace را share می‌کند؛ این props خصوصی نباید cache شوند.
- Vite از public directory پیش‌فرض استفاده می‌کند. baseline فاقد manifest و Service Worker بود.
- شمارش واقعی Tree مبنا: 132 صفحه و 92 کامپوننت؛ اسناد قبلی 131/86 ذکر می‌کنند.
- PWA baseline فاقد manifest، service worker، offline fallback و IndexedDB بود.

## کارهای تکمیل‌شده
- شاخه اختصاصی از SHA مبنا ساخته شد.
- ده سند دائمی مأموریت و Checkpoint ایجاد شد.
- Manifest فارسی/RTL و standalone ساخته شد.
- PNG آیکون‌های 192×192 و 512×512 ساخته و ابعاد IHDR آن‌ها بررسی شد.
- Service Worker با allowlist فایل‌های fingerprinted `/build/assets/` ساخته شد؛ HTML خصوصی، درخواست‌های Inertia، API و mutationها cache نمی‌شوند.
- Offline fallback فاقد داده حساب ساخته شد.
- registration، تشخیص نصب، راهنمای iOS و اعلان Update به entrypoint اضافه شد.
- تست قرارداد اولیه اضافه شد.

## آخرین وضعیت کد و CI
- آخرین کد در checkpoint فعلی: parent این checkpoint را پس از fix lint به‌روزرسانی کن؛ SHA را از ref واقعی GitHub بخوان.
- روی SHA قبلی `730ab8946bad9e52fe338ee1a3bb8072bf782468`:
  - full SQLite PHPUnit: success
  - receipt integrity: success
  - workflow regression: success
  - SQLite migration rollback/reapply: success
  - security audit: success
  - static quality: failure به علت 6 warning؛ یک alias بلااستفاده `PwaUpdateEvent` و پنج `node/no-floating-promises` برای callbackهای `node:test`. این‌ها در fix commit برطرف شده‌اند.
  - frontend contracts/build به علت توقف static quality اجرا نشدند.
  - MySQL 8.4 run `50117452436` در آخرین poll هنوز in progress بود؛ نتیجه نهایی باید دوباره خوانده شود.
- روی همین شاخه هیچ تست محلی اجرا نشده؛ Git clone مستقیم در container در دسترس نبود. نتیجه CI فقط برای SHA exact ثبت شود.

## فایل‌های تغییرکرده
- `public/manifest.webmanifest`
- `public/sw.js`
- `public/offline.html`
- `public/pwa-192.png`
- `public/pwa-512.png`
- `resources/js/pwa/register.ts`
- `resources/js/components/pwa/pwa-status.tsx`
- `resources/js/app.tsx`
- `resources/views/app.blade.php`
- `tests/Frontend/PWA/pwa-contract.test.mjs`
- `package.json`
- اسناد `docs/ai-execution/assistant-1-spa-pwa/`

## نیمه‌تمام / موانع
- خطای static quality باید پس از fix مجدداً در CI تأیید شود.
- تست واقعی install/offline/update در Android، iOS و desktop هنوز انجام نشده است.
- IndexedDB و draft storage، صف عملیات و Sync Engine هنوز پیاده‌سازی نشده‌اند.
- inventory و تست runtime route:list هنوز تطبیق نهایی نشده‌اند.
- عملکرد SPA و shared props هنوز اندازه‌گیری/بهینه نشده است.

## تصمیم‌ها
- stack فعلی Laravel/Inertia/React/Vite حفظ می‌شود.
- PWA با browser APIs بومی آغاز شده تا dependency سطح حمله بی‌دلیل اضافه نشود.
- هیچ response خصوصی Inertia/API در Cache API ذخیره نمی‌شود.
- offline business write تنها با idempotency و reauthorization سرور مجاز خواهد بود؛ فعلاً draft-only.
- Background Sync وابستگی الزامی نیست؛ مسیر foreground/manual لازم است.

## اولین اقدام بعدی
1. ref و workflow run جدید را برای آخرین SHA شاخه بخوان.
2. نتیجه MySQL قدیمی `50117452436` را نهایی کن.
3. Task مربوط به IndexedDB scoped drafts را در `TASKS.md` پیش ببر؛ داده فقط user/tenant/workspace scoped و دارای TTL باشد.
4. هنگام logout/account change پاکسازی امن را ادغام کن.
