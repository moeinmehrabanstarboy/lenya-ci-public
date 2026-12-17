# Checkpoint — Lenya SPA + PWA

## Snapshot آغاز مأموریت
- تاریخ: 2026-12-17
- Branch: `feature/lenya-spa-pwa-platform`
- Base branch: `development`
- Base SHA / initial branch HEAD: `dde626971bcd499065f0e8e3212116a949aecd3e`
- Base tree SHA: `83d8caafd91dbc5f7cb933dae43349b7b8c15552`
- `development` در زمان شروع: `dde626971bcd499065f0e8e3212116a949aecd3e`
- `main` در زمان شروع: `1e5ca76d96fc9560a16201c2b561f6b1aaee6737`
- Compare `main...development`: 10 commits ahead، 0 behind. اختلاف فایل‌ها عمدتاً checkpoint/product docs و سه اصلاح frontend contract بود.
- Branch اختصاصی پیش از ایجاد وجود نداشت؛ با SHA دقیق development ساخته شد.
- وضعیت اولیه working tree از راه GitHub API قابل مشاهده نیست؛ هیچ local clone در محیط اجرا موجود نیست. مخزن remote از نظر refs پاک/همگام مشاهده شد.
- هیچ commit یا تغییر ref روی `development` یا `main` انجام نشد.

## یافته‌های تأییدشده
- Laravel در `composer.json`: `^13.46`; PHP `^8.3`.
- `inertiajs/inertia-laravel`: `^3.0`.
- Frontend: `@inertiajs/react ^3.0.0`, React `^19.2.0`, TypeScript `^5.7.2`, Vite Plus `1.5.1`.
- Inertia entrypoint در `resources/js/app.tsx` از `createInertiaApp` استفاده می‌کند و layouts فعلی را نگه می‌دارد.
- `config/inertia.php`: SSR فعال است.
- `HandleInertiaRequests` داده‌های auth، current tenant/workspace و workspaces را share می‌کند؛ هر نوع cache کردن این props خصوصی ممنوع است.
- `resources/views/app.blade.php` root document با RTL است و faviconهای موجود را معرفی می‌کند؛ manifest/theme metadata و service worker در آن وجود نداشت.
- Vite از public directory پیش‌فرض استفاده می‌کند و برای پروژه Service Worker یا PWA plugin شناسایی نشد.
- شمارش Tree مبنا: 132 فایل صفحه و 92 فایل کامپوننت React/TS؛ اسناد قبلی 131 و 86 را ذکر می‌کنند.
- PWA baseline: manifest، service worker، offline page، IndexedDB store و sync engine موجود نیستند.

## وضعیت تغییرات
- پیاده‌سازی محصول: هنوز آغاز نشده در checkpoint پایه.
- اسناد این پوشه: در commit بعدی ایجاد خواهند شد.
- فایل‌های تغییرکرده: پس از نخستین commit به‌روزرسانی شود.
- تست‌ها: هیچ تستی از این شاخه اجرا نشده است.
- موانع: دسترسی اجرای محلی به GitHub در container فراهم نیست؛ GitHub API connector برای خواندن/نوشتن استفاده می‌شود. در نتیجه تست محلی تا زمان فراهم شدن checkout ممکن نیست؛ CI روی commitهای branch جایگزین جزئی خواهد بود.
- تصمیم بعدی: native browser APIs را برای PWA انتخاب کن و از نصب وابستگی اضافه تا اثبات نیاز خودداری کن.

## اولین اقدام
تکمیل manifest + service worker امن + app offline fallback + نصب/آپدیت UI؛ سپس افزودن IndexedDB schema و offline draft API. هیچ response خصوصی Inertia/API cache نشود.
