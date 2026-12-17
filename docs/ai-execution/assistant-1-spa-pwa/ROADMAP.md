# Roadmap — SPA + PWA Transformation

## Phase 0 — Baseline / Discovery
- [x] بررسی HEADهای development و main
- [x] ساخت شاخه اختصاصی از development
- [x] بررسی Laravel/Inertia/React/Vite و SSR
- [x] شناسایی Share Props حساس و مرز Tenant/Workspace
- [x] Inventory اولیه فایل‌ها
- [ ] تطبیق runtime route:list با فهرست static
- [ ] اصلاح اسناد Inventory (132 صفحه/92 کامپوننت در Tree فعلی)

## Phase 1 — SPA architecture
- [ ] مرور navigation، persistent layouts، back/forward، scroll و preserve state
- [ ] مرور و دسته‌بندی shared props؛ حذف بار داده غیرضروری فقط با تست قرارداد
- [ ] مشخص‌کردن صفحه‌هایی که قابلیت partial/deferred props دارند
- [ ] ثبت baseline performance؛ عدم ارائه عدد تخمینی به‌عنوان اندازه‌گیری
- [ ] تست navigation و تغییر tenant/workspace برای جلوگیری از نشت state

## Phase 2 — Installable PWA / App Shell
- [ ] manifest کامل (fa-IR, RTL, standalone, start_url/scope)
- [ ] آیکون PNG 192/512 و maskable مطابق هویت Lenya
- [ ] service worker با versioned static asset cache
- [ ] offline document fallback فاقد داده خصوصی
- [ ] registration، update lifecycle و prompt قابل‌کنترل
- [ ] راهنمای نصب Android، iOS/iPadOS و Desktop

## Phase 3 — Offline-safe local data
- [ ] IndexedDB schema versioning و migration
- [ ] scope اجباری user + tenant + workspace
- [ ] expiry و سقف داده
- [ ] ذخیره draft/note غیرحساس
- [ ] cleanup امن در logout/account switch
- [ ] عدم ذخیره token/session/password/secret

## Phase 4 — Queue and synchronization
- [ ] مدل وضعیت‌های Draft/Pending/Syncing/Synced/Failed/Conflict/Cancelled
- [ ] کلید idempotency پایدار برای هر عملیات
- [ ] registry محدود handlerهای تأییدشده
- [ ] server authorization و tenant/workspace validation هنگام sync
- [ ] conflict detection/resolution؛ شکست نباید داده را حذف کند
- [ ] manual sync + online event fallback
- [ ] Background Sync فقط enhancement اختیاری، نه dependency اصلی

## Phase 5 — UX / Reliability / Performance
- [ ] وضعیت online/offline و sync
- [ ] skeleton/loading/error/update states
- [ ] keyboard, screen reader, reduced motion, RTL/LTR
- [ ] responsive and dark/light
- [ ] measure LCP/INP/CLS and JS/CSS transfer
- [ ] avoid heavy global state; preserve current Inertia layouts
- [ ] tests for install/update/cache/logout/tenant switch

## Phase 6 — Acceptance and handoff
- [ ] frontend + backend regression suites
- [ ] Android Chrome / iOS Safari / desktop Chrome+Edge checks as environment permits
- [ ] exact results attached to commit SHA
- [ ] WAMP setup and isolated test database instructions
- [ ] restore/rollback guide
- [ ] final inventory and unresolved limitations
- [ ] branch ready for owner review; no merge without explicit permission
