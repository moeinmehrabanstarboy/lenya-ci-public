# وضعیت اجرایی — Lenya SPA + PWA

**Status:** PWA، CI و ممیزی امنیتی سبز؛ تکمیل ارزیابی SPA و پذیرش دستگاه مالک باز است  
**Branch:** `feature/lenya-spa-pwa-platform`  
**Latest feature ref پیش از این به‌روزرسانی مستندات:** `dc2d0dedd4490428ad6a2c66055b993e0bee827b`  
**Latest code SHA validated:** `46bb24348d2507c50ec46195ff7c45f6aec02159`  
**Functional PWA code SHA:** `19a655ee1d42b4b1a1794102c4937a7eab7c3109`؛ تغییر بعدی فقط Oxfmt روی تست قراردادی فرانت‌اند بوده است.  
**Last observed development/main:** `0339f608ea3055254128e7008210a1311838a14d`

## موجودی و معماری
| مورد | نتیجه |
|---|---:|
| React page modules | 132 |
| React component modules | 93 |
| فایل‌های PHP زیر routes | 29 |
| اعلان‌های مستقیم Route در اسکن static | 545 |
| Routeهای resolve‌شده در Laravel runtime | 592 |
| مقصدهای Controller/Action نامعتبر در runtime | 0 |
| صفحات کاملاً پذیرفته‌شده | 0/132 |
| کامپوننت‌های کاملاً پذیرفته‌شده | 0/93 |

درخت کامل شاخه با Inventory تطبیق شده؛ یک صفحه رزرو و هفت کامپوننت به فهرست‌ها اضافه شده‌اند. عدد 592 از `php artisan route:list --json` در CI است و به‌تنهایی مجوزدهی، Tenant Isolation یا صحت رفتار را اثبات نمی‌کند.

## تحویل‌های پیاده‌سازی‌شده
- Manifest فارسی/RTL، حالت standalone، آیکون‌ها و Offline fallback بدون داده خصوصی.
- Service Worker محدود به منابع static هم‌مبدأ و fingerprinted؛ Cache حداکثر 256 مورد، prune سریالی، پاک‌سازی ورودی قدیمی و اعتبارسنجی MIME در cache write و cache hit.
- حذف ورودی HTML قدیمی از Cache پیش از تحویل فایل JavaScript/CSS.
- ثبت PWA، وضعیت Online/Offline، راهنمای نصب iOS و چرخه Update.
- IndexedDB draft schema v1 با scope ترکیبی user/tenant/workspace؛ TTL هفت‌روزه، حداکثر 50 رکورد در هر scope، عنوان 120 و متن 20,000 کاراکتر.
- پاک‌سازی draft کاربر قبلی و انتشار آن بین تب‌ها با BroadcastChannel.
- کنترلر سازگاری برای حفظ 8 نام Route ثبت مالیاتی؛ delegation به کنترلرها و سرویس‌های فعلی، همراه تست Route.
- هیچ عملیات تجاری، مالی، رزرو یا مدیریتی در صف آفلاین قرار نمی‌گیرد.

## نتایج CI واقعی
| اعتبارسنجی | Run | SHA کد آزموده‌شده | نتیجه |
|---|---:|---|---|
| SQLite suite، migration rollback/reapply، frontend contracts و production build | 50131864904 | 46bb243 | موفق |
| Chromium PWA | 50131875240 | 46bb243 | 13/13 موفق |
| Security audit | 50131869477 | 46bb243 | موفق |
| MySQL 8.4، کل Laravel suite و migration rollback/reapply | 50131523184 | 19a655e | موفق |
| Oxfmt | 50131523295 | 19a655e | موفق؛ تغییر قالب‌بندی منجر به SHA 46bb243 شد |

منطق PHP/backend بین SHAهای 19a655e و 46bb243 تغییر نکرده است. نتایج بالا GitHub Actions هستند، نه تست محلی WAMP یا دستگاه مالک.

## موارد باز
- تطبیق 592 Route با Controller، middleware، Policy، نقش‌ها، API scopes و Tenant isolation.
- نقشه همه مصرف‌کنندگان `tenancy.*` و اندازه‌گیری query count، زمان DB و اندازه payload برای Dashboard/Workspace.
- تست‌های واقعی SPA navigation، Back/Forward، preserve state/scroll، partial/deferred props و تغییر Tenant/Workspace.
- اتصال draft UX به فرم‌های کم‌خطر پس از بررسی semantics و حریم خصوصی.
- Queue/Sync تجاری عمداً غیرفعال است تا endpointهای دارای idempotency، authorization revalidation و conflict contract بررسی شوند.
- نصب و Update روی Android Chrome، iOS/iPadOS Safari و Desktop نیازمند تست دستگاه مالک است.
- اجرای WAMP روی `http://127.0.0.1:8000` و دیتابیس آزمایشی مجزا هنوز توسط مالک انجام نشده است.

## وضعیت Git
- شاخه اختصاصی در آخرین مقایسه: **64 Commit جلوتر و 5 Commit عقب‌تر از development**؛ merge base: `dde626971bcd499065f0e8e3212116a949aecd3e`.
- `development` و `main` در آخرین مشاهده هر دو روی `0339f608ea3055254128e7008210a1311838a14d` بودند.
- هیچ تغییر، merge، rebase یا cherry-pick به development/main انجام نشده است.
- پنج Commit جدید development و کل اختلاف 63 Commit این شاخه باید پیش از هر ادغام بازبینی شود؛ اجازه صریح مالک ضروری است.

## بازبینی آمادگی ادغام — 2026-12-17
- HEAD شاخه در آغاز بازبینی: `dc2d0dedd4490428ad6a2c66055b993e0bee827b`؛ مستند بازبینی در `MERGE-READINESS.md` ثبت شده است.
- Full SQLite/frontend/build workflow `50131864904`: موفق؛ تمام 21 مرحله quality موفق.
- Chromium PWA `50131875240`: موفق، 13/13.
- Security audit `50131869477`: موفق.
- MySQL 8.4 `50131523184`: موفق؛ suite کامل و rollback/reapply.
- مقایسه فعلی: 64 جلو / 5 عقب؛ merge base `dde626971bcd499065f0e8e3212116a949aecd3e`؛ development و main هر دو `0339f608ea3055254128e7008210a1311838a14d`.
- وضعیت ادغام: **آماده نیست**؛ audit کامل tenancy consumers، اندازه‌گیری performance، authorization mapping و پذیرش SPA/WAMP/device باز است. تغییرات feature در `docs/DEVELOPMENT_CHECKPOINT.md` با تغییرات development هم‌پوشانی دارد و باید در شبیه‌سازی merge بررسی شود.
- `WorkspaceTaxRegistrationController.php` خارج از محدوده SPA/PWA است؛ تست موجود فقط تطبیق نام/متد route را بررسی می‌کند و تست authorization/end-to-end محسوب نمی‌شود.
- هیچ PR یا ادغامی انجام نشده و development/main دست‌نخورده مانده‌اند.

## NEXT_ACTION
1. تکمیل و بازبینی نقشه route/controller/policy/API/Tenant از خروجی runtime.
2. جست‌وجوی همه مصرف‌کنندگان `tenancy.*` و ثبت baseline واقعی query/payload بدون تغییر قرارداد مشترک پیش از اندازه‌گیری.
3. تست SPA navigation/history/state و tenant/workspace switches.
4. انجام WAMP و دستگاه‌های واقعی فقط با دیتابیس و Browser Profile آزمایشی.
5. حفظ شاخه مستقل؛ ادغام به هیچ شاخه‌ای بدون اجازه صریح انجام نشود.


## ادامه توسعه — 2026-12-17
- بررسی source-based tenancy تکمیل‌تر شد؛ ماتریس اولیه مصرف‌کنندگان در TENANCY-CONSUMER-MATRIX.md ثبت شد. تغییر قرارداد shared props انجام نشده است.
- دو تست Feature برای قرارداد کامل tenancy در داشبورد و partial reload اضافه شد؛ Commit: de84cfc324c306ca45663d569b4a180e0ea61a3e. اجرای CI برای این commit هنوز در GitHub ثبت نشده؛ بنابراین تست‌ها pending هستند.
- ممیزی اولیه مرز امنیتی Public API در PUBLIC-API-AUTHORIZATION-REVIEW.md ثبت شد: token binding به Tenant/Workspace، scope checks، permission gate و fail-closed branch scope.
- تست‌های موجود tenant/workspace switch، isolation و stale selection بررسی شدند؛ ممیزی همه 592 route و تمام object-level checks همچنان باز است.
- شاخه فقط روی feature تغییر کرده؛ development و main untouched.

- تست جدید پس از تغییر Tenant بررسی می‌کند پاسخ بعدی داشبورد فقط Workspace متعلق به Tenant مقصد را برگرداند؛ Commit: 7ff37aae. برای این Commit هنوز هیچ Check یا Workflow run از GitHub دریافت نشده و تست pending است.
- آخرین مقایسه شاخه: 78 کامیت جلو و 5 کامیت عقب از development؛ merge base بدون تغییر است.


## آخرین تأیید شاخه و تحویل محلی — 2026-12-17
- HEAD شاخه اختصاصی: `52c09fdf6462fbd947252103fa254ad8ad3e1a84`.
- HEAD هر دو شاخه development و main: `0339f608ea3055254128e7008210a1311838a14d`؛ هیچ‌کدام تغییر نکرده‌اند.
- اختلاف: 83 کامیت جلو و 5 کامیت عقب؛ merge base: `dde626971bcd499065f0e8e3212116a949aecd3e`.
- راهنمای WAMP با فرمان‌های تست متمرکز، تست کامل Backend، بررسی Frontend و ساخت Production در LOCAL-TESTING-HANDOFF.md تکمیل شد.
- سه تست جدید Inertia/Tenant هنوز اجرا نشده‌اند؛ GitHub برای آخرین SHA هیچ workflow/check گزارش نکرده است.
- وضعیت ادغام: همچنان آماده نیست؛ توسعه روی feature ادامه دارد.
