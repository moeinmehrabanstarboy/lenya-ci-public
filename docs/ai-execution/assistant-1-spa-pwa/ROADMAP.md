# Roadmap — SPA + PWA Transformation

## Phase 0 — Baseline / Discovery
- [x] بررسی HEADهای development و main
- [x] ساخت شاخه اختصاصی از development
- [x] بررسی Laravel/Inertia/React/Vite و SSR
- [x] شناسایی Share Props حساس و مرز Tenant/Workspace
- [x] Inventory اولیه فایل‌ها (132 page modules / 93 component modules)
- [x] تولید Runtime Route Inventory: 592 route، صفر مقصد controller نامعتبر
- [ ] تکمیل تطبیق routeها با صفحه، controller، policy، middleware و API scope
- [x] تطبیق Inventory با Tree کامل: 132 صفحه / 93 کامپوننت؛ پذیرش کامل همچنان 0/132 و 0/93

## Phase 1 — SPA architecture
- [x] بررسی اولیه `HandleInertiaRequests::share()` و مصرف tenancy در ناوبری اصلی
- [x] ثبت مرز امن برای بهینه‌سازی shared props در `SPA-PERFORMANCE-AUDIT.md`
- [ ] جست‌وجوی همه مصرف‌کنندگان `tenancy.*` پیش از تغییر قرارداد
- [ ] اندازه‌گیری query count، زمان دیتابیس و حجم payload برای dashboard/workspace
- [ ] مرور navigation، persistent layouts، back/forward، scroll و preserve state
- [ ] مرور و دسته‌بندی shared props؛ حذف بار داده غیرضروری فقط با تست قرارداد
- [ ] مشخص‌کردن صفحه‌هایی که قابلیت partial/deferred props دارند
- [ ] ثبت baseline performance؛ عدم ارائه عدد تخمینی به‌عنوان اندازه‌گیری
- [ ] تست navigation و تغییر tenant/workspace برای جلوگیری از نشت state

## Phase 2 — Installable PWA / App Shell
- [x] manifest کامل (fa-IR, RTL, standalone, start_url/scope)
- [x] آیکون PNG 192/512 و maskable مطابق هویت Lenya
- [x] service worker با static cache allowlist
- [x] offline document fallback فاقد داده خصوصی
- [x] registration، update lifecycle و prompt قابل‌کنترل
- [x] سقف 256 مورد برای cache منابع fingerprinted
- [x] صف‌کردن عملیات prune برای درخواست‌های هم‌زمان
- [x] پاک‌سازی ورودی‌های نامعتبر و قدیمی cache
- [x] اعتبارسنجی MIME متناسب با پسوند فایل قبل از cache write
- [x] اعتبارسنجی MIME هنگام cache hit و حذف پاسخ HTML قدیمی
- [x] تست Chromium: 13/13 موفق روی SHA `46bb243`
- [ ] راهنمای نصب Android، iOS/iPadOS و Desktop

## Phase 3 — Offline-safe local data
- [x] IndexedDB schema versioning
- [x] scope اجباری user + tenant + workspace
- [x] expiry و سقف داده per scope
- [x] ذخیره draft/note متنی کم‌حساس
- [x] cleanup کاربر قبلی در transition مشاهده‌شده
- [x] BroadcastChannel برای انتشار پاک‌سازی کاربر قبلی به تب‌های دیگر
- [x] تست دو تب برای اعلان پاک‌سازی
- [ ] اتصال UX پیش‌نویس به فرم‌های کم‌خطر با تأیید مالک محصول
- [ ] multi-tab logout cleanup در محیط واقعی برنامه
- [ ] تست تغییر tenant/workspace در UI واقعی

## Phase 4 — Queue and synchronization
- [ ] مدل وضعیت‌های Draft/Pending/Syncing/Synced/Failed/Conflict/Cancelled
- [ ] کلید idempotency پایدار برای هر عملیات
- [ ] registry محدود handlerهای تأییدشده
- [ ] server authorization و tenant/workspace validation هنگام sync
- [ ] conflict detection/resolution؛ شکست نباید داده را حذف کند
- [ ] manual sync + online event fallback
- [ ] Background Sync فقط enhancement اختیاری، نه dependency اصلی
- **Guardrail:** تا وقتی endpointهای سمت سرور و policy/idempotency واقعی اثبات نشده‌اند، هیچ business mutation به صف آفلاین اضافه نشود.

## Phase 5 — UX / Reliability / Performance
- [ ] وضعیت online/offline و sync
- [ ] skeleton/loading/error/update states
- [ ] keyboard, screen reader, reduced motion, RTL/LTR
- [ ] responsive and dark/light
- [ ] measure LCP/INP/CLS and JS/CSS transfer
- [ ] avoid heavy global state; preserve current Inertia layouts
- [ ] tests for install/update/cache/logout/tenant switch

## Phase 6 — Acceptance and handoff
- [x] Previous SQLite + MySQL 8.4 backend regression passed on SHA `80ac8c6`
- [x] Previous frontend static quality/contracts/build passed on SHA `80ac8c6`
- [x] Security audit passed on SHA `46bb243`
- [x] Formatter passed on SHA `19a655e`
- [x] Chromium PWA acceptance 13/13 passed on SHA `19a655e`
- [x] Full application tests on `46bb243` passed (run `50131864904`)
- [x] MySQL 8.4 validation on `19a655e` passed (run `50131523184`)
- [ ] Android Chrome / iOS Safari / desktop checks
- [ ] exact results attached to final code SHA
- [ ] WAMP setup and isolated test DB instructions
- [ ] restore/rollback guide
- [ ] final inventory and unresolved limitations
- [ ] review five development-only commits and feature divergence before integration
- [ ] branch ready for owner review; no merge without explicit permission
