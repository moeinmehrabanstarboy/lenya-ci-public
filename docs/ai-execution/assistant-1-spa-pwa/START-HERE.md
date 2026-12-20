# شروع و Resume — دستیار اول SPA/PWA

## شاخه
`feature/lenya-spa-pwa-platform`

## ترتیب اجباری Resume
1. refs فعلی GitHub برای `development`، `main` و شاخه اختصاصی را دوباره بخوان.
2. آخرین Commit، والدها، workflowها و diff شاخه اختصاصی را بررسی کن.
3. `CHECKPOINT.md`، `STATUS.md`، `TASKS.md` و آخرین CHANGELOG را بخوان.
4. Commitهای پس از Checkpoint و تغییرات موازی را تطبیق بده؛ GitHub مرجع نهایی است.
5. Tree واقعی pages/components/routes را با Inventory تطبیق بده.
6. فقط اولین Task باز را ادامه بده. تست موفق را بی‌دلیل تکرار نکن.

## آخرین نقطه معتبر
- Latest feature ref پیش از ثبت مستندات فعلی: `dc2d0dedd4490428ad6a2c66055b993e0bee827b`.
- Latest code SHA آزموده‌شده: `46bb24348d2507c50ec46195ff7c45f6aec02159`.
- Base: `development` @ `dde626971bcd499065f0e8e3212116a949aecd3e`.
- آخرین refs مشاهده‌شده development و main هر دو: `0339f608ea3055254128e7008210a1311838a14d`.
- اختلاف آخرین مقایسه: feature **63 ahead / 5 behind**؛ merge base همان SHA مبناست.
- موجودی Tree: 132 صفحه، 93 کامپوننت، 29 فایل Route.
- Laravel runtime: 592 Route؛ صفر Controller/Action نامعتبر در زمان استخراج.
- CI روی SHA 46bb: SQLite suite، frontend contracts، static quality، OpenAPI و production build موفق؛ Chromium 13/13؛ Security audit موفق.
- MySQL 8.4 full Laravel suite و migration rollback/reapply روی SHA 19a655e موفق؛ PHP/backend در SHA 46bb تغییر نکرده بود.
- تست محلی/WAMP و نصب فیزیکی Android/iOS/Desktop انجام نشده‌اند.

## اولین کار بعد از Resume
1. route runtime inventory را به Controller، middleware، Policy، نقش‌ها، API scope و Tenant isolation وصل کن؛ صرف وجود Controller مجوز دسترسی را اثبات نمی‌کند.
2. تمام مصرف‌کنندگان `tenancy.*` را پیدا و دسته‌بندی کن؛ سپس query count، DB duration و payload size را با fixture امن اندازه بگیر.
3. رفتار Inertia navigation، Back/Forward، preserve state/scroll و partial/deferred props را آزمون کن.
4. هر تغییر فقط روی همین شاخه؛ development و main بدون مجوز مالک دست‌نخورده بمانند.
