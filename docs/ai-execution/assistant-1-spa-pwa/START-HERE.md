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

## آخرین نقطه تأییدشده
- Branch: `feature/lenya-spa-pwa-platform`.
- آخرین SHA کد تأییدشده: `80ac8c6b692ffb86cd040d474d733ea0f04c3e21`.
- Base: `development` @ `dde626971bcd499065f0e8e3212116a949aecd3e`.
- آخرین observed development/main هر دو روی `0339f608ea3055254128e7008210a1311838a14d` بوده‌اند؛ پیش از هر Resume دوباره بررسی شود.
- CI دقیق SHA کد سبز است: SQLite/full frontend/build، MySQL 8.4/full Laravel/migration rollback، security audit و 7/7 Chromium PWA tests.
- شاخه به‌عمد merge/rebase نشده است؛ `development` و `main` read-only باقی می‌مانند.
- در این محیط تست محلی/WAMP اجرا نشده؛ نتایج CI از GitHub Actions است.

## Inventory اولیه
- معماری: Laravel 13، Inertia Laravel/React 3، React 19، Vite Plus 1.5.1؛ SSR فعال.
- شمارش واقعی فایل‌های TypeScript/JavaScript در Tree مبنا: 132 صفحه و 92 کامپوننت.
- منابع: `docs/UI_PAGE_INVENTORY.md`، `docs/design-system/apple-hig/ROUTE-INVENTORY.md`، `docs/design-system/apple-hig/COMPONENT-INVENTORY.md`.

## دستور اولین اقدام پس از Resume
ابتدا آخرین commit شاخه و وضعیت workflowهای همان SHA را بررسی کن؛ سپس Taskهای باز اول در `TASKS.md` را ادامه بده:
1. محدودسازی تعداد fingerprinted assets در Cache Storage و eviction تست‌شده.
2. انتشار purge کاربر قبلی بین تب‌ها با BroadcastChannel و آزمون دو تب.
3. ادامه route/API inventory و SPA performance audit.
